<?php

namespace App\Services\Predmer;

use App\Support\PredmerSifra;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class PredmerRowNormalizer
{
    public function normalize(array $raw, array $meta = []): ?array
    {
        $raw = $this->expandPositionalColumns($raw);

        $redniBrojPozicije = $this->normalizeRedniBroj($this->cell($raw, [
            'redni_broj', 'redni_broj_pozicije', 'redni_br', 'red_br', 'r_br', 'rb', 'r_b',
            'br_predmera', 'broj_predmera', 'br_pozicije', 'br_poz', 'pozicija_predmera', 'poz',
        ]));
        $sifra = PredmerSifra::normalize($this->cell($raw, [
            'sifra', 'sifra_pozicije', 'oznaka', 'sifra_ugovaranja', 'pozicija', 'šifra', 'poz',
        ]));
        if ($sifra === null && $redniBrojPozicije !== null) {
            $sifra = PredmerSifra::normalize($redniBrojPozicije);
        }
        $opis = trim((string) ($this->cell($raw, ['opis_aktivnosti', 'opis', 'opis_radova', 'naziv', 'naziv_materijala']) ?? ''));

        if ($this->isHeaderEchoRow($opis, $sifra, $redniBrojPozicije)) {
            return null;
        }

        if ($redniBrojPozicije === null && $sifra === null && $opis === '') {
            return null;
        }

        $kolicina = $this->num($this->cellFuzzy($raw, ['kolicina', 'kolicina_materijala', 'kol', 'kolicina_radova'], ['kolicina', 'kol']));
        $jm = trim((string) ($this->cellFuzzy($raw, ['jedinica_mere', 'jm', 'j_m', 'jed_mere', 'jedinica', 'mere'], ['jm', 'j_m', 'jed', 'mere']) ?? ''));
        if (preg_match('/^(jm|j\.?\s*m\.?|jedinica\s*mere|jed\.?\s*mere|mere)$/ui', $jm)) {
            $jm = '';
        }

        $pozLabel = $redniBrojPozicije ?? $sifra;
        if ($pozLabel !== null && preg_match('/^(I|II|III|IV|V|VI|VII|VIII|IX|X)$/u', trim((string) $pozLabel))) {
            return null;
        }
        if ($pozLabel !== null && preg_match('/^\d{2}-\d{2}$/u', trim((string) $pozLabel)) && $kolicina === null) {
            return null;
        }
        if (preg_match('/\b(REKAPITULACIJA|NAPOMENA)\b/ui', $opis) && $kolicina === null && $jm === '') {
            return null;
        }

        if (preg_match('/\b(UKUPNO|SUMA)\b/ui', $opis)) {
            return null;
        }

        $type = $this->resolveRowType($opis, $sifra, $redniBrojPozicije, $kolicina, $jm);

        return array_merge($meta, [
            'redni_broj_pozicije' => $redniBrojPozicije,
            'pozicija_predmera' => $redniBrojPozicije,
            'sifra' => $sifra,
            'opis_aktivnosti' => $opis,
            'grupa_radova' => $meta['grupa_radova'] ?? $meta['source_sheet'] ?? null,
            'jedinica_mere' => $jm !== '' ? $jm : null,
            'kolicina' => $kolicina,
            'kolicina_predmer' => $kolicina,
            'cena' => $this->num($this->cellFuzzy($raw, ['cena', 'jed_cena', 'jc', 'jedinicna_cena'], ['cena', 'jc'])),
            'vrednost_izlazna_ponuda' => $this->num($this->cellFuzzy($raw, ['ukupno', 'vrednost', 'iznos', 'vrednost_izlazna_ponuda'], ['ukupno', 'vrednost', 'iznos'])),
            'planirani_pocetak' => $this->date($this->cell($raw, ['planirani_pocetak', 'pocetak', 'pocetak_ir'])),
            'planirani_kraj' => $this->date($this->cell($raw, ['planirani_kraj', 'kraj', 'kraj_ir'])),
            'pocetak_ir' => null,
            'kraj_ir' => null,
            'row_type' => $type,
            'ai_status' => 'pending',
        ]);
    }

    private function isHeaderEchoRow(string $opis, ?string $sifra, ?string $redniBroj): bool
    {
        $opisLower = mb_strtolower($opis);
        if (in_array($opisLower, ['opis', 'opis radova', 'opis pozicije', 'naziv'], true)) {
            return true;
        }
        foreach ([$sifra, $redniBroj] as $label) {
            if ($label !== null && preg_match('/^poz\.?$/ui', trim($label))) {
                return true;
            }
        }

        return false;
    }

    private function resolveRowType(string $opis, ?string $sifra, ?string $redniBroj, ?float $kolicina, string $jm): string
    {
        if ($kolicina !== null || $jm !== '') {
            return 'stavka';
        }

        if ($this->looksLikeGrupaHeader($opis, $sifra, $redniBroj)) {
            return 'grupa';
        }

        return 'stavka';
    }

    private function looksLikeGrupaHeader(string $opis, ?string $sifra, ?string $redniBroj): bool
    {
        if ($opis === '') {
            return false;
        }

        $label = trim((string) ($sifra ?? $redniBroj ?? ''));
        if ($label !== '' && preg_match('/^\d+$/', $label)) {
            return false;
        }

        if ($sifra !== null && preg_match('/^\d+\.\d+/', $sifra)) {
            return false;
        }

        $letters = preg_replace('/[^A-Za-zŠĐČĆŽšđčćž]/u', '', $opis);
        if ($letters === '') {
            return false;
        }

        $upper = mb_strtoupper($letters, 'UTF-8');
        if ($upper === $letters && mb_strlen($opis) >= 4) {
            return true;
        }

        if ($label !== '' && mb_strtoupper($label, 'UTF-8') === $label && $label === $opis) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function expandPositionalColumns(array $raw): array
    {
        if (isset($raw['kolicina']) || isset($raw['jedinica_mere'])) {
            return $raw;
        }

        $colKeys = array_filter(array_keys($raw), fn ($k) => preg_match('/^col_\d+$/', (string) $k));
        if (count($colKeys) < 2) {
            return $raw;
        }

        ksort($raw, SORT_NATURAL);
        $vals = array_values($raw);
        $out = $raw;

        if (! isset($out['poz']) && isset($vals[0])) {
            $out['poz'] = $vals[0];
        }
        if (! isset($out['opis']) && isset($vals[1])) {
            $out['opis'] = $vals[1];
        }
        for ($i = 2; $i < count($vals); $i++) {
            $v = $vals[$i];
            if (trim((string) $v) === '') {
                continue;
            }
            if (! isset($out['jedinica_mere']) && ! $this->looksNumericValue($v) && mb_strlen(trim((string) $v)) <= 12) {
                $out['jedinica_mere'] = $v;
                continue;
            }
            if (! isset($out['kolicina']) && $this->looksNumericValue($v)) {
                $out['kolicina'] = $v;
                continue;
            }
            if (! isset($out['cena']) && $this->looksNumericValue($v)) {
                $out['cena'] = $v;
                continue;
            }
            if (! isset($out['ukupno']) && $this->looksNumericValue($v)) {
                $out['ukupno'] = $v;
            }
        }

        return $out;
    }

    private function looksNumericValue(mixed $v): bool
    {
        return $this->num($v) !== null;
    }

    private function normalizeRedniBroj(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $s = trim(preg_replace('/\s+/', ' ', str_replace("\xc2\xa0", ' ', (string) $value)));
        if ($s === '' || preg_match('/^\s*[-–—]\s*$/u', $s)) {
            return null;
        }
        if (preg_match('/^\d+,\d+([.,]\d+)?$/u', $s)) {
            $s = str_replace(',', '.', $s);
        }

        return $s;
    }

    private function cell(array $row, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                return $row[$key];
            }
            $lk = strtolower(str_replace(' ', '_', $key));
            foreach ($row as $rk => $rv) {
                if (strtolower(str_replace(' ', '_', (string) $rk)) === $lk && trim((string) $rv) !== '') {
                    return $rv;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $exactKeys
     * @param  list<string>  $containsPatterns
     */
    private function cellFuzzy(array $row, array $exactKeys, array $containsPatterns): mixed
    {
        $v = $this->cell($row, $exactKeys);
        if ($v !== null) {
            return $v;
        }

        foreach ($row as $rk => $rv) {
            if (trim((string) $rv) === '') {
                continue;
            }
            $lk = mb_strtolower(str_replace([' ', '.', '-'], '_', (string) $rk));
            foreach ($containsPatterns as $pattern) {
                if (str_contains($lk, $pattern)) {
                    return $rv;
                }
            }
        }

        return null;
    }

    private function num(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            $n = (float) $v;

            return (! is_finite($n) || abs($n) >= 1e14) ? null : $n;
        }
        $s = str_replace([' ', "\xc2\xa0"], '', (string) $v);
        if (str_contains($s, ',') && str_contains($s, '.')) {
            $s = strrpos($s, ',') > strrpos($s, '.') ? str_replace('.', '', str_replace(',', '.', $s)) : str_replace(',', '', $s);
        } else {
            $s = str_replace(',', '.', $s);
        }
        $s = preg_replace('/[^0-9.\-]/', '', $s);
        if ($s === '' || ! is_numeric($s)) {
            return null;
        }
        $n = (float) $s;

        return (! is_finite($n) || abs($n) >= 1e14) ? null : $n;
    }

    private function date(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        try {
            if (is_numeric($v)) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $v))->format('Y-m-d');
            }

            return Carbon::parse($v)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
