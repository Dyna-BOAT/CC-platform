<?php

namespace App\Services\ProjectAssistant;

use Carbon\Carbon;

class ProjectAssistantCompositeSearch
{
    /**
     * @return array<string, mixed>
     */
    public function search(string $question, array $context): array
    {
        $keywords = $this->extractKeywords($question);
        $from = $this->extractDateFrom($question);
        $dinamikaMeta = $this->isDinamikaMetaQuestion($question, $keywords);

        return [
            'dinamika' => $this->searchDinamika($context, $keywords, $dinamikaMeta),
            'ugovori' => $this->searchUgovori($context, $keywords),
            'komunikacija' => $this->searchKomunikacija($context, $keywords, $from),
            'izvestaji' => $this->searchIzvestaji($context, $keywords),
            'ukupno_pogodaka' => 0,
        ];
    }

    /**
     * @return list<string>
     */
    private function extractKeywords(string $question): array
    {
        $q = mb_strtolower($question);
        $stop = ['kako', 'idu', 'imamo', 'li', 'da', 'je', 'na', 'projektu', 'šta', 'sta', 'koji', 'koja'];
        $words = preg_split('/\s+/u', preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $q) ?? '') ?: [];
        $words = array_values(array_filter($words, fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, $stop, true)));

        return array_slice(array_unique($words), 0, 8);
    }

    private function extractDateFrom(string $question): ?Carbon
    {
        $q = mb_strtolower($question);
        if (str_contains($q, 'prošle nedelje') || str_contains($q, 'prosle nedelje') || str_contains($q, 'poslednjih 7')) {
            return Carbon::today()->subDays(7);
        }
        if (str_contains($q, 'ovog meseca')) {
            return Carbon::today()->startOfMonth();
        }

        return null;
    }

    /**
     * @param  list<string>  $keywords
     * @return list<array<string, mixed>>
     */
    private function searchDinamika(array $context, array $keywords, bool $metaQuestion = false): array
    {
        $rows = $context['radovi_i_izvrsioci'] ?? [];
        if ($rows === []) {
            return [];
        }

        if ($metaQuestion || $keywords === []) {
            return array_slice($rows, 0, 15);
        }

        return array_values(array_filter($rows, function ($r) use ($keywords) {
            $hay = mb_strtolower(implode(' ', array_filter([
                $r['opis'] ?? '', $r['grupa'] ?? '', $r['vrsta'] ?? '', $r['pozicija'] ?? '',
                $r['izvodjac_kooperant'] ?? '', $r['status_aktivnosti'] ?? '',
            ])));

            foreach ($keywords as $kw) {
                if (str_contains($hay, $kw)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * @param  list<string>  $keywords
     * @return list<array<string, mixed>>
     */
    private function searchUgovori(array $context, array $keywords): array
    {
        $rows = $context['plan_podugovaranja'] ?? [];
        if ($keywords === []) {
            return array_slice($rows, 0, 10);
        }

        return array_values(array_filter($rows, function ($r) use ($keywords) {
            $hay = mb_strtolower(implode(' ', array_filter([
                $r['opis'] ?? '', $r['grupa'] ?? '', $r['vrsta'] ?? '', $r['izvodjac_kooperant'] ?? '',
            ])));
            foreach ($keywords as $kw) {
                if (str_contains($hay, $kw)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * @param  list<string>  $keywords
     * @return list<array<string, mixed>>
     */
    private function searchKomunikacija(array $context, array $keywords, ?Carbon $from): array
    {
        $rows = $context['komunikacija']['poslednje'] ?? [];

        return array_values(array_filter($rows, function ($r) use ($keywords, $from) {
            if ($from && ! empty($r['created_at'])) {
                try {
                    if (Carbon::parse($r['created_at'])->lt($from)) {
                        return false;
                    }
                } catch (\Throwable) {
                }
            }

            if ($keywords === []) {
                return true;
            }

            $hay = mb_strtolower(implode(' ', [
                $r['subject'] ?? '', $r['body'] ?? '', $r['to_name'] ?? '',
                json_encode($r['prilozi'] ?? [], JSON_UNESCAPED_UNICODE),
            ]));
            foreach ($keywords as $kw) {
                if (str_contains($hay, $kw)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * @param  list<string>  $keywords
     * @return array<string, mixed>
     */
    private function searchIzvestaji(array $context, array $keywords): array
    {
        $iz = $context['izvestaji']['iz_baze'] ?? [];
        $hits = [];

        $nedeljni = $iz['nedeljni_poslednji'] ?? null;
        if (is_array($nedeljni)) {
            $text = mb_strtolower(json_encode($nedeljni, JSON_UNESCAPED_UNICODE));
            if ($keywords === [] || $this->textMatches($text, $keywords)) {
                $hits[] = ['izvor' => 'nedeljni_portal', 'podatak' => $nedeljni];
            }
        }

        $mesecno = $context['mesecno_pracenje'] ?? $iz['mesecno_poslednje'] ?? null;
        if (is_array($mesecno)) {
            $text = mb_strtolower(json_encode($mesecno, JSON_UNESCAPED_UNICODE));
            if ($keywords === [] || $this->textMatches($text, $keywords) || $this->isProblemQuestion($keywords)) {
                $hits[] = ['izvor' => 'mesecno_pracenje', 'podatak' => $mesecno];
            }
        }

        $drive = $context['izvestaji']['sa_drivea'] ?? [];
        foreach ($drive as $file) {
            $text = mb_strtolower(($file['name'] ?? '').' '.($file['path'] ?? ''));
            if ($keywords === [] || $this->textMatches($text, $keywords)) {
                $hits[] = ['izvor' => 'drive', 'podatak' => $file];
            }
        }

        return $hits;
    }

    /**
     * @param  list<string>  $keywords
     */
    private function isDinamikaMetaQuestion(string $question, array $keywords): bool
    {
        $q = mb_strtolower($question);
        if (preg_match('/\b(dinamik\w*|dinimik\w*|verzij\w*|promen\w*|izmen\w*)\b/u', $q)) {
            return true;
        }

        foreach ($keywords as $kw) {
            if (preg_match('/^(dinamik|dinimik|verzij|promen|izmen|baze)/u', $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $keywords
     */
    private function isProblemQuestion(array $keywords): bool
    {
        foreach ($keywords as $kw) {
            if (preg_match('/^(problem|problemi|rizik|kasnj|kasnjen|kriticn|zastoj)/u', $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $keywords
     */
    private function textMatches(string $hay, array $keywords): bool
    {
        foreach ($keywords as $kw) {
            if (str_contains($hay, $kw)) {
                return true;
            }
        }

        return false;
    }
}
