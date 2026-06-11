<?php

namespace App\Services\Predmer;

use App\Support\PredmerSifra;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class PredmerRowNormalizer
{
    public function normalize(array $raw, array $meta = []): ?array
    {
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
        if ($redniBrojPozicije === null && $sifra === null && $opis === '') {
            return null;
        }
        $kolicina = $this->num($this->cell($raw, ['kolicina', 'kolicina_materijala', 'kol']));
        $jm = trim((string) ($this->cell($raw, ['jedinica_mere', 'jm', 'j_m', 'jed_mere']) ?? ''));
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
        $type = preg_match('/\b(UKUPNO|SUMA)\b/ui', $opis) ? 'sumarno' : (($kolicina === null && $jm === '' && ($sifra || $redniBrojPozicije)) ? 'grupa' : 'stavka');
        if ($type === 'sumarno') {
            return null;
        }
        return array_merge($meta, [
            'redni_broj_pozicije' => $redniBrojPozicije,
            'pozicija_predmera' => $redniBrojPozicije,
            'sifra' => $sifra,
            'opis_aktivnosti' => $opis,
            'jedinica_mere' => $jm ?: null,
            'kolicina' => $kolicina,
            'kolicina_predmer' => $kolicina,
            'cena' => $this->num($this->cell($raw, ['cena', 'jed_cena', 'jc'])),
            'vrednost_izlazna_ponuda' => $this->num($this->cell($raw, ['ukupno', 'vrednost', 'iznos', 'vrednost_izlazna_ponuda'])),
            'planirani_pocetak' => $this->date($this->cell($raw, ['planirani_pocetak', 'pocetak', 'pocetak_ir'])),
            'planirani_kraj' => $this->date($this->cell($raw, ['planirani_kraj', 'kraj', 'kraj_ir'])),
            'pocetak_ir' => null,
            'kraj_ir' => null,
            'row_type' => $type,
            'ai_status' => 'pending',
        ]);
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

    private function num(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return (float) $v;
        }
        $s = str_replace([' ', "\xc2\xa0"], '', (string) $v);
        if (str_contains($s, ',') && str_contains($s, '.')) {
            $s = strrpos($s, ',') > strrpos($s, '.') ? str_replace('.', '', str_replace(',', '.', $s)) : str_replace(',', '', $s);
        } else {
            $s = str_replace(',', '.', $s);
        }
        $s = preg_replace('/[^0-9.\-]/', '', $s);
        return $s === '' ? null : (float) $s;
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
