<?php

namespace App\Services\Meeting;

use App\Models\MeetingZapisnik;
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
        $bag = $this->emptyBag();
        $ollamaErrors = [];
        $usedSentenceFallback = false;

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

        $chunks = $this->selectChunksForExtract($this->chunkTranscript($readable, 9000, 700));

        foreach ($models as $model) {
            // qwen 14B na CPU često 10–60+ min — preskoči dok god postoji brži kandidat
            if (str_contains(mb_strtolower($model), 'qwen') && str_contains($model, '14') && count($models) > 1) {
                $ollamaErrors[] = $model.': skipped (prespor na CPU; koristi llama/heuristiku)';
                continue;
            }

            $modelBag = $this->emptyBag();
            $anyOk = false;
            foreach ($chunks as $chunk) {
                [$part, $err] = $this->extractFactsOnce($zapisnik, $chunk, $model);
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

        if ($this->bagIsTooThin($bag)) {
            $bag = $this->dedupeBag($this->mergeBags($bag, $this->heuristicExtract($readable)));
        }
        if ($this->bagIsTooThin($bag)) {
            $bag = $this->dedupeBag($this->mergeBags($bag, $this->sentenceFallback($readable)));
            $usedSentenceFallback = ! $this->bagIsTooThin($bag);
        }

        // Drugi prolaz: pooštri bitno vs upadica (samo ako ima šta da filtrira)
        if (! $this->bagIsTooThin($bag) && ! $usedSentenceFallback) {
            $bag = $this->refineImportancePass($zapisnik, $bag, $models[0] ?? 'llama3.1:8b');
        }

        if ($this->bagIsTooThin($bag)) {
            throw new RuntimeException(
                'Transkript je suviše kratak/nečitljiv za zapisnik.'
                .($ollamaErrors !== [] ? ' Ollama: '.mb_substr(implode(' | ', $ollamaErrors), 0, 400) : '')
            );
        }

        $note = $usedSentenceFallback
            ? "\n\n[Napomena: AI ekstrakcija nije uspela u roku; ovo je automatski nacrt iz Whisper teksta — doradi ručno.]"
            : '';

        $conclusions = $this->composeConclusions($bag);
        $actions = $this->composeActions($bag);

        // Tok = kratak pregled + gramatički uređen Whisper (ne sirovi ASR dump)
        $transcriptClean = trim(
            $this->composeDiscussion($zapisnik, $bag)
            ."\n\n--- Detaljan tok (uređen transkript) ---\n\n"
            .$this->composeDetailedTranscript($readable)
        ).$note;

        return [
            'transcript_clean' => $transcriptClean,
            'participants' => $this->composeParticipants($zapisnik, $bag),
            'agenda' => $this->composeAgenda($bag),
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
        if ($n <= 3) {
            return $chunks;
        }
        $mid = (int) floor(($n - 1) / 2);

        return [$chunks[0], $chunks[$mid], $chunks[$n - 1]];
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, nereseno: list<string>, grupe: list<array{naziv: string, stavke: list<string>}>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>, upadice: list<string>}  $bag
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, nereseno: list<string>, grupe: list<array{naziv: string, stavke: list<string>}>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>, upadice: list<string>}
     */
    private function refineImportancePass(MeetingZapisnik $zapisnik, array $bag, string $model): array
    {
        $payload = [
            'teme' => array_slice($bag['teme'], 0, 16),
            'dogovori' => array_slice($bag['dogovori'], 0, 16),
            'problemi' => array_slice($bag['problemi'], 0, 12),
            'otvoreno' => array_slice($bag['otvoreno'], 0, 12),
            'zadaci' => array_slice($bag['zadaci'], 0, 12),
            'upadice' => array_slice($bag['upadice'] ?? [], 0, 12),
        ];

        $system = <<<'SYS'
Filtriraj nacrt zapisnika građevinskog sastanka.
Vrati SAMO JSON:
{"teme":["..."],"dogovori":["..."],"problemi":["..."],"otvoreno":["..."],"zadaci":[{"ko":"...","sta":"...","rok":"..."}],"upadice":["..."]}
PRAVILA:
- Ostavi u teme/dogovori/problemi/otvoreno/zadaci samo poslovno bitno (projekat, ugovor, rok, nabavka, odgovornost, rizik, cena, kvalitet, kooperant, investitor).
- Teme NE smeju biti šture: zadrži ili dopuni format „Naslov — na šta se odnosi (projekat/firma/država/materijal)“. Ne skraćuj temu na 1–2 reči.
- Premesti u upadice: šalu, privatni razgovor, parking/vreme/kafu, ASR šum, ponavljanje bez odluke, nebitan ćaskanje.
- Ne izmišljaj nove stavke. Možeš malo preformulisti temu da bude jasnija, bez novih činjenica.
- Bolje kraća tačna lista nego puna lista šuma.
SYS;

        $user = 'Tip: '.$zapisnik->meetingTypeLabel()
            ."\nProjekat: ".($zapisnik->project?->name ?: '—')
            ."\nNACRT JSON:\n".json_encode($payload, JSON_UNESCAPED_UNICODE);

        $timeout = min(90, (int) config('ai.ollama.zapisnik_timeout', 120));

        try {
            $raw = $this->ollama->chat([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ], $model, $timeout, [
                'format' => 'json',
                'temperature' => 0.1,
                'num_predict' => 900,
                'max_context_chars' => 8000,
            ]);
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
     * @return array{0: array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>, upadice: list<string>}, 1: ?string}
     */
    private function extractFactsOnce(MeetingZapisnik $zapisnik, string $chunk, string $model): array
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
            ."\n\n=== UPUTSTVO / PROMPT (kao u ChatGPT) ===\n"
            .$uputstvoPrompt;
        if ($type === 'koordinacioni' && $grupaLabel !== '—') {
            $meta .= "\n\nFOKUS: Ovaj koordinacioni sastanak odnosi se na grupu radova „{$grupaLabel}“. "
                .'U temama, zaključcima i zadacima ističi šta je vezano za tu grupu radova (uz projekte).';
        }

        $system = <<<'SYS'
Ti si AI zapisničar građevinskih sastanaka. Ulaz = Whisper ASR (sirovi transkript).
Prati TAČNO uputstvo/prompt za tip sastanka koje je u user poruci.
Ne izmišljaj. Odgovori SAMO JSON-om:
{"imena":["Ime"],"teme":[{"naslov":"tema","kontekst":"na šta se odnosi (projekat/firma/država/materijal/usluga)","prioritet":"visok|srednji|nizak"}],"dogovori":["zaključak"],"problemi":["problem"],"otvoreno":["pitanje"],"nerešeno_prošlo":["..."],"grupe":[{"naziv":"projekat/kooperant","stavke":["tačka"]}],"zadaci":[{"ko":"...","sta":"...","rok":"..."}],"upadice":["sporedna digresija"]}
TEME (agenda) — NE smeju biti šture:
- "naslov" = šta se razmatra (npr. Nabavka panela, Angažovanje poljskih firmi, Kadrovska potraga HR).
- "kontekst" OBAVEZNO: na šta se odnosi — projekat, država/tržište, firma, materijal/usluga, investitor (1–2 kratke rečenice ili fraza).
- Primer DOBRO: naslov "Fokus na usluge umesto materijala", kontekst "Poljski/rumunski izvođači za čeličarske i MEP radove; veća ušteda nego na panelima iz Turske".
- Primer LOŠE: samo "Nabavka" ili "Paneli" bez konteksta.
KLJUČNO — razlikuj nivoe:
- prioritet "visok": odluka, dogovor, rok, odgovornost, rizik, cena, ugovor, nabavka, zahtev investitora/kooperanta.
- prioritet "srednji": korisna poslovna informacija bez jasne odluke.
- prioritet "nizak" ili polje upadice: šala, privatno, parking/vreme/kafa, ASR šum, ćaskanje, ponavljanje bez nove informacije.
U agendu/zaključke ulaze samo visok i srednji. Ne forsiraj broj stavki — bolje 2 tačne nego 8 šumnih.
Ako uputstvo kaže „Grupiši po projektima“ → popuni grupe po projektima.
Ako kaže „Grupiši po kooperantima“ → popuni grupe po kooperantima.
Inače grupe može biti [].
SYS;

        $user = $meta."\n\n=== TRANSKRIPT ===\n".$chunk."\n\n=== JSON ===";

        try {
            $raw = $this->ollama->chat([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ], $model, $timeout, [
                'format' => 'json',
                'temperature' => 0.12,
                'num_predict' => 1400,
                'max_context_chars' => 12000,
            ]);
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
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}
     */
    private function heuristicExtract(string $text): array
    {
        $bag = $this->emptyBag();
        $parts = preg_split('/(?<=[.!?])\s+|\n+/u', $text) ?: [];
        $signals = '/\b(dogovor|dogovoreno|treba|mora|kontakt|zadatak|rok|ponuda|ugovor|nabavka|gradilišt|hrvatsk|mađarsk|poljsk|kadar|arhitekt|trošak|cena|panel|MEP|proizvod|projekat|saradnja|firma)\b/iu';

        foreach ($parts as $p) {
            $p = trim($p);
            if (mb_strlen($p) < 20 || mb_strlen($p) > 320) {
                continue;
            }
            if (! preg_match($signals, $p)) {
                continue;
            }
            if (preg_match('/\b(znaš|mislim|ajde|ovaj)\b/iu', $p) && mb_strlen($p) < 50) {
                continue;
            }
            if (count($bag['dogovori']) < 14) {
                $bag['dogovori'][] = $p;
            }
            if (count($bag['teme']) < 10) {
                $bag['teme'][] = mb_substr($p, 0, 160).(mb_strlen($p) > 160 ? '…' : '');
            }
        }

        if (preg_match_all('/\b([A-ZŠĐČĆŽ][\p{Ll}šđčćž]{2,}(?:\s+[A-ZŠĐČĆŽ][\p{Ll}šđčćž]{2,})?)\b/u', $text, $m)) {
            foreach (array_unique($m[1]) as $name) {
                if (count($bag['imena']) >= 15) {
                    break;
                }
                if (preg_match('/^(The|And|For|With|This|That|Kada|Kako|Znači|Mislim)$/u', $name)) {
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
                    $zadaci[] = ['ko' => 'TBD', 'sta' => trim($t), 'rok' => 'TBD'];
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

        return [
            'imena' => $strings($parsed['imena'] ?? $parsed['participants'] ?? []),
            'teme' => $teme,
            'dogovori' => $strings($parsed['dogovori'] ?? $parsed['decisions'] ?? $parsed['conclusions'] ?? []),
            'problemi' => $strings($parsed['problemi'] ?? $parsed['problems'] ?? []),
            'otvoreno' => $strings($parsed['otvoreno'] ?? $parsed['open_questions'] ?? []),
            'nereseno' => $strings($parsed['nerešeno_prošlo'] ?? $parsed['nereseno'] ?? $parsed['unresolved'] ?? []),
            'grupe' => $grupe,
            'zadaci' => $zadaci,
            'upadice' => $upadice,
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
            'imena' => [],
            'zadaci' => [],
            'upadice' => [],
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
            'imena' => array_merge($a['imena'], $b['imena']),
            'zadaci' => array_merge($a['zadaci'], $b['zadaci']),
            'upadice' => array_merge($a['upadice'] ?? [], $b['upadice'] ?? []),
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
        $bag['upadice'] = $bag['upadice'] ?? [];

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
        $lines[] = 'Kratak pregled (detaljan tok je ispod):';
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
        if ($bag['teme'] !== []) {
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
                ], $model, $timeout, [
                    'temperature' => 0.15,
                    'num_predict' => min(2800, max(400, (int) (mb_strlen($chunk) * 1.35))),
                    'max_context_chars' => 6000,
                ]);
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
                if (mb_strlen($n) < 3 || mb_strlen($n) > 60) {
                    return false;
                }
                if (preg_match('/\d{3,}/', $n)) {
                    return false;
                }

                return (bool) preg_match('/\p{L}/u', $n);
            }
        ));

        return implode('; ', array_slice($names, 0, 20));
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $bag
     */
    private function composeAgenda(array $bag): string
    {
        $lines = [];
        foreach (array_slice($bag['teme'], 0, 12) as $i => $t) {
            $t = trim($t);
            // Ako je tema i dalje štura (1–3 reči), ostavi kako jeste — refine/heuristika sledeći put
            $lines[] = ($i + 1).'. '.$t;
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $bag
     */
    private function composeConclusions(array $bag): string
    {
        $items = array_merge($bag['dogovori'], $bag['problemi']);
        if ($items === [] && $bag['otvoreno'] !== []) {
            $items = array_map(fn ($o) => 'Otvoreno: '.$o, $bag['otvoreno']);
        }
        $lines = [];
        foreach (array_slice($items, 0, 20) as $item) {
            $lines[] = str_starts_with($item, '-') ? $item : '- '.$item;
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $bag
     */
    private function composeActions(array $bag): string
    {
        $lines = [];
        foreach (array_slice($bag['zadaci'], 0, 30) as $t) {
            $lines[] = '- '.$t['ko'].' — '.$t['sta'].' — '.$t['rok'];
        }

        return implode("\n", $lines);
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
