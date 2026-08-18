<?php

namespace App\Services\Meeting;

use App\Models\MeetingZapisnik;
use App\Models\Project;
use App\Services\AI\Chat\OllamaChatService;
use RuntimeException;

/**
 * ASR → zapisnik: brzi Ollama extract + uvek-radi fallback iz rečenica.
 */
class MeetingZapisnikAiFormatter
{
    public function __construct(
        private readonly OllamaChatService $ollama,
    ) {}

    /**
     * @return array{
     *   transcript_clean: string,
     *   participants: string,
     *   agenda: string,
     *   conclusions: string,
     *   action_items: string
     * }
     */
    public function format(MeetingZapisnik $zapisnik, string $rawTranscript): array
    {
        $raw = trim($rawTranscript);
        if ($raw === '') {
            throw new RuntimeException('Transkript je prazan.');
        }

        $cleaned = $this->lightCleanAsr($raw);
        $catalog = $this->activeProjectCatalog();
        $bag = $this->emptyBag();
        $ollamaErrors = [];
        $usedSentenceFallback = false;

        $this->ollama->unloadLoadedModels();

        // llama prvo (brzo na CPU), pa eventualno konfigurisani model
        $models = array_values(array_unique(array_filter([
            'llama3.1:8b',
            (string) config('ai.ollama.zapisnik_model', ''),
            (string) config('ai.ollama.chat_model', ''),
        ])));

        // Čitljiviji tekst (gramatika + očigledne ASR greške) — koristi se i za ekstrakciju i za detaljan tok
        $readable = $cleaned;
        if ((bool) config('ai.ollama.zapisnik_polish', true)) {
            $polishModel = $models[0] ?? 'llama3.1:8b';
            [$readable, $polishErr] = $this->polishTranscriptGrammar($cleaned, $polishModel);
            if ($polishErr !== null) {
                $ollamaErrors[] = 'polish: '.$polishErr;
            }
        }

        $chunks = $this->selectChunksForExtract($this->chunkTranscript($readable, 5500, 450));

        foreach ($models as $model) {
            // qwen 14B na CPU često 10–60+ min — preskoči dok god postoji brži kandidat
            if (str_contains(mb_strtolower($model), 'qwen') && str_contains($model, '14') && count($models) > 1) {
                $ollamaErrors[] = $model.': skipped (prespor na CPU; koristi llama/heuristiku)';
                continue;
            }

            $modelBag = $this->emptyBag();
            $anyOk = false;
            foreach ($chunks as $chunk) {
                [$part, $err] = $this->extractFactsOnce($zapisnik, $chunk, $model, $catalog);
                if ($err !== null) {
                    $ollamaErrors[] = $model.': '.$err;
                    continue;
                }
                $anyOk = true;
                $modelBag = $this->mergeBags($modelBag, $part);
            }

            if (! $anyOk) {
                continue;
            }

            $bag = $this->dedupeBag($modelBag);
            // Uspešan JSON (čak i tanak) — ne troši vreme na sledeći teški model
            break;
        }

        $bag = $this->remapBagToOfficialProjects($bag, $catalog);

        $needsHeuristic = $this->bagIsTooThin($bag)
            || ($zapisnik->isCoordinationMeeting() && ($bag['oblasti'] ?? []) === [] && ($bag['grupe'] ?? []) === []);
        if ($needsHeuristic) {
            $bag = $this->dedupeBag($this->mergeBags($bag, $this->heuristicExtract($readable, $catalog)));
        }
        if ($this->bagIsTooThin($bag) && ! $zapisnik->isCoordinationMeeting()) {
            $bag = $this->dedupeBag($this->mergeBags($bag, $this->sentenceFallback($readable)));
            $usedSentenceFallback = ! $this->bagIsTooThin($bag);
        }

        $bag = $this->remapBagToOfficialProjects($bag, $catalog);

        // Drugi prolaz: pooštri bitno vs upadica (samo ako ima šta da filtrira)
        if (! $this->bagIsTooThin($bag) && ! $usedSentenceFallback) {
            $bag = $this->refineImportancePass($zapisnik, $bag, $models[0] ?? 'llama3.1:8b', $catalog);
            $bag = $this->remapBagToOfficialProjects($bag, $catalog);
        }

        if ($this->bagIsTooThin($bag)) {
            throw new RuntimeException(
                'Transkript je suviše kratak/nečitljiv za zapisnik.'
                .($ollamaErrors !== [] ? ' Ollama: '.mb_substr(implode(' | ', $ollamaErrors), 0, 400) : '')
            );
        }

        $bag = $this->buildThemeMatrix($zapisnik, $bag, $catalog);

        $note = $usedSentenceFallback
            ? "\n\n[Napomena: AI ekstrakcija nije uspela u roku; ovo je automatski nacrt iz Whisper teksta — doradi ručno.]"
            : '';

        $conclusions = $this->composeConclusions($zapisnik, $bag);
        $actions = $this->composeActions($zapisnik, $bag);

        $transcriptClean = trim($this->composeDiscussion($zapisnik, $bag)).$note;
        if ($transcriptClean !== '') {
            $transcriptClean .= "\n\n[Sirovi Whisper transkript ostaje sačuvan u koraku 1 — nije izgubljen.]";
        }

        $this->ollama->unloadLoadedModels();

        return [
            'transcript_clean' => $transcriptClean,
            'participants' => $this->composeParticipants($zapisnik, $bag),
            'agenda' => $this->composeAgenda($zapisnik, $bag),
            'conclusions' => $conclusions !== ''
                ? $conclusions
                : '- Nema jasno formulisanih zaključaka u transkriptu (proveri ručno).',
            'action_items' => $actions !== ''
                ? $actions
                : '- TBD — Nema eksplicitno dodeljenih zadataka u transkriptu — rok TBD',
        ];
    }

    private function sampleTranscript(string $text, int $maxChars): string
    {
        $len = mb_strlen($text);
        if ($len <= $maxChars) {
            return $text;
        }
        $head = (int) floor($maxChars * 0.55);
        $tail = $maxChars - $head - 80;

        return mb_substr($text, 0, $head)
            ."\n\n[…sredina skraćena radi brzine…]\n\n"
            .mb_substr($text, -$tail);
    }

    /**
     * @return list<string>
     */
    private function chunkTranscript(string $text, int $size = 9000, int $overlap = 700): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        $len = mb_strlen($text);
        if ($len <= $size) {
            return [$text];
        }

        $chunks = [];
        $start = 0;
        $guard = 0;
        while ($start < $len && $guard < 12) {
            $chunks[] = mb_substr($text, $start, $size);
            $next = $start + $size - $overlap;
            if ($next <= $start) {
                $next = $start + $size;
            }
            $start = $next;
            $guard++;
        }

        return $chunks;
    }

    /**
     * @param  list<string>  $chunks
     * @return list<string>
     */
    private function selectChunksForExtract(array $chunks): array
    {
        $n = count($chunks);
        if ($n <= 8) {
            return $chunks;
        }

        $picked = [];
        $seen = [];
        $add = function (int $idx) use ($chunks, &$picked, &$seen): void {
            if (isset($seen[$idx]) || ! isset($chunks[$idx])) {
                return;
            }
            $seen[$idx] = true;
            $picked[] = $chunks[$idx];
        };
        $add(0);
        $inner = max(1, $n - 2);
        for ($i = 1; $i <= 6; $i++) {
            $add((int) min($n - 2, max(1, round($i * ($inner / 6)))));
        }
        $add($n - 1);

        return $picked;
    }

    /**
     * @param  list<array{id:int,name:string,aliases:list<string>}>  $catalog
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, nereseno: list<string>, grupe: list<array{naziv: string, stavke: list<string>}>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>, upadice: list<string>}
     */
    private function refineImportancePass(MeetingZapisnik $zapisnik, array $bag, string $model, array $catalog = []): array
    {
        $payload = [
            'teme' => array_slice($bag['teme'], 0, 20),
            'dogovori' => array_slice($bag['dogovori'], 0, 20),
            'problemi' => array_slice($bag['problemi'], 0, 16),
            'otvoreno' => array_slice($bag['otvoreno'], 0, 12),
            'zadaci' => array_slice($bag['zadaci'], 0, 16),
            'grupe' => array_slice($bag['grupe'] ?? [], 0, 20),
            'oblasti' => array_slice($bag['oblasti'] ?? [], 0, 12),
            'upadice' => array_slice($bag['upadice'] ?? [], 0, 12),
        ];

        $system = <<<'SYS'
Sredi nacrt zapisnika građevinskog sastanka u profesionalan, konkretan tekst.
Vrati SAMO JSON:
{"oblasti":[{"tema":"BZR|KVALITET RADOVA|DINAMIKA IZVOĐENJA|KAŠNJENJE RADOVA|FINANSIJE|NABAVKA / UGOVARANJE|NOVI PROJEKAT|RAZNO","projekti":[{"naziv":"TAČAN naziv projekta","stavke":["..."]}]}],"teme":["jedna od 8 obaveznih tema"],"dogovori":["..."],"problemi":["..."],"otvoreno":["..."],"grupe":[{"naziv":"TAČAN naziv projekta","stavke":["konkretna konstatacija"]}],"zadaci":[{"ko":"...","sta":"...","rok":"...","tema":"..."}],"upadice":["..."]}
PRAVILA:
- Format DI.OB.01: fiksne teme, unutar teme PO PROJEKTU.
- DINAMIKA IZVOĐENJA i KAŠNJENJE RADOVA su odvojene teme. Kašnjenje nikad ne ide u dinamiku.
- Preformulisi stavke u jasan poslovni jezik. Ne prepisuj sirovi transkript.
- Naziv projekta MORA biti tačan naziv iz liste aktivnih projekata.
- Vraćena/odbijena/neprihvaćena/preskupa ponuda je UVEK visok prioritet i mora ostati.
- Ne izmišljaj nove činjenice.
SYS;

        $user = 'Tip: '.$zapisnik->meetingTypeLabel()
            ."\nProjekat (ako je vezan jedan): ".($zapisnik->project?->name ?: '—')
            ."\n".$this->catalogPromptBlock($catalog)
            ."\nNACRT JSON:\n".json_encode($payload, JSON_UNESCAPED_UNICODE);

        $timeout = min(90, (int) config('ai.ollama.zapisnik_timeout', 120));

        try {
            $raw = $this->ollama->chat([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ], $model, $timeout, $this->zapisnikChatOptions([
                'format' => 'json',
                'temperature' => 0.1,
                'num_predict' => 1400,
                'max_context_chars' => 14000,
            ]));
        } catch (\Throwable) {
            return $bag;
        }

        $raw = $this->stripModelNoise($raw);
        $parsed = json_decode($raw, true);
        if (! is_array($parsed) && preg_match('/\{.*\}/s', $raw, $m)) {
            $parsed = json_decode($m[0], true);
        }
        if (! is_array($parsed)) {
            return $bag;
        }

        $refined = $this->normalizeExtract($parsed);
        // zadrži grupe/imena/nereseno iz prvog prolaza ako refine ih nije dao
        if ($refined['grupe'] === []) {
            $refined['grupe'] = $bag['grupe'] ?? [];
        }
        if (($refined['oblasti'] ?? []) === []) {
            $refined['oblasti'] = $bag['oblasti'] ?? [];
        }
        if ($refined['imena'] === []) {
            $refined['imena'] = $bag['imena'];
        }
        if (($refined['nereseno'] ?? []) === []) {
            $refined['nereseno'] = $bag['nereseno'] ?? [];
        }

        $out = $this->dedupeBag($refined);

        // Ako refine previše „očisti“ i ostane prazno — vrati original
        return $this->bagIsTooThin($out) ? $bag : $out;
    }

    /**
     * @param  list<array{id:int,name:string,aliases:list<string>}>  $catalog
     * @return array{0: array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>, upadice: list<string>}, 1: ?string}
     */
    private function extractFactsOnce(MeetingZapisnik $zapisnik, string $chunk, string $model, array $catalog = []): array
    {
        $timeout = (int) config('ai.ollama.zapisnik_timeout', 120);
        if (str_contains(mb_strtolower($model), 'qwen') && str_contains($model, '14')) {
            $timeout = min($timeout, 75);
        }

        $type = MeetingZapisnik::normalizeMeetingType($zapisnik->meeting_type ?? null);
        $typeLabel = MeetingZapisnik::MEETING_TYPES[$type];
        // Tačan prompt iz uputstva (isti kao ChatGPT šablon)
        $uputstvoPrompt = MeetingZapisnik::promptForType($type);

        $grupaLabel = '—';
        if ($zapisnik->grupaRadova) {
            $g = $zapisnik->grupaRadova;
            $grupaLabel = trim(($g->sifra ? $g->sifra.' — ' : '').$g->naziv);
        }

        $meta = 'Tip sastanka: '.$typeLabel
            ."\nProjekat: ".($zapisnik->project?->name ?: '—')
            ."\nGrupa radova: ".$grupaLabel
            ."\nDatum: ".($zapisnik->meeting_date?->format('d.m.Y') ?: '—')
            ."\nNaslov: ".($zapisnik->title ?: '—')
            ."\n\n".$this->catalogPromptBlock($catalog)
            ."\n\n=== UPUTSTVO / PROMPT (kao u ChatGPT) ===\n"
            .$uputstvoPrompt;
        if ($type === 'kooperanti' && $grupaLabel !== '—') {
            $meta .= "\n\nFOKUS: Ovaj sastanak sa kooperantima odnosi se na grupu radova „{$grupaLabel}“. "
                .'U temama, zaključcima i zadacima ističi kooperante i obaveze vezane za tu grupu radova.';
        }

        $system = <<<'SYS'
Ti si AI zapisničar građevinskih sastanaka. Ulaz = Whisper ASR (sirovi, često izokrenut transkript).
ZADATAK: izvuci PROFESIONALAN zapisnik, ne prepisuj transkript.
Prati uputstvo u user poruci. Ne izmišljaj. Odgovori SAMO JSON-om:
{"imena":["Ime"],"oblasti":[{"tema":"BZR|KVALITET RADOVA|DINAMIKA IZVOĐENJA|KAŠNJENJE RADOVA|FINANSIJE|NABAVKA / UGOVARANJE|NOVI PROJEKAT|RAZNO","projekti":[{"naziv":"TAČAN naziv projekta","stavke":["konkretna konstatacija"]}]}],"teme":[{"naslov":"jedna od obaveznih tema","kontekst":"projekat + šta se razmatra","prioritet":"visok|srednji|nizak"}],"dogovori":["zaključak sa projektom i temom"],"problemi":["problem sa projektom i temom"],"otvoreno":["pitanje"],"nerešeno_prošlo":["..."],"grupe":[{"naziv":"TAČAN naziv projekta iz liste","stavke":["konkretna konstatacija"]}],"zadaci":[{"ko":"...","sta":"šta uraditi, na kom projektu, u kojoj temi","rok":"...","tema":"DINAMIKA IZVOĐENJA"}],"upadice":["sporedna digresija"]}
OBAVEZNE TEME (DI.OB.01), ovim redom — ne izmišljaj druge naslove:
1) BZR  2) KVALITET RADOVA  3) DINAMIKA IZVOĐENJA  4) KAŠNJENJE RADOVA  5) FINANSIJE  6) NABAVKA / UGOVARANJE  7) NOVI PROJEKAT  8) RAZNO
DINAMIKA IZVOĐENJA ≠ KAŠNJENJE RADOVA:
- DINAMIKA = plan/redosled/montaža/isporuka/kada se kreće (npr. stubovi četvrtak, moleri petak).
- KAŠNJENJE = kasni, zaostaje, puca rok, X dana ispred/iza plana. Nikad ne stavi kašnjenje u dinamiku.
Unutar svake teme razdvoji PO PROJEKTU. Polje "oblasti" je obavezno za koordinacioni sastanak.
TEME — NE SMEJU BITI ŠTURE:
- Naslov mora biti jedna od 8 obaveznih tema. Kontekst = projekat + suština.
- Primer DOBRO: naslov "NABAVKA / UGOVARANJE", kontekst "Beo centar: LM Dekor nema kapacitet, Arkadijan van cene, alternativa do petka".
- Primer LOŠE: "Nabavka", "Beocentar", ili prepisana ASR rečenica.
PROJEKTI:
- Koristi TAČAN naziv iz liste aktivnih projekata. ASR često kaže Beocentar, bio centra, upinule, tropiku, araca — mapiraj na listu.
- Ako deo transkripta pređe na drugi projekat, nova grupa.
- Stavke u grupi su konkretne konstatacije, ne naslovi.
PONUDE: vraćena/odbijena/neprihvaćena/preskupa ponuda = prioritet visok; navedi predmet, razlog, sledeći korak, ko, rok ako postoje.
Upadice: šala, privatno, „ne čuje se“, parking/kafa, ASR šum.
SYS;

        $user = $meta."\n\n=== TRANSKRIPT ===\n".$chunk."\n\n=== JSON ===";

        try {
            $raw = $this->ollama->chat([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ], $model, $timeout, $this->zapisnikChatOptions([
                'format' => 'json',
                'temperature' => 0.12,
                'num_predict' => 2200,
                'max_context_chars' => 16000,
            ]));
        } catch (\Throwable $e) {
            return [$this->emptyBag(), $e->getMessage()];
        }

        $raw = $this->stripModelNoise($raw);
        $parsed = json_decode($raw, true);
        if (! is_array($parsed) && preg_match('/\{.*\}/s', $raw, $m)) {
            $parsed = json_decode($m[0], true);
        }
        if (! is_array($parsed)) {
            return [$this->emptyBag(), 'Nevalidan JSON: '.mb_substr($raw, 0, 160)];
        }

        return [$this->normalizeExtract($parsed), null];
    }

    private function stripModelNoise(string $raw): string
    {
        $raw = preg_replace('/<think>[\s\S]*?<\/think>/iu', '', $raw) ?? $raw;
        $raw = preg_replace('/```(?:json)?\s*([\s\S]*?)```/u', '$1', $raw) ?? $raw;

        return trim($raw);
    }

    /**
     * @param  list<array{id:int,name:string,aliases:list<string>}>  $catalog
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}
     */
    private function heuristicExtract(string $text, array $catalog = []): array
    {
        $bag = $this->emptyBag();
        $parts = preg_split('/(?<=[.!?])\s+|\n+/u', $text) ?: [];
        $signals = '/\b(dogovor|dogovoreno|treba|mora|kontakt|zadatak|rok|ponud|vraćen|vracen|odbijen|neprihvaćen|neprihvacen|korigovan|preskup|ugovor|nabavka|gradilišt|hrvatsk|mađarsk|poljsk|kadar|arhitekt|trošak|cena|panel|MEP|proizvod|projekat|saradnja|firma)\w*/iu';

        $currentProject = null;
        foreach ($parts as $p) {
            $p = trim($p);
            $matched = $this->matchOfficialProject($p, $catalog);
            if ($matched) {
                $currentProject = $matched;
            }
            if (mb_strlen($p) < 24 || mb_strlen($p) > 420) {
                continue;
            }
            if (! preg_match($signals, $p)) {
                continue;
            }
            if (preg_match('/\b(znaš|mislim|ajde|ovaj|čekaj|ne čuje)\b/iu', $p) && mb_strlen($p) < 55) {
                continue;
            }
            $short = $this->shortenKonstatacija($p);
            $project = $currentProject ?: 'Nerazvrstano';
            $tema = $this->classifyItemTheme($p);
            $item = $project.': '.$short;
            if (count($bag['dogovori']) < 24) {
                $bag['dogovori'][] = $item;
            }
            $foundOblast = false;
            foreach ($bag['oblasti'] as $i => $oblast) {
                if (($oblast['tema'] ?? '') === $tema) {
                    $foundProj = false;
                    foreach ($oblast['projekti'] as $j => $proj) {
                        if (mb_strtolower($proj['naziv']) === mb_strtolower($project)) {
                            $bag['oblasti'][$i]['projekti'][$j]['stavke'][] = $short;
                            $foundProj = true;
                            break;
                        }
                    }
                    if (! $foundProj) {
                        $bag['oblasti'][$i]['projekti'][] = ['naziv' => $project, 'stavke' => [$short]];
                    }
                    $foundOblast = true;
                    break;
                }
            }
            if (! $foundOblast) {
                $bag['oblasti'][] = [
                    'tema' => $tema,
                    'projekti' => [['naziv' => $project, 'stavke' => [$short]]],
                ];
            }
            if ($currentProject) {
                $found = false;
                foreach ($bag['grupe'] as $i => $g) {
                    if (mb_strtolower($g['naziv']) === mb_strtolower($currentProject)) {
                        $bag['grupe'][$i]['stavke'][] = $short;
                        $found = true;
                        break;
                    }
                }
                if (! $found) {
                    $bag['grupe'][] = ['naziv' => $currentProject, 'stavke' => [$short]];
                }
            }
        }

        if (preg_match_all('/\b([A-ZŠĐČĆŽ][\p{Ll}šđčćž]{2,}(?:\s+[A-ZŠĐČĆŽ][\p{Ll}šđčćž]{2,})?)\b/u', $text, $m)) {
            foreach (array_unique($m[1]) as $name) {
                if (count($bag['imena']) >= 15) {
                    break;
                }
                if (preg_match('/^(The|And|For|With|This|That|Kada|Kako|Znači|Mislim|Čekaj|Vidim|Moramo|Tako|Ajmo|Hoćemo|Dobro|Znači)$/u', $name)) {
                    continue;
                }
                if ($this->matchOfficialProject($name, $catalog)) {
                    continue;
                }
                $bag['imena'][] = $name;
            }
        }

        return $bag;
    }

    /**
     * Poslednji rezort: uzmi smislene rečenice iz ASR-a kao nacrt dogovora.
     *
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}
     */
    private function sentenceFallback(string $text): array
    {
        $bag = $this->emptyBag();
        $parts = preg_split('/(?<=[.!?])\s+|\n+/u', $text) ?: [];
        foreach ($parts as $p) {
            $p = trim($p);
            if (mb_strlen($p) < 25 || mb_strlen($p) > 320) {
                continue;
            }
            // Preskoči čist filler
            $fillers = preg_match_all('/\b(znaš|znas|mislim|ajde|ovaj|ono)\b/iu', $p) ?: 0;
            if ($fillers >= 3) {
                continue;
            }
            if (count($bag['dogovori']) < 12) {
                $bag['dogovori'][] = $p;
            }
            if (count($bag['teme']) < 8) {
                $bag['teme'][] = mb_substr($p, 0, 80).(mb_strlen($p) > 80 ? '…' : '');
            }
            if (count($bag['dogovori']) >= 12) {
                break;
            }
        }

        // Ako i dalje ništa — isečci po zarezima / razmacima
        if ($bag['dogovori'] === [] && mb_strlen($text) > 40) {
            $chunk = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
            for ($i = 0; $i < 8; $i++) {
                $slice = trim(mb_substr($chunk, $i * 180, 180));
                if (mb_strlen($slice) < 25) {
                    break;
                }
                $bag['dogovori'][] = $slice.(mb_strlen($chunk) > ($i + 1) * 180 ? '…' : '');
                $bag['teme'][] = mb_substr($slice, 0, 70).(mb_strlen($slice) > 70 ? '…' : '');
            }
        }

        // Ultimativni rezort: ceo tekst kao jedna tačka (bolje nego greška)
        if ($bag['dogovori'] === [] && mb_strlen($text) >= 20) {
            $one = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
            $bag['dogovori'][] = mb_substr($one, 0, 400).(mb_strlen($one) > 400 ? '…' : '');
            $bag['teme'][] = mb_substr($one, 0, 80).(mb_strlen($one) > 80 ? '…' : '');
        }

        return $bag;
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}
     */
    private function normalizeExtract(array $parsed): array
    {
        $strings = function (mixed $v): array {
            if (! is_array($v)) {
                return is_string($v) && trim($v) !== '' ? [trim($v)] : [];
            }
            $out = [];
            foreach ($v as $item) {
                if (is_string($item) && trim($item) !== '') {
                    $out[] = trim($item);
                } elseif (is_array($item)) {
                    $s = trim(implode(' — ', array_filter(array_map('strval', $item))));
                    if ($s !== '') {
                        $out[] = $s;
                    }
                }
            }

            return $out;
        };

        $zadaci = [];
        $rawTasks = $parsed['zadaci'] ?? $parsed['action_items'] ?? $parsed['tasks'] ?? [];
        if (is_array($rawTasks)) {
            foreach ($rawTasks as $t) {
                if (is_string($t) && trim($t) !== '') {
                    $zadaci[] = ['ko' => 'TBD', 'sta' => trim($t), 'rok' => 'TBD', 'tema' => ''];
                    continue;
                }
                if (! is_array($t)) {
                    continue;
                }
                $sta = trim((string) ($t['sta'] ?? $t['what'] ?? $t['task'] ?? $t['zadatak'] ?? ''));
                if ($sta === '') {
                    continue;
                }
                $zadaci[] = [
                    'ko' => trim((string) ($t['ko'] ?? $t['who'] ?? $t['odgovoran'] ?? 'TBD')) ?: 'TBD',
                    'sta' => $sta,
                    'rok' => trim((string) ($t['rok'] ?? $t['due'] ?? $t['deadline'] ?? 'TBD')) ?: 'TBD',
                    'tema' => trim((string) ($t['tema'] ?? $t['oblast'] ?? '')),
                ];
            }
        }

        $grupe = [];
        $rawGroups = $parsed['grupe'] ?? $parsed['groups'] ?? [];
        if (is_array($rawGroups)) {
            foreach ($rawGroups as $g) {
                if (! is_array($g)) {
                    continue;
                }
                $naziv = trim((string) ($g['naziv'] ?? $g['name'] ?? $g['projekat'] ?? $g['kooperant'] ?? ''));
                $stavke = $strings($g['stavke'] ?? $g['items'] ?? $g['tacke'] ?? []);
                if ($naziv === '' && $stavke === []) {
                    continue;
                }
                $grupe[] = [
                    'naziv' => $naziv !== '' ? $naziv : 'Ostalo',
                    'stavke' => $stavke,
                ];
            }
        }

        $teme = [];
        $upadice = $strings($parsed['upadice'] ?? $parsed['digressions'] ?? $parsed['side'] ?? []);
        $rawTeme = $parsed['teme'] ?? $parsed['topics'] ?? $parsed['agenda'] ?? [];
        if (is_array($rawTeme)) {
            foreach ($rawTeme as $t) {
                if (is_string($t) && trim($t) !== '') {
                    $teme[] = trim($t);
                    continue;
                }
                if (! is_array($t)) {
                    continue;
                }
                $naslov = trim((string) ($t['naslov'] ?? $t['title'] ?? $t['tema'] ?? $t['text'] ?? ''));
                if ($naslov === '') {
                    continue;
                }
                $kontekst = trim((string) (
                    $t['kontekst']
                    ?? $t['odnosi_se']
                    ?? $t['odnosi_se_na']
                    ?? $t['context']
                    ?? $t['opis']
                    ?? $t['about']
                    ?? ''
                ));
                $full = $naslov;
                if ($kontekst !== '' && ! str_contains(mb_strtolower($naslov), mb_strtolower(mb_substr($kontekst, 0, 24)))) {
                    $full = rtrim($naslov, " \t.—-").' — '.$kontekst;
                }
                $prio = mb_strtolower(trim((string) ($t['prioritet'] ?? $t['priority'] ?? $t['nivo'] ?? 'srednji')));
                if (in_array($prio, ['nizak', 'low', 'upadica', 'noise', 'spam'], true)) {
                    $upadice[] = $full;
                    continue;
                }
                $teme[] = $full;
            }
        }

        $oblasti = [];
        $rawOblasti = $parsed['oblasti'] ?? $parsed['teme_po_projektu'] ?? [];
        if (is_array($rawOblasti)) {
            foreach ($rawOblasti as $oblast) {
                if (! is_array($oblast)) {
                    continue;
                }
                $tema = $this->normalizeKoordinacionaTema((string) ($oblast['tema'] ?? $oblast['naziv'] ?? $oblast['oblast'] ?? ''));
                $projekti = [];
                $rawProj = $oblast['projekti'] ?? $oblast['grupe'] ?? [];
                if (is_array($rawProj)) {
                    foreach ($rawProj as $proj) {
                        if (! is_array($proj)) {
                            continue;
                        }
                        $naziv = trim((string) ($proj['naziv'] ?? $proj['projekat'] ?? $proj['name'] ?? ''));
                        $stavke = $strings($proj['stavke'] ?? $proj['items'] ?? []);
                        if ($naziv === '' && $stavke === []) {
                            continue;
                        }
                        $projekti[] = [
                            'naziv' => $naziv !== '' ? $naziv : 'Nerazvrstano',
                            'stavke' => $stavke,
                        ];
                    }
                }
                if ($tema === '' && $projekti === []) {
                    continue;
                }
                $oblasti[] = [
                    'tema' => $tema !== '' ? $tema : 'RAZNO',
                    'projekti' => $projekti,
                ];
            }
        }

        return [
            'imena' => $strings($parsed['imena'] ?? $parsed['participants'] ?? []),
            'teme' => $teme,
            'dogovori' => $strings($parsed['dogovori'] ?? $parsed['decisions'] ?? $parsed['conclusions'] ?? []),
            'problemi' => $strings($parsed['problemi'] ?? $parsed['problems'] ?? []),
            'otvoreno' => $strings($parsed['otvoreno'] ?? $parsed['open_questions'] ?? []),
            'nereseno' => $strings($parsed['nerešeno_prošlo'] ?? $parsed['nereseno'] ?? $parsed['unresolved'] ?? []),
            'grupe' => $grupe,
            'oblasti' => $oblasti,
            'zadaci' => $zadaci,
            'upadice' => $upadice,
            'teme_matrix' => [],
        ];
    }

    /**
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, nereseno: list<string>, grupe: list<array{naziv: string, stavke: list<string>}>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>, upadice: list<string>}
     */
    private function emptyBag(): array
    {
        return [
            'teme' => [],
            'dogovori' => [],
            'problemi' => [],
            'otvoreno' => [],
            'nereseno' => [],
            'grupe' => [],
            'oblasti' => [],
            'imena' => [],
            'zadaci' => [],
            'upadice' => [],
            'teme_matrix' => [],
        ];
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, nereseno: list<string>, grupe: list<array{naziv: string, stavke: list<string>}>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>, upadice?: list<string>}  $a
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, nereseno: list<string>, grupe: list<array{naziv: string, stavke: list<string>}>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>, upadice?: list<string>}  $b
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, nereseno: list<string>, grupe: list<array{naziv: string, stavke: list<string>}>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>, upadice: list<string>}
     */
    private function mergeBags(array $a, array $b): array
    {
        return [
            'teme' => array_merge($a['teme'], $b['teme']),
            'dogovori' => array_merge($a['dogovori'], $b['dogovori']),
            'problemi' => array_merge($a['problemi'], $b['problemi']),
            'otvoreno' => array_merge($a['otvoreno'], $b['otvoreno']),
            'nereseno' => array_merge($a['nereseno'] ?? [], $b['nereseno'] ?? []),
            'grupe' => array_merge($a['grupe'] ?? [], $b['grupe'] ?? []),
            'oblasti' => array_merge($a['oblasti'] ?? [], $b['oblasti'] ?? []),
            'imena' => array_merge($a['imena'], $b['imena']),
            'zadaci' => array_merge($a['zadaci'], $b['zadaci']),
            'upadice' => array_merge($a['upadice'] ?? [], $b['upadice'] ?? []),
            'teme_matrix' => [],
        ];
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, nereseno?: list<string>, grupe?: list<array{naziv: string, stavke: list<string>}>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>, upadice?: list<string>}  $bag
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, nereseno: list<string>, grupe: list<array{naziv: string, stavke: list<string>}>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>, upadice: list<string>}
     */
    private function dedupeBag(array $bag): array
    {
        $bag['nereseno'] = $bag['nereseno'] ?? [];
        $bag['grupe'] = $bag['grupe'] ?? [];
        $bag['oblasti'] = $bag['oblasti'] ?? [];
        $bag['upadice'] = $bag['upadice'] ?? [];
        $bag['teme_matrix'] = $bag['teme_matrix'] ?? [];

        foreach (['teme', 'dogovori', 'problemi', 'otvoreno', 'nereseno', 'imena', 'upadice'] as $key) {
            $bag[$key] = $this->uniqueFuzzyStrings($bag[$key]);
        }

        $seen = [];
        $tasks = [];
        foreach ($bag['zadaci'] as $t) {
            $sig = mb_strtolower(trim($t['ko'].'|'.$t['sta']));
            $sig = mb_substr(preg_replace('/\s+/u', ' ', $sig) ?? $sig, 0, 120);
            $dup = false;
            foreach ($seen as $prev) {
                similar_text($sig, $prev, $pct);
                if ($pct >= 88.0) {
                    $dup = true;
                    break;
                }
            }
            if ($dup) {
                continue;
            }
            $seen[] = $sig;
            $tasks[] = $t;
        }
        $bag['zadaci'] = $tasks;

        $ban = '/revolving|eurozon|evrozon|preduzetništv|konzalting agenc/iu';
        foreach (['teme', 'dogovori', 'problemi', 'otvoreno', 'nereseno'] as $key) {
            $bag[$key] = array_values(array_filter(
                $bag[$key],
                fn (string $s) => ! preg_match($ban, $s)
            ));
        }

        $seenG = [];
        $groups = [];
        foreach ($bag['grupe'] as $g) {
            $naziv = trim((string) ($g['naziv'] ?? ''));
            $stavke = $this->uniqueFuzzyStrings(is_array($g['stavke'] ?? null) ? $g['stavke'] : []);
            if ($naziv === '' && $stavke === []) {
                continue;
            }
            $sig = mb_strtolower($naziv !== '' ? $naziv : implode('|', array_slice($stavke, 0, 2)));
            if (isset($seenG[$sig])) {
                $idx = $seenG[$sig];
                $groups[$idx]['stavke'] = $this->uniqueFuzzyStrings(array_merge($groups[$idx]['stavke'], $stavke));
                continue;
            }
            $seenG[$sig] = count($groups);
            $groups[] = ['naziv' => $naziv !== '' ? $naziv : 'Ostalo', 'stavke' => $stavke];
        }
        $bag['grupe'] = $groups;

        // Tema koja je ujedno u upadice → ostaje samo u upadice
        if (($bag['upadice'] ?? []) !== []) {
            $upKeep = [];
            foreach ($bag['teme'] as $t) {
                $sig = mb_strtolower(preg_replace('/\s+/u', ' ', $t) ?? $t);
                $isUp = false;
                foreach ($bag['upadice'] as $u) {
                    $us = mb_strtolower(preg_replace('/\s+/u', ' ', $u) ?? $u);
                    similar_text(mb_substr($sig, 0, 120), mb_substr($us, 0, 120), $pct);
                    if ($pct >= 82.0) {
                        $isUp = true;
                        break;
                    }
                }
                if (! $isUp) {
                    $upKeep[] = $t;
                }
            }
            $bag['teme'] = $upKeep;
        }

        return $bag;
    }

    /**
     * @param  list<string>  $items
     * @return list<string>
     */
    private function uniqueFuzzyStrings(array $items): array
    {
        $kept = [];
        $sigs = [];
        foreach ($items as $item) {
            $item = trim($item);
            if ($item === '' || mb_strlen($item) < 4) {
                continue;
            }
            if (preg_match('/^(potrebna je|razmatrana? je potreba|ispuniti potrebe projekta)/iu', $item)) {
                continue;
            }
            $sig = mb_strtolower(preg_replace('/\s+/u', ' ', $item) ?? $item);
            $sig = mb_substr($sig, 0, 140);
            $dup = false;
            foreach ($sigs as $prev) {
                similar_text($sig, $prev, $pct);
                if ($pct >= 85.0) {
                    $dup = true;
                    break;
                }
            }
            if ($dup) {
                continue;
            }
            $sigs[] = $sig;
            $kept[] = $item;
        }

        return $kept;
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $bag
     */
    private function bagIsTooThin(array $bag): bool
    {
        $groupItems = 0;
        foreach ($bag['grupe'] ?? [] as $g) {
            $groupItems += count($g['stavke'] ?? []);
        }

        foreach ($bag['oblasti'] ?? [] as $oblast) {
            foreach ($oblast['projekti'] ?? [] as $proj) {
                $groupItems += count($proj['stavke'] ?? []);
            }
        }

        $score = count($bag['teme'])
            + count($bag['dogovori']) * 2
            + count($bag['zadaci']) * 2
            + count($bag['problemi'])
            + count($bag['otvoreno'])
            + count($bag['nereseno'] ?? [])
            + $groupItems;

        return $score < 2;
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, nereseno?: list<string>, grupe?: list<array{naziv: string, stavke: list<string>}>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $bag
     */
    private function composeDiscussion(MeetingZapisnik $zapisnik, array $bag): string
    {
        $type = MeetingZapisnik::normalizeMeetingType($zapisnik->meeting_type ?? null);
        $lines = [];
        $head = $zapisnik->meetingTypeLabel();
        if ($zapisnik->project?->name) {
            $head .= ' — '.$zapisnik->project->name;
        }
        if ($zapisnik->meeting_date) {
            $head .= ' ('.$zapisnik->meeting_date->format('d.m.Y').')';
        }
        $lines[] = $head.'.';
        $lines[] = '';

        if ($zapisnik->isCoordinationMeeting()) {
            $matrix = $bag['teme_matrix'] ?? [];
            if ($matrix === []) {
                $bag = $this->buildThemeMatrix($zapisnik, $bag, $this->activeProjectCatalog());
                $matrix = $bag['teme_matrix'] ?? [];
            }
            $lines[] = 'Format DI.OB.01: teme sastanka, unutar teme po projektu.';
            $lines[] = 'DINAMIKA IZVOĐENJA i KAŠNJENJE RADOVA su odvojene teme.';
            $lines[] = '';
            $lines[] = $this->formatThemeMatrix($matrix, true);
            if ($bag['zadaci'] !== []) {
                $lines[] = '';
                $lines[] = 'Dogovorene aktivnosti:';
                foreach ($bag['zadaci'] as $t) {
                    $lines[] = '- '.$t['ko'].' — '.$t['sta'].' — rok: '.$t['rok'];
                }
            }

            return trim(implode("\n", $lines));
        }

        $lines[] = 'Zapisnik je grupisan po aktivnim projektima. Sirovi transkript nije kopiran ovde.';
        $lines[] = '';

        $n = 1;
        $groupLabel = match ($type) {
            'kooperanti' => 'Po kooperantima',
            'koordinacioni' => 'Po projektima',
            default => 'Grupisane teme',
        };
        if (($bag['grupe'] ?? []) !== []) {
            $lines[] = $n.') '.$groupLabel.':';
            foreach ($bag['grupe'] as $g) {
                $lines[] = '   '.$g['naziv'].':';
                foreach ($g['stavke'] as $s) {
                    $lines[] = '      - '.$s;
                }
            }
            $lines[] = '';
            $n++;
        }
        if ($bag['teme'] !== [] && ($bag['grupe'] ?? []) === []) {
            $lines[] = $n.') Teme koje su obrađene:';
            foreach ($bag['teme'] as $t) {
                $lines[] = '   - '.$t;
            }
            $lines[] = '';
            $n++;
        }
        if ($bag['dogovori'] !== []) {
            $lines[] = $n.') Dogovori i odluke:';
            foreach ($bag['dogovori'] as $d) {
                $lines[] = '   - '.$d;
            }
            $lines[] = '';
            $n++;
        }
        if ($bag['problemi'] !== []) {
            $lines[] = $n.') Uočeni problemi / rizici:';
            foreach ($bag['problemi'] as $p) {
                $lines[] = '   - '.$p;
            }
            $lines[] = '';
            $n++;
        }
        if ($bag['otvoreno'] !== []) {
            $lines[] = $n.') Otvorena pitanja:';
            foreach ($bag['otvoreno'] as $o) {
                $lines[] = '   - '.$o;
            }
            $lines[] = '';
            $n++;
        }
        if (($bag['nereseno'] ?? []) !== []) {
            $lines[] = $n.') Nerešeno od prošlog sastanka:';
            foreach ($bag['nereseno'] as $o) {
                $lines[] = '   - '.$o;
            }
            $lines[] = '';
            $n++;
        }
        if ($bag['zadaci'] !== []) {
            $lines[] = $n.') Dogovorene aktivnosti (pregled):';
            foreach ($bag['zadaci'] as $t) {
                $lines[] = '   - '.$t['ko'].' — '.$t['sta'].' — rok: '.$t['rok'];
            }
            $lines[] = '';
            $n++;
        }
        if (($bag['upadice'] ?? []) !== []) {
            $lines[] = $n.') Sporedno / upadice (nije u zaključcima):';
            foreach (array_slice($bag['upadice'], 0, 8) as $u) {
                $lines[] = '   - '.$u;
            }
        }

        return trim(implode("\n", $lines));
    }

    /**
     * Ollama prolaz: čitljiv srpski (latinica) iz šumnog Whisper ASR-a.
     * Ne sažima — ispravlja gramatiku, pravopis i očigledne pogrešne reči.
     *
     * @return array{0: string, 1: ?string} [tekst, greška|null]
     */
    private function polishTranscriptGrammar(string $text, string $model): array
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) < 80) {
            return [$text, null];
        }

        $maxPolish = (int) config('ai.ollama.zapisnik_polish_chars', 28000);
        $head = $text;
        $tail = '';
        if ($maxPolish > 0 && mb_strlen($text) > $maxPolish) {
            $head = mb_substr($text, 0, $maxPolish);
            $tail = mb_substr($text, $maxPolish);
        }

        $chunks = $this->chunkTranscript($head, 2000, 120);
        if ($chunks === []) {
            return [$text, null];
        }

        $system = <<<'SYS'
Ti uređuješ Whisper ASR transkript građevinskog sastanka na srpskom (latinica).
ZADATAK: vrati ISTI sadržaj kao čitljiv, gramatički ispravan tekst.
PRAVILA:
1. Ispravi pravopis, padeže, interpunkciju i očigledne ASR greške (npr. knavu→Knauf, evrosku→EU, panela/panel, Hrvatsku/Srbiju, MEP, sprinkler).
2. Ukloni besmislena ponavljanja tipa „Imaš i to. Imaš i to.“ ili „da, da, da, da“.
3. NE SAŽIMAJ. NE izostavljaj teme, imena, brojeve, firme, projekte, dogovore.
4. NE izmišljaj nove odluke. Ako je rečenica nejasna, uredi je najbliže smislu, bez dodavanja činjenica.
5. Zadrži približno istu dužinu. Piši pasusima. Samo uređen tekst — bez uvoda, bez markdowna, bez „Evo:“.
SYS;

        $timeout = min(90, (int) config('ai.ollama.zapisnik_timeout', 120));
        $out = [];
        $errors = 0;
        $lastErr = null;

        foreach ($chunks as $i => $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '') {
                continue;
            }
            try {
                $raw = $this->ollama->chat([
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => "Deo ".($i + 1)."/".count($chunks)." — uredi samo ovaj deo:\n\n".$chunk],
                ], $model, $timeout, $this->zapisnikChatOptions([
                    'temperature' => 0.15,
                    'num_predict' => min(2800, max(400, (int) (mb_strlen($chunk) * 1.35))),
                    'max_context_chars' => 6000,
                ]));
            } catch (\Throwable $e) {
                $errors++;
                $lastErr = $e->getMessage();
                $out[] = $chunk;
                // Ako prva 2 chunka padnu — nema smisla trošiti vreme
                if ($i < 2 && $errors >= 2) {
                    return [$text, $lastErr];
                }

                continue;
            }

            $polished = trim($this->stripModelNoise((string) $raw));
            // Ako model previše skrati (>45% kraće) — zadrži original chunk
            if ($polished === '' || mb_strlen($polished) < (int) (mb_strlen($chunk) * 0.55)) {
                $out[] = $chunk;
            } else {
                $out[] = $polished;
            }
        }

        $joined = trim(implode("\n\n", $out));
        if ($joined === '') {
            return [$text, $lastErr ?? 'prazan polish'];
        }

        if ($tail !== '') {
            $joined .= "\n\n[…nastavak bez AI gramatike — light clean…]\n\n".$this->lightCleanAsr($tail);
        }

        return [$this->lightCleanAsr($joined), $errors > 0 ? $lastErr : null];
    }

    /**
     * Puniji tok: uređen Whisper tekst u pasusima (bez jakog sažimanja).
     */
    private function composeDetailedTranscript(string $cleaned): string
    {
        $text = trim($cleaned);
        if ($text === '') {
            return '';
        }

        // Soft limit radi UI/DB — ostavi ~veliki deo sastanka
        $maxChars = (int) config('ai.ollama.zapisnik_transcript_chars', 60000);
        if ($maxChars > 0 && mb_strlen($text) > $maxChars) {
            $text = mb_substr($text, 0, $maxChars)."\n\n[…nastavak skraćen radi dužine — vidi sirovi Whisper ako treba ceo tekst…]";
        }

        $parts = preg_split('/(?<=[.!?])\s+|\n+/u', $text) ?: [];
        $sentences = [];
        $prevNorm = '';
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p === '' || mb_strlen($p) < 8) {
                continue;
            }
            // baci očigledan filler / petlje
            if (preg_match('/^(da[,.]?\s*){3,}$/iu', $p)) {
                continue;
            }
            $fillers = preg_match_all('/\b(uhm+|hm+|aa+|ee+)\b/iu', $p) ?: 0;
            if ($fillers >= 2 && mb_strlen($p) < 40) {
                continue;
            }
            $norm = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $p) ?? $p);
            if ($norm !== '' && $norm === $prevNorm) {
                continue;
            }
            $prevNorm = $norm;
            $sentences[] = rtrim($p, " \t").(preg_match('/[.!?…]$/u', $p) ? '' : '.');
        }

        if ($sentences === []) {
            return $text;
        }

        $paragraphs = [];
        $buf = [];
        foreach ($sentences as $s) {
            $buf[] = $s;
            $bufLen = mb_strlen(implode(' ', $buf));
            if (count($buf) >= 4 || $bufLen >= 420) {
                $paragraphs[] = implode(' ', $buf);
                $buf = [];
            }
        }
        if ($buf !== []) {
            $paragraphs[] = implode(' ', $buf);
        }

        return implode("\n\n", $paragraphs);
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $bag
     */
    private function composeParticipants(MeetingZapisnik $zapisnik, array $bag): string
    {
        $known = trim((string) ($zapisnik->participants ?? ''));
        if ($known !== '') {
            return $known;
        }
        $names = array_values(array_filter(
            $this->uniqueFuzzyStrings($bag['imena']),
            function (string $n) {
                if (mb_strlen($n) < 4 || mb_strlen($n) > 40) {
                    return false;
                }
                if (preg_match('/\d{3,}/', $n)) {
                    return false;
                }
                if (preg_match('/^(čekaj|vidim|moramo|tako|ajmo|hoćemo|državši|dobro|znači|beocentar|daniela|ivane)$/iu', $n)) {
                    return false;
                }
                $words = preg_split('/\s+/u', $n) ?: [];
                if (count($words) > 3) {
                    return false;
                }

                return (bool) preg_match('/^\p{Lu}[\p{L}\-\']+(?:\s+\p{Lu}[\p{L}\-\']+)?$/u', $n);
            }
        ));

        return implode('; ', array_slice($names, 0, 20));
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $bag
     */
    private function composeAgenda(MeetingZapisnik $zapisnik, array $bag): string
    {
        $type = MeetingZapisnik::normalizeMeetingType($zapisnik->meeting_type ?? null);
        if ($zapisnik->isCoordinationMeeting()) {
            $lines = [];
            foreach (MeetingZapisnik::KOORDINACIONI_TEME as $i => $tema) {
                $lines[] = ($i + 1).'. '.$tema;
            }

            return implode("\n", $lines);
        }

        $lines = [];
        if (($bag['grupe'] ?? []) !== []) {
            $i = 1;
            foreach ($bag['grupe'] as $g) {
                $naziv = trim((string) ($g['naziv'] ?? 'Ostalo'));
                $stavke = array_slice($g['stavke'] ?? [], 0, 8);
                if ($stavke === []) {
                    $lines[] = $i.'. '.$naziv;
                } else {
                    $lines[] = $i.'. '.$naziv;
                    foreach ($stavke as $s) {
                        $lines[] = '   - '.$s;
                    }
                }
                $i++;
            }

            return implode("\n", $lines);
        }

        foreach (array_slice($bag['teme'], 0, 16) as $i => $t) {
            $lines[] = ($i + 1).'. '.trim($t);
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $bag
     */
    private function composeConclusions(MeetingZapisnik $zapisnik, array $bag): string
    {
        $type = MeetingZapisnik::normalizeMeetingType($zapisnik->meeting_type ?? null);
        if ($zapisnik->isCoordinationMeeting()) {
            $matrix = $bag['teme_matrix'] ?? [];
            if ($matrix === []) {
                $bag = $this->buildThemeMatrix($zapisnik, $bag, $this->activeProjectCatalog());
                $matrix = $bag['teme_matrix'] ?? [];
            }
            if ($matrix !== []) {
                return $this->formatThemeMatrix($matrix, true);
            }
        }

        if (($bag['grupe'] ?? []) !== []) {
            $blocks = [];
            foreach ($bag['grupe'] as $g) {
                $naziv = trim((string) ($g['naziv'] ?? 'Ostalo'));
                $stavke = $g['stavke'] ?? [];
                if ($stavke === []) {
                    continue;
                }
                $block = [$naziv];
                foreach ($stavke as $s) {
                    $block[] = str_starts_with($s, '-') ? $s : '- '.$s;
                }
                $blocks[] = implode("\n", $block);
            }
            $extra = array_merge($bag['problemi'] ?? [], $bag['otvoreno'] ?? []);
            if ($extra !== []) {
                $block = ['Dodatno / otvoreno'];
                foreach (array_slice($extra, 0, 12) as $s) {
                    $block[] = str_starts_with($s, '-') ? $s : '- '.$s;
                }
                $blocks[] = implode("\n", $block);
            }

            return implode("\n\n", $blocks);
        }

        $items = array_merge($bag['dogovori'], $bag['problemi']);
        if ($items === [] && $bag['otvoreno'] !== []) {
            $items = array_map(fn ($o) => 'Otvoreno: '.$o, $bag['otvoreno']);
        }
        $lines = [];
        foreach (array_slice($items, 0, 24) as $item) {
            $lines[] = str_starts_with($item, '-') ? $item : '- '.$item;
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $bag
     */
    private function composeActions(MeetingZapisnik $zapisnik, array $bag): string
    {
        $lines = [];
        foreach (array_slice($bag['zadaci'], 0, 30) as $t) {
            $tema = $this->normalizeKoordinacionaTema((string) ($t['tema'] ?? ''));
            if ($tema === '') {
                $tema = $this->classifyItemTheme($t['sta'] ?? '');
            }
            $prefix = $zapisnik->isCoordinationMeeting() && $tema !== ''
                ? $tema.' — '
                : '';
            $lines[] = '- '.$prefix.$t['ko'].' — '.$t['sta'].' — '.$t['rok'];
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function zapisnikChatOptions(array $extra = []): array
    {
        return array_merge([
            'num_gpu' => (int) config('ai.ollama.zapisnik_num_gpu', 0),
            'keep_alive' => config('ai.ollama.zapisnik_keep_alive', '15m'),
        ], $extra);
    }

    /**
     * @return list<list<string>>
     */
    private function constructionNicknames(): array
    {
        return [
            ['beocentar', 'beo centar', 'beo centrum', 'bio centra', 'bio centar'],
            ['pinoles', 'upinule', 'pinole'],
            ['tropico', 'tropiku', 'tropiko'],
            ['aradac', 'araca'],
            ['otp'],
            ['gospera', 'gostara'],
            ['tisakop', 'tisa kop'],
            ['korac', 'korać'],
            ['feniks', 'feniksbus'],
            ['viva'],
        ];
    }

    private function shortenKonstatacija(string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        $text = trim((string) preg_replace('/^(znači|dobro|evo|ajde|tako|ovaj)[,.]?\s+/iu', '', $text));
        if (mb_strlen($text) > 220) {
            $text = rtrim(mb_substr($text, 0, 217)).'…';
        }

        return $text;
    }

    /**
     * @return list<array{id:int,name:string,aliases:list<string>}>
     */
    private function activeProjectCatalog(): array
    {
        return Project::query()
            ->where('status', 'aktivan')
            ->orderBy('name')
            ->get(['id', 'name', 'zavodni_broj', 'grad'])
            ->map(function (Project $project): array {
                return [
                    'id' => (int) $project->id,
                    'name' => trim((string) $project->name),
                    'aliases' => $this->projectAliases($project),
                ];
            })
            ->filter(fn (array $row): bool => $row['name'] !== '')
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function projectAliases(Project $project): array
    {
        $raw = array_filter([
            $project->name,
            $project->zavodni_broj,
            $project->grad,
        ]);
        $out = [];
        foreach ($raw as $value) {
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            $out[] = $value;
            $compact = preg_replace('/[\s\-_.\/]+/u', '', $value) ?? $value;
            if ($compact !== $value) {
                $out[] = $compact;
            }
            $withoutCode = trim((string) preg_replace('/^[\d.\-\/\s]+/u', '', $value));
            if ($withoutCode !== '' && mb_strtolower($withoutCode) !== mb_strtolower($value)) {
                $out[] = $withoutCode;
            }
            if (preg_match_all('/[\p{L}]{3,}/u', $value, $matches)) {
                foreach ($matches[0] as $token) {
                    if (! preg_match('/^(projekat|gradilište|gradiliste|objekat|centar|banka)$/iu', $token)) {
                        $out[] = $token;
                    }
                }
            }
        }

        $nameHay = mb_strtolower(preg_replace('/[\s\-_.\/]+/u', '', (string) $project->name) ?? '');
        foreach ($this->constructionNicknames() as $group) {
            $hit = false;
            foreach ($group as $nick) {
                $nickCompact = preg_replace('/[\s\-_.\/]+/u', '', mb_strtolower($nick)) ?? $nick;
                if ($nickCompact !== '' && str_contains($nameHay, $nickCompact)) {
                    $hit = true;
                    break;
                }
            }
            if ($hit) {
                foreach ($group as $nick) {
                    $out[] = $nick;
                }
            }
        }

        $uniq = [];
        foreach ($out as $alias) {
            $key = mb_strtolower($alias);
            if (mb_strlen($key) < 3) {
                continue;
            }
            $uniq[$key] = $alias;
        }

        return array_values($uniq);
    }

    /**
     * @param  list<array{id:int,name:string,aliases:list<string>}>  $catalog
     */
    private function catalogPromptBlock(array $catalog): string
    {
        if ($catalog === []) {
            return 'AKTIVNI PROJEKTI: (nema u bazi — grupiši po imenu iz transkripta).';
        }

        $lines = ['AKTIVNI PROJEKTI (koristi TAČAN naziv; ASR često izokrene ime):'];
        foreach (array_slice($catalog, 0, 80) as $project) {
            $alias = array_values(array_filter(
                $project['aliases'],
                fn (string $alias): bool => mb_strtolower($alias) !== mb_strtolower($project['name'])
            ));
            $aliasTxt = $alias !== [] ? ' | aliasi: '.implode(', ', array_slice($alias, 0, 8)) : '';
            $lines[] = '- '.$project['name'].$aliasTxt;
        }
        $lines[] = 'Mapiraj ASR varijante na ovu listu (npr. Beocentar/bio centra → projekat sa BEO; upinule → Pinoles; tropiku → Tropico; araca → Aradac).';
        $lines[] = 'Ne izmišljaj projekte van liste. Ako nije jasno, grupa „Nerazvrstano“.';

        return implode("\n", $lines);
    }

    /**
     * @param  list<array{id:int,name:string,aliases:list<string>}>  $catalog
     */
    private function matchOfficialProject(?string $text, array $catalog): ?string
    {
        $hay = mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', (string) $text));
        $hayCompact = preg_replace('/\s+/u', '', $hay) ?? $hay;
        if ($hay === '' || $catalog === []) {
            return null;
        }

        $best = null;
        $bestScore = 0;
        foreach ($catalog as $project) {
            foreach ($project['aliases'] as $alias) {
                $aliasLower = mb_strtolower($alias);
                $aliasCompact = preg_replace('/[\s\-_.\/]+/u', '', $aliasLower) ?? $aliasLower;
                $score = 0;
                $aliasLen = mb_strlen($aliasLower);
                if ($aliasLen <= 3) {
                    if ($aliasLower !== '' && preg_match('/\b'.preg_quote($aliasLower, '/').'\b/u', $hay)) {
                        $score = 100 + $aliasLen;
                    }
                } elseif ($aliasLower !== '' && (str_contains($hay, $aliasLower) || ($aliasCompact !== '' && str_contains($hayCompact, $aliasCompact)))) {
                    $score = 100 + $aliasLen;
                } elseif ($aliasLen >= 5) {
                    foreach (explode(' ', $hay) as $word) {
                        if (mb_strlen($word) < 5) {
                            continue;
                        }
                        similar_text($word, $aliasCompact, $pct);
                        if ($pct >= 78.0) {
                            $score = (int) $pct;
                            break;
                        }
                    }
                }
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $project['name'];
                }
            }
        }

        return $bestScore >= 78 ? $best : null;
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, nereseno?: list<string>, grupe?: list<array{naziv: string, stavke: list<string>}>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>, upadice?: list<string>}  $bag
     * @param  list<array{id:int,name:string,aliases:list<string>}>  $catalog
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, nereseno: list<string>, grupe: list<array{naziv: string, stavke: list<string>}>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>, upadice: list<string>}
     */
    private function remapBagToOfficialProjects(array $bag, array $catalog): array
    {
        if ($catalog === []) {
            return $this->dedupeBag($bag);
        }

        $merged = [];
        foreach ($bag['grupe'] ?? [] as $group) {
            $official = $this->matchOfficialProject($group['naziv'] ?? '', $catalog)
                ?: trim((string) ($group['naziv'] ?? 'Nerazvrstano'));
            if ($official === '') {
                $official = 'Nerazvrstano';
            }
            $merged[$official] = $this->uniqueFuzzyStrings(array_merge(
                $merged[$official] ?? [],
                is_array($group['stavke'] ?? null) ? $group['stavke'] : []
            ));
        }

        foreach (['teme', 'dogovori', 'problemi', 'otvoreno', 'nereseno'] as $key) {
            $rewritten = [];
            foreach ($bag[$key] ?? [] as $item) {
                $official = $this->matchOfficialProject($item, $catalog);
                $text = $item;
                if ($official && ! str_contains(mb_strtolower($item), mb_strtolower(mb_substr($official, 0, 10)))) {
                    $text = $official.': '.$item;
                }
                $rewritten[] = $text;
                if ($official) {
                    $merged[$official] = $this->uniqueFuzzyStrings(array_merge($merged[$official] ?? [], [$item]));
                }
            }
            $bag[$key] = $rewritten;
        }

        foreach ($bag['zadaci'] as $i => $task) {
            $official = $this->matchOfficialProject(($task['sta'] ?? '').' '.($task['ko'] ?? ''), $catalog);
            if ($official && ! str_contains(mb_strtolower((string) $task['sta']), mb_strtolower(mb_substr($official, 0, 10)))) {
                $bag['zadaci'][$i]['sta'] = $official.' — '.$task['sta'];
            }
            if ($official) {
                $merged[$official] = $this->uniqueFuzzyStrings(array_merge(
                    $merged[$official] ?? [],
                    [$task['ko'].' — '.$task['sta'].' — '.$task['rok']]
                ));
            }
        }

        $bag['grupe'] = [];
        foreach ($merged as $naziv => $stavke) {
            $bag['grupe'][] = ['naziv' => $naziv, 'stavke' => $stavke];
        }

        return $this->dedupeBag($bag);
    }

    private function normalizeKoordinacionaTema(string $raw): string
    {
        $n = mb_strtolower(trim($raw));
        $n = str_replace(['š', 'č', 'ć', 'ž', 'đ'], ['s', 'c', 'c', 'z', 'dj'], $n);

        return match (true) {
            $n === '' => '',
            str_contains($n, 'kasnjen') || str_contains($n, 'zaostaj') || str_contains($n, 'pucanje roka') => 'KAŠNJENJE RADOVA',
            str_contains($n, 'dinamik') => 'DINAMIKA IZVOĐENJA',
            $n === 'bzr' || str_contains($n, 'bezbedn') || str_contains($n, 'zastita na radu') => 'BZR',
            str_contains($n, 'kvalitet') => 'KVALITET RADOVA',
            str_contains($n, 'finans') || str_contains($n, 'cash') => 'FINANSIJE',
            str_contains($n, 'nabavk') || str_contains($n, 'ugovaran') || str_contains($n, 'ponud') => 'NABAVKA / UGOVARANJE',
            str_contains($n, 'novi projekt') => 'NOVI PROJEKAT',
            str_contains($n, 'razno') => 'RAZNO',
            default => in_array($raw, MeetingZapisnik::KOORDINACIONI_TEME, true) ? $raw : '',
        };
    }

    private function classifyItemTheme(string $text): string
    {
        $n = mb_strtolower($text);
        $n = str_replace(['š', 'č', 'ć', 'ž', 'đ'], ['s', 'c', 'c', 'z', 'dj'], $n);

        if (preg_match('/\b(kasni|kasnjen|zaostaj|iza plana|ispred plana|puca rok|prekora[cč]enje roka)\b/u', $n)) {
            return 'KAŠNJENJE RADOVA';
        }
        if (preg_match('/\b(bzr|bezbedn|zastita na radu|hse)\b/u', $n)) {
            return 'BZR';
        }
        if (preg_match('/\b(kvalitet|procuriv|curenj|reklamac|mikrocement)\b/u', $n)) {
            return 'KVALITET RADOVA';
        }
        if (preg_match('/\b(cash\s*flow|finansij|troskov)/u', $n)) {
            return 'FINANSIJE';
        }
        if (preg_match('/\b(ponud|nabavk|ugovor|izvodjac|kooperant|saglasnost)\w*/u', $n)) {
            return 'NABAVKA / UGOVARANJE';
        }
        if (preg_match('/\b(dinamik|montaz|isporuk|redosled|plan izvodjen|betonaz|stubov|parapetn)/u', $n)) {
            return 'DINAMIKA IZVOĐENJA';
        }
        if (preg_match('/\bnovi projekt/u', $n)) {
            return 'NOVI PROJEKAT';
        }

        return 'RAZNO';
    }

    /**
     * @param  list<array{id:int,name:string,aliases:list<string>}>  $catalog
     * @return array<string, mixed>
     */
    private function buildThemeMatrix(MeetingZapisnik $zapisnik, array $bag, array $catalog): array
    {
        if (! $zapisnik->isCoordinationMeeting()) {
            return $bag;
        }

        /** @var array<string, array<string, list<string>>> $matrix */
        $matrix = [];
        foreach (MeetingZapisnik::KOORDINACIONI_TEME as $tema) {
            $matrix[$tema] = [];
        }

        $add = function (string $tema, string $project, string $item) use (&$matrix): void {
            $tema = $this->normalizeKoordinacionaTema($tema) ?: $this->classifyItemTheme($item);
            if (! isset($matrix[$tema])) {
                $tema = 'RAZNO';
            }
            $project = $project !== '' ? $project : 'Nerazvrstano';
            $item = trim($item);
            if ($item === '') {
                return;
            }
            $matrix[$tema][$project] = $this->uniqueFuzzyStrings(array_merge($matrix[$tema][$project] ?? [], [$item]));
        };

        foreach ($bag['oblasti'] ?? [] as $oblast) {
            $tema = (string) ($oblast['tema'] ?? 'RAZNO');
            foreach ($oblast['projekti'] ?? [] as $proj) {
                $official = $this->matchOfficialProject($proj['naziv'] ?? '', $catalog) ?: trim((string) ($proj['naziv'] ?? 'Nerazvrstano'));
                foreach ($proj['stavke'] ?? [] as $stavka) {
                    $add($tema, $official, $stavka);
                }
            }
        }

        foreach ($bag['grupe'] ?? [] as $group) {
            $official = $this->matchOfficialProject($group['naziv'] ?? '', $catalog) ?: trim((string) ($group['naziv'] ?? 'Nerazvrstano'));
            foreach ($group['stavke'] ?? [] as $stavka) {
                $add($this->classifyItemTheme($stavka), $official, $stavka);
            }
        }

        foreach (['dogovori', 'problemi', 'otvoreno', 'nereseno'] as $key) {
            foreach ($bag[$key] ?? [] as $item) {
                $official = $this->matchOfficialProject($item, $catalog) ?: 'Nerazvrstano';
                $add($this->classifyItemTheme($item), $official, $item);
            }
        }

        $always = ['DINAMIKA IZVOĐENJA', 'KAŠNJENJE RADOVA'];
        $rows = [];
        foreach (MeetingZapisnik::KOORDINACIONI_TEME as $tema) {
            $projekti = [];
            foreach ($matrix[$tema] as $naziv => $stavke) {
                if ($stavke === []) {
                    continue;
                }
                $projekti[] = ['naziv' => $naziv, 'stavke' => $stavke];
            }
            if ($projekti === [] && ! in_array($tema, $always, true)) {
                continue;
            }
            $rows[] = ['tema' => $tema, 'projekti' => $projekti];
        }

        $bag['teme_matrix'] = $rows;

        return $bag;
    }

    /**
     * @param  list<array{tema:string,projekti:list<array{naziv:string,stavke:list<string>}>}>  $matrix
     */
    private function formatThemeMatrix(array $matrix, bool $keepEmptySpecial): string
    {
        $blocks = [];
        foreach ($matrix as $row) {
            $tema = $row['tema'];
            $projekti = $row['projekti'] ?? [];
            $lines = [$tema];
            if ($projekti === []) {
                if ($keepEmptySpecial && in_array($tema, ['DINAMIKA IZVOĐENJA', 'KAŠNJENJE RADOVA'], true)) {
                    $lines[] = '- Nije posebno konstatovano na ovom sastanku.';
                    $blocks[] = implode("\n", $lines);
                }
                continue;
            }
            foreach ($projekti as $proj) {
                $lines[] = ($proj['naziv'] ?? 'Nerazvrstano').':';
                foreach ($proj['stavke'] ?? [] as $s) {
                    $lines[] = (str_starts_with($s, '-') ? $s : '- '.$s);
                }
            }
            $blocks[] = implode("\n", $lines);
        }

        return implode("\n\n", $blocks);
    }

    private function lightCleanAsr(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;
        $text = preg_replace('/\b(uhm+|hm+|aa+|ee+)\b/iu', '', $text) ?? $text;
        // „da, da, da, da“ → „da“
        $text = preg_replace('/\b((?:da|dobro|ok|tako)[,.]?\s+){3,}/iu', '$1', $text) ?? $text;
        // Ista kratka fraza 3+ puta zaredom
        $text = preg_replace('/((?:[^.!?\n]{3,80}[.!?])\s*)\1{2,}/u', '$1', $text) ?? $text;
        // „Imaš i to. Imaš i to.“ tip petlje
        $text = preg_replace('/(\b[\p{L}][\p{L}\s,]{2,40}\.)(\s*\1){2,}/u', '$1', $text) ?? $text;
        $text = preg_replace('/\s{2,}/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }
}
