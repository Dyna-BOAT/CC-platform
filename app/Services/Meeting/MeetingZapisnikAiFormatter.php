<?php

namespace App\Services\Meeting;

use App\Models\MeetingZapisnik;
use App\Services\AI\Chat\OllamaChatService;
use RuntimeException;

/**
 * ASR → zapisnik: mali lokalni modeli (npr. llama3.1:8b) bolje rade
 * ekstrakciju činjenica nego slobodno „prepisivanje“ proze.
 *
 * Pipeline: chunk extract (JSON) → PHP merge/dedupe → compose polja.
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
        // Veći chunkovi = manje Ollama poziva (bitno za qwen 14B + HTTP timeout).
        $chunks = $this->splitChunks($cleaned, 8000);
        if (count($chunks) > 4) {
            $chunks = $this->splitChunks($cleaned, (int) ceil(mb_strlen($cleaned) / 4) + 200);
            $chunks = array_slice($chunks, 0, 4);
        }

        $bag = [
            'teme' => [],
            'dogovori' => [],
            'problemi' => [],
            'otvoreno' => [],
            'imena' => [],
            'zadaci' => [],
        ];

        foreach ($chunks as $i => $chunk) {
            $part = $this->extractFactsFromChunk(
                $zapisnik,
                $chunk,
                $i + 1,
                count($chunks)
            );
            $bag = $this->mergeBags($bag, $part);
        }

        $bag = $this->dedupeBag($bag);

        // Samo jedan kratak retry (max 2 chunka) ako skoro ništa nije izvučeno.
        if ($this->bagIsTooThin($bag)) {
            $retryChunks = array_slice($this->splitChunks($cleaned, 5000), 0, 2);
            $bag2 = $this->emptyBag();
            foreach ($retryChunks as $i => $chunk) {
                $part = $this->extractFactsFromChunk($zapisnik, $chunk, $i + 1, count($retryChunks), true);
                $bag2 = $this->mergeBags($bag2, $part);
            }
            $bag2 = $this->dedupeBag($bag2);
            if (! $this->bagIsTooThin($bag2)) {
                $bag = $bag2;
            }
        }

        if ($this->bagIsTooThin($bag)) {
            throw new RuntimeException(
                'AI nije izdvojio dovoljno konkretnih tačaka iz transkripta. '
                .'Proveri kvalitet Whisper teksta / OLLAMA_MODEL (preporuka: jači model npr. qwen2.5:14b).'
            );
        }

        $discussion = $this->composeDiscussion($zapisnik, $bag);
        $participants = $this->composeParticipants($zapisnik, $bag);
        $agenda = $this->composeAgenda($bag);
        $conclusions = $this->composeConclusions($bag);
        $actions = $this->composeActions($bag);

        if ($this->looksLikeGenericSpam($discussion)) {
            throw new RuntimeException(
                'Generisan tok sastanka je previše generičan. Pokušaj ponovo ili koristi jači Ollama model.'
            );
        }

        return [
            'transcript_clean' => $discussion,
            'participants' => $participants,
            'agenda' => $agenda,
            'conclusions' => $conclusions !== ''
                ? $conclusions
                : '- Nema jasno formulisanih zaključaka u transkriptu (proveri ručno).',
            'action_items' => $actions !== ''
                ? $actions
                : '- TBD — Nema eksplicitno dodeljenih zadataka u transkriptu — rok TBD',
        ];
    }

    /**
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}
     */
    private function extractFactsFromChunk(
        MeetingZapisnik $zapisnik,
        string $chunk,
        int $n,
        int $total,
        bool $aggressive = false
    ): array {
        $model = (string) config('ai.ollama.zapisnik_model', config('ai.ollama.chat_model'));
        $meta = 'Projekat: '.($zapisnik->project?->name ?: '—')
            ."\nDatum: ".($zapisnik->meeting_date?->format('d.m.Y') ?: '—')
            ."\nNaslov: ".($zapisnik->title ?: '—')
            ."\nUčesnici (forma): ".($zapisnik->participants ?: '—');

        $extra = $aggressive
            ? "\nIzvuci SVE što možeš, čak i delimično jasne dogovore. Bolje kraća konkretna stavka nego prazno."
            : '';

        $system = <<<SYS
Ti si AI zapisničar građevinskih sastanaka (Structura Concept).
Ulaz je SIROVI Whisper ASR (greške, žargon, fileri).

Zadatak: IZVUCI činjenice iz OVOG dela. Ne piši esej. Ne izmišljaj.

Odgovori ISKLJUČIVO JSON:
{
  "imena": ["Ime Prezime"],
  "teme": ["kratka tema 1", "tema 2"],
  "dogovori": ["konkretan dogovor / odluka"],
  "problemi": ["problem ili rizik"],
  "otvoreno": ["otvoreno pitanje"],
  "zadaci": [{"ko": "Ime ili TBD", "sta": "šta uraditi", "rok": "rok ili TBD"}]
}

PRAVILA:
- Samo ono što se JASNO vidi u tekstu.
- ZABRANJENO: EU, eurozona, revolving krediti, banke, „preduzetništvo“, konzalting — osim ako su eksplicitno izgovoreni.
- Ispravi očigledne ASR greške samo kad je sigurno (npr. project management, imena).
- Stavke budu konkretne (ko/šta/gde), ne „potrebna je bolja koordinacija“.
- Prazne liste = [] ako nema podataka.
- Jezik: srpski latinica.{$extra}
SYS;

        $label = $total > 0 ? "DEO {$n}/{$total}" : "DEO {$n}";
        $user = $meta
            ."\n\n=== {$label} SIROVOG TRANSKRIPTA ===\n"
            .$chunk
            ."\n\n=== JSON ČINJENICE ===";

        try {
            $raw = $this->ollama->chat([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ], $model, null, [
                'format' => 'json',
                'temperature' => 0.1,
                'num_predict' => 1400,
                'max_context_chars' => 10000,
            ]);
        } catch (\Throwable) {
            return $this->emptyBag();
        }

        $parsed = json_decode($raw, true);
        if (! is_array($parsed) && preg_match('/\{.*\}/s', $raw, $m)) {
            $parsed = json_decode($m[0], true);
        }
        if (! is_array($parsed)) {
            return $this->emptyBag();
        }

        return $this->normalizeExtract($parsed);
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}
     */
    private function normalizeExtract(array $parsed): array
    {
        $strings = function (mixed $v): array {
            if (! is_array($v)) {
                if (is_string($v) && trim($v) !== '') {
                    return [trim($v)];
                }

                return [];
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

        return [
            'imena' => $strings($parsed['imena'] ?? $parsed['participants'] ?? []),
            'teme' => $strings($parsed['teme'] ?? $parsed['topics'] ?? $parsed['agenda'] ?? []),
            'dogovori' => $strings($parsed['dogovori'] ?? $parsed['decisions'] ?? $parsed['conclusions'] ?? []),
            'problemi' => $strings($parsed['problemi'] ?? $parsed['problems'] ?? []),
            'otvoreno' => $strings($parsed['otvoreno'] ?? $parsed['open_questions'] ?? []),
            'zadaci' => $zadaci,
        ];
    }

    /**
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}
     */
    private function emptyBag(): array
    {
        return [
            'teme' => [],
            'dogovori' => [],
            'problemi' => [],
            'otvoreno' => [],
            'imena' => [],
            'zadaci' => [],
        ];
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $a
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $b
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}
     */
    private function mergeBags(array $a, array $b): array
    {
        return [
            'teme' => array_merge($a['teme'], $b['teme']),
            'dogovori' => array_merge($a['dogovori'], $b['dogovori']),
            'problemi' => array_merge($a['problemi'], $b['problemi']),
            'otvoreno' => array_merge($a['otvoreno'], $b['otvoreno']),
            'imena' => array_merge($a['imena'], $b['imena']),
            'zadaci' => array_merge($a['zadaci'], $b['zadaci']),
        ];
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $bag
     * @return array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}
     */
    private function dedupeBag(array $bag): array
    {
        foreach (['teme', 'dogovori', 'problemi', 'otvoreno', 'imena'] as $key) {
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

        // Izbaci očigledne hallucinated teme
        $ban = '/revolving|eurozon|evrozon|preduzetništv|konzalting agenc/iu';
        foreach (['teme', 'dogovori', 'problemi', 'otvoreno'] as $key) {
            $bag[$key] = array_values(array_filter(
                $bag[$key],
                fn (string $s) => ! preg_match($ban, $s)
            ));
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
            // Odseci generičke prazne fraze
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
        $score = count($bag['teme'])
            + count($bag['dogovori']) * 2
            + count($bag['zadaci']) * 2
            + count($bag['problemi'])
            + count($bag['otvoreno']);

        return $score < 3;
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $bag
     */
    private function composeDiscussion(MeetingZapisnik $zapisnik, array $bag): string
    {
        $lines = [];
        $proj = $zapisnik->project?->name;
        $head = 'Tok sastanka';
        if ($proj) {
            $head .= ' — '.$proj;
        }
        if ($zapisnik->meeting_date) {
            $head .= ' ('.$zapisnik->meeting_date->format('d.m.Y').')';
        }
        $lines[] = $head.'.';
        $lines[] = '';

        $n = 1;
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

        if ($bag['zadaci'] !== []) {
            $lines[] = $n.') Dogovorene aktivnosti (pregled):';
            foreach ($bag['zadaci'] as $t) {
                $lines[] = '   - '.$t['ko'].' — '.$t['sta'].' — rok: '.$t['rok'];
            }
        }

        return trim(implode("\n", $lines));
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
        $names = $this->uniqueFuzzyStrings($bag['imena']);
        // Izbaci očigledno pogrešna „imena“
        $names = array_values(array_filter($names, function (string $n) {
            if (mb_strlen($n) < 3 || mb_strlen($n) > 60) {
                return false;
            }
            if (preg_match('/\d{3,}/', $n)) {
                return false;
            }

            return (bool) preg_match('/\p{L}/u', $n);
        }));

        return implode('; ', array_slice($names, 0, 20));
    }

    /**
     * @param  array{teme: list<string>, dogovori: list<string>, problemi: list<string>, otvoreno: list<string>, imena: list<string>, zadaci: list<array{ko: string, sta: string, rok: string}>}  $bag
     */
    private function composeAgenda(array $bag): string
    {
        $lines = [];
        foreach (array_slice($bag['teme'], 0, 12) as $i => $t) {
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
            $lines[] = (str_starts_with($item, '-') ? $item : '- '.$item);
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
        // Ukloni česte filere (ne diraj sadržaj)
        $text = preg_replace('/\b(uhm+|hm+|aa+|ee+)\b/iu', '', $text) ?? $text;
        $text = preg_replace('/\s{2,}/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * @return list<string>
     */
    private function splitChunks(string $transcript, int $maxChars): array
    {
        $transcript = trim($transcript);
        if (mb_strlen($transcript) <= $maxChars) {
            return [$transcript];
        }
        $parts = preg_split('/(?<=[.!?])\s+/u', $transcript) ?: [$transcript];
        $chunks = [];
        $buf = '';
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p === '') {
                continue;
            }
            $candidate = $buf === '' ? $p : ($buf.' '.$p);
            if (mb_strlen($candidate) > $maxChars && $buf !== '') {
                $chunks[] = $buf;
                $buf = $p;
            } else {
                $buf = $candidate;
            }
        }
        if ($buf !== '') {
            $chunks[] = $buf;
        }

        return $chunks !== [] ? $chunks : [$transcript];
    }

    private function looksLikeGenericSpam(string $text): bool
    {
        $t = mb_strtolower(trim($text));
        if ($t === '') {
            return true;
        }
        $templateHits = preg_match_all('/\b(razmatrano je|dogovoreno je|istaknuto je)\b/u', $t) ?: 0;
        if ($templateHits >= 8) {
            return true;
        }
        $costLoop = preg_match_all('/minimaln\w*\s+trošk|ispuniti potrebe projekta/u', $t) ?: 0;

        return $costLoop >= 3;
    }
}
