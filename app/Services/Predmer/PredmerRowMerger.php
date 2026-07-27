<?php

namespace App\Services\Predmer;

use App\Support\PredmerSifra;

/**
 * Spaja višeredne opise u Excel predmeru (nastavci bez pozicije, 7.1 + dim 60x60, podnaslovi 7:).
 */
class PredmerRowMerger
{
    /** @var list<string> */
    private const JM_PRIORITY = [
        'kom', 'm2', 'm²', 'm3', 'm³', "m'", 'm´', 'kg', 't', 'paušalno', 'pausalno', 'komplet', 'kpl', 'kutija',
    ];

    /**
     * @param  list<array<string, mixed>>  $rows  redom kako su učitani (source_row)
     * @return list<array<string, mixed>>
     */
    public function merge(array $rows): array
    {
        $groups = [];
        foreach ($rows as $i => $row) {
            $key = ($row['source_file'] ?? '')."\0".($row['source_sheet'] ?? '');
            $groups[$key][] = ['i' => $i, 'row' => $row];
        }

        $out = [];
        foreach ($groups as $items) {
            usort($items, fn ($a, $b) => ((int) ($a['row']['source_row'] ?? 0)) <=> ((int) ($b['row']['source_row'] ?? 0)));
            $out = array_merge($out, $this->mergeSheetSequence($items));
        }

        usort($out, fn ($a, $b) => ((int) ($a['_merge_order'] ?? 0)) <=> ((int) ($b['_merge_order'] ?? 0)));

        foreach ($out as &$row) {
            unset($row['_merge_order']);
        }
        unset($row);

        return $out;
    }

    /**
     * @param  list<array{i:int, row:array<string, mixed>}>  $items
     * @return list<array<string, mixed>>
     */
    private function mergeSheetSequence(array $items): array
    {
        $merged = [];
        $buffer = null;

        foreach ($items as $item) {
            $row = $item['row'];
            $order = $item['i'];

            if ($this->isSubHeader($row)) {
                if ($buffer !== null) {
                    $merged[] = $buffer;
                    $buffer = null;
                }
                $row['row_type'] = 'grupa';
                $row['_merge_order'] = $order;
                $merged[] = $row;
                continue;
            }

            if ($buffer !== null && $this->shouldMergeInto($row, $buffer)) {
                $buffer = $this->combine($buffer, $row);
                continue;
            }

            if ($buffer !== null) {
                $merged[] = $buffer;
            }

            if ($this->isOrphanContinuation($row)) {
                $buffer = null;
                continue;
            }

            $buffer = $row;
            $buffer['_merge_order'] = $order;
        }

        if ($buffer !== null) {
            $merged[] = $buffer;
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function isSubHeader(array $row): bool
    {
        if (($row['row_type'] ?? '') === 'grupa') {
            return true;
        }

        $sifra = PredmerSifra::normalize($row['sifra'] ?? $row['redni_broj_pozicije'] ?? null);
        if ($sifra === null || str_contains($sifra, '.')) {
            return false;
        }

        $opis = trim((string) ($row['opis_aktivnosti'] ?? ''));
        if ($opis === '' || ! str_ends_with($opis, ':')) {
            return false;
        }

        $kol = $this->floatVal($row['kolicina'] ?? $row['kolicina_predmer'] ?? null);

        return $kol === null || abs($kol) < 1e-9;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function isOrphanContinuation(array $row): bool
    {
        if ($this->hasPositionLabel($row)) {
            return false;
        }

        $opis = trim((string) ($row['opis_aktivnosti'] ?? ''));

        return $opis === '' || $this->isSpecContinuationLine($opis);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $buffer
     */
    private function shouldMergeInto(array $row, array $buffer): bool
    {
        if (($buffer['source_sheet'] ?? '') !== ($row['source_sheet'] ?? '')) {
            return false;
        }

        $bufRow = (int) ($buffer['source_row'] ?? 0);
        $curRow = (int) ($row['source_row'] ?? 0);
        if ($bufRow > 0 && $curRow > 0 && $curRow - $bufRow > 3) {
            return false;
        }

        $bufSifra = PredmerSifra::normalize($buffer['sifra'] ?? $buffer['redni_broj_pozicije'] ?? null);
        $curSifra = PredmerSifra::normalize($row['sifra'] ?? $row['redni_broj_pozicije'] ?? null);

        if ($bufSifra !== null && $curSifra !== null && $bufSifra === $curSifra) {
            return true;
        }

        if (! $this->hasPositionLabel($row)) {
            return true;
        }

        if ($curSifra !== null && $bufSifra !== null && PredmerSifra::compare($curSifra, $bufSifra) === 0) {
            return true;
        }

        $opis = trim((string) ($row['opis_aktivnosti'] ?? ''));

        return $this->isSpecContinuationLine($opis);
    }

    /**
     * @param  array<string, mixed>  $buffer
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function combine(array $buffer, array $row): array
    {
        $opisA = trim((string) ($buffer['opis_aktivnosti'] ?? ''));
        $opisB = trim((string) ($row['opis_aktivnosti'] ?? ''));
        if ($opisB !== '') {
            if ($opisA === '') {
                $buffer['opis_aktivnosti'] = $opisB;
            } elseif (! str_contains(mb_strtolower($opisA), mb_strtolower($opisB))) {
                $buffer['opis_aktivnosti'] = rtrim($opisA, " \t,;").' / '.$opisB;
            }
        }

        [$jm, $kol] = $this->pickUnitAndQuantity($buffer, $row);
        if ($jm !== null && $jm !== '') {
            $buffer['jedinica_mere'] = $jm;
        }
        if ($kol !== null) {
            $buffer['kolicina'] = $kol;
            $buffer['kolicina_predmer'] = $kol;
            $buffer['kolicina_final'] = $kol;
        }

        $cena = $this->floatVal($row['cena'] ?? null) ?? $this->floatVal($buffer['cena'] ?? null);
        if ($cena !== null) {
            $buffer['cena'] = $cena;
        }
        $ukupno = $this->floatVal($row['vrednost_izlazna_ponuda'] ?? null)
            ?? $this->floatVal($buffer['vrednost_izlazna_ponuda'] ?? null);
        if ($ukupno !== null) {
            $buffer['vrednost_izlazna_ponuda'] = $ukupno;
        }

        $buffer['row_type'] = 'stavka';
        $buffer['_merged_rows'] = ((int) ($buffer['_merged_rows'] ?? 1)) + 1;

        return $buffer;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return array{0:?string,1:?float}
     */
    private function pickUnitAndQuantity(array $a, array $b): array
    {
        $candidates = [];
        foreach ([$a, $b] as $row) {
            $jm = $this->normalizeJm((string) ($row['jedinica_mere'] ?? ''));
            $kol = $this->floatVal($row['kolicina'] ?? $row['kolicina_predmer'] ?? null);
            if ($jm === '' && $kol === null) {
                continue;
            }
            $candidates[] = ['jm' => $jm, 'kol' => $kol, 'prio' => $this->jmPriority($jm)];
        }

        if ($candidates === []) {
            return [null, null];
        }

        usort($candidates, function ($x, $y) {
            if ($x['prio'] !== $y['prio']) {
                return $y['prio'] <=> $x['prio'];
            }
            $kx = $x['kol'] ?? 0;
            $ky = $y['kol'] ?? 0;

            return $ky <=> $kx;
        });

        $best = $candidates[0];

        return [$best['jm'] !== '' ? $best['jm'] : null, $best['kol']];
    }

    private function jmPriority(string $jm): int
    {
        $jm = mb_strtolower($this->normalizeJm($jm));
        foreach (self::JM_PRIORITY as $i => $needle) {
            if ($jm === mb_strtolower($needle) || str_contains($jm, mb_strtolower($needle))) {
                return count(self::JM_PRIORITY) - $i;
            }
        }

        return 0;
    }

    private function normalizeJm(string $jm): string
    {
        $jm = trim(mb_strtolower(str_replace(["\xc2\xa0", '²', '³'], [' ', '2', '3'], $jm)));
        if (in_array($jm, ['jm', 'j.m.', 'j.m', 'jedinica mere', 'jed. mere', 'mere'], true)) {
            return '';
        }

        return $jm;
    }

    private function isSpecContinuationLine(string $opis): bool
    {
        $o = trim($opis);
        if ($o === '') {
            return true;
        }

        if (preg_match('/^(dim(enzij[ae])?|ø|⌀|fi|fi\.|boja|ral|pantone|nijansa|dezen|obr[ač]un po)\b/ui', $o)) {
            return true;
        }
        if (preg_match('/^\d+\s*[x×]\s*\d+/u', $o)) {
            return true;
        }
        if (preg_match('/^ø\s*\d+/ui', $o)) {
            return true;
        }
        if (mb_strlen($o) <= 45 && preg_match('/\b(mat|gloss|brillo|ceniza|oak|steel)\b/ui', $o)) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function hasPositionLabel(array $row): bool
    {
        $sifra = PredmerSifra::normalize($row['sifra'] ?? null);
        $rb = trim((string) ($row['redni_broj_pozicije'] ?? ''));

        return ($sifra !== null && $sifra !== '')
            || ($rb !== '' && ! preg_match('/^(I|II|III|IV|V|VI|VII|VIII|IX|X)$/u', $rb));
    }

    private function floatVal(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return (float) $v;
        }
        $s = str_replace([' ', "\xc2\xa0"], '', (string) $v);
        $s = str_replace(',', '.', $s);

        return is_numeric($s) ? (float) $s : null;
    }
}
