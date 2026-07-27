<?php

namespace App\Services\Predmer;

use App\Support\PredmerSifra;

class PredmerRowSorter
{
    public function sort(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $i => $row) {
            $indexed[] = ['i' => $i, 'row' => $row];
        }
        usort($indexed, function ($a, $b) {
            $f = strcmp((string) ($a['row']['source_file'] ?? ''), (string) ($b['row']['source_file'] ?? ''));
            if ($f !== 0) {
                return $f;
            }
            $s = strcmp((string) ($a['row']['source_sheet'] ?? ''), (string) ($b['row']['source_sheet'] ?? ''));
            if ($s !== 0) {
                return $s;
            }
            $sA = $a['row']['sifra'] ?? $a['row']['sifra_ugovaranja'] ?? null;
            $sB = $b['row']['sifra'] ?? $b['row']['sifra_ugovaranja'] ?? null;
            $cmp = PredmerSifra::compare(
                $sA !== null && $sA !== '' ? (string) $sA : (string) ($a['row']['redni_broj_pozicije'] ?? ''),
                $sB !== null && $sB !== '' ? (string) $sB : (string) ($b['row']['redni_broj_pozicije'] ?? '')
            );
            if ($cmp !== 0) {
                return $cmp;
            }
            $rbCmp = strnatcmp(
                (string) ($a['row']['redni_broj_pozicije'] ?? ''),
                (string) ($b['row']['redni_broj_pozicije'] ?? '')
            );
            if ($rbCmp !== 0) {
                return $rbCmp;
            }

            return ((int) ($a['row']['source_row'] ?? 0) <=> (int) ($b['row']['source_row'] ?? 0));
        });
        $out = [];
        $n = 1;
        foreach ($indexed as $item) {
            $row = $item['row'];
            $sifra = PredmerSifra::normalize($row['sifra'] ?? $row['sifra_ugovaranja'] ?? null);
            $row['sort_index'] = $n++;
            $row['sifra'] = $sifra;
            $row['sifra_parts'] = PredmerSifra::parts($sifra);
            $out[] = $row;
        }
        return $out;
    }
}
