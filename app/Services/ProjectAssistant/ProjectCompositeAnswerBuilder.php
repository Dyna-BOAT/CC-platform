<?php

namespace App\Services\ProjectAssistant;

class ProjectCompositeAnswerBuilder
{
    public function build(string $question, array $searchResult): string
    {
        $lines = [];

        $din = $searchResult['dinamika'] ?? [];
        if ($din !== []) {
            $lines[] = '**Dinamika**';
            foreach (array_slice($din, 0, 8) as $r) {
                $lines[] = '- '.($r['opis'] ?? 'stavka').' — status: '.($r['status_aktivnosti'] ?? 'n/a')
                    .($r['izvodjac_kooperant'] ? ' — '.$r['izvodjac_kooperant'] : '');
            }
            $lines[] = '';
        } else {
            $lines[] = '**Dinamika:** nema pogodaka u evidenciji za ovo pitanje.';
            $lines[] = '';
        }

        $ug = $searchResult['ugovori'] ?? [];
        if ($ug !== []) {
            $lines[] = '**Ugovori / plan**';
            foreach (array_slice($ug, 0, 6) as $r) {
                $lines[] = '- '.($r['opis'] ?? '').' — '.($r['izvodjac_kooperant'] ?? 'bez kooperanta')
                    .' ('.($r['status_ugovaranja_efektivan'] ?? '').')';
            }
            $lines[] = '';
        } else {
            $lines[] = '**Ugovori:** nema pogodaka.';
            $lines[] = '';
        }

        $kom = $searchResult['komunikacija'] ?? [];
        if ($kom !== []) {
            $lines[] = '**Komunikacija**';
            foreach (array_slice($kom, 0, 6) as $r) {
                $line = '- ['.strtoupper($r['tip'] ?? '').'] '.($r['subject'] ?? '').' ('.($r['created_at'] ?? '').')';
                $prilozi = $r['prilozi'] ?? [];
                if (! empty($prilozi[0]['drive_url'])) {
                    $line .= ' — prilog: '.$prilozi[0]['name'];
                }
                $lines[] = $line;
            }
            $lines[] = '';
        } else {
            $lines[] = '**Komunikacija:** nema pogodaka.';
            $lines[] = '';
        }

        $izv = $searchResult['izvestaji'] ?? [];
        if ($izv !== []) {
            $lines[] = '**Izveštaji**';
            foreach (array_slice($izv, 0, 4) as $hit) {
                $pod = $hit['podatak'] ?? [];
                if (($hit['izvor'] ?? '') === 'drive') {
                    $lines[] = '- Drive: '.($pod['name'] ?? '').' — '.($pod['web_view_link'] ?? $pod['path'] ?? '');
                } elseif (($hit['izvor'] ?? '') === 'mesecno_pracenje') {
                    $lines[] = '- Mesečni pregled (koordinaciono telo) '.($pod['period'] ?? '').':';
                    if (! empty($pod['kasnjenje_dana'])) {
                        $lines[] = '  Kašnjenje: '.$pod['kasnjenje_dana'].' dana';
                    }
                    if (! empty($pod['kriticne_pozicije'])) {
                        $lines[] = '  Kritične pozicije: '.mb_substr(trim((string) $pod['kriticne_pozicije']), 0, 400);
                    }
                    if (! empty($pod['dinamika_status'])) {
                        $lines[] = '  Dinamika: '.mb_substr(trim((string) $pod['dinamika_status']), 0, 400);
                    }
                } elseif (($hit['izvor'] ?? '') === 'nedeljni_portal') {
                    $lines[] = '- Nedeljni izveštaj (portal): '.($pod['week_label'] ?? '');
                    $ag = $pod['sections']['ag_radovi'] ?? null;
                    if ($ag) {
                        $lines[] = '  AG radovi: '.mb_substr(strip_tags((string) $ag), 0, 300);
                    }
                } else {
                    $lines[] = '- Mesečno praćenje: '.($pod['period'] ?? '');
                }
            }
        } else {
            $lines[] = '**Izveštaji:** nema pogodaka u bazi ni na Drive-u.';
        }

        return trim(implode("\n", $lines));
    }
}
