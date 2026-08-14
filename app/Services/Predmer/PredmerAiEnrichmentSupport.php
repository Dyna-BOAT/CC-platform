<?php

namespace App\Services\Predmer;

class PredmerAiEnrichmentSupport
{
    /**
     * @param  array<string, mixed>  $row
     */
    public static function applyBaseFields(array &$row): void
    {
        if (! empty($row['planirani_pocetak'])) {
            $row['pocetak_ir'] = $row['planirani_pocetak'];
        }
        if (! empty($row['planirani_kraj'])) {
            $row['kraj_ir'] = $row['planirani_kraj'];
        }
        if (isset($row['kolicina_final']) && $row['kolicina_final'] !== null) {
            $row['kolicina'] = $row['kolicina_final'];
        }
        self::ensureSheetNapomena($row);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function inferTipAngazovanja(array $row): string
    {
        $tip = strtolower(trim((string) ($row['tip_angazovanja'] ?? '')));
        if (in_array($tip, ['rad', 'materijal', 'radimaterijal'], true)) {
            return $tip;
        }

        $opis = mb_strtolower((string) ($row['opis_aktivnosti'] ?? ''));
        if (preg_match('/\b(materijal|dobava|nabavka|oprema|uređaj|uredjaj)\b/u', $opis)) {
            return 'materijal';
        }

        return 'radimaterijal';
    }

    /**
     * Napomena: prvi deo pre zareza = naziv sheet-a (podela predmera / faza podugovaranja).
     *
     * @param  array<string, mixed>  $row
     */
    public static function ensureSheetNapomena(array &$row): void
    {
        $sheet = self::sheetName($row);
        if ($sheet === '') {
            return;
        }

        $row['faza_podugovaranja'] = $sheet;
        $row['napomene'] = self::resolveNapomenaForDinamika($row) ?? $sheet;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function sheetName(array $row): string
    {
        $sheet = trim((string) ($row['source_sheet'] ?? $row['predmer_source_sheet'] ?? ''));
        if ($sheet === '') {
            return '';
        }
        $sheet = str_replace(',', ' ', $sheet);

        return trim(preg_replace('/\s+/u', ' ', $sheet) ?? $sheet);
    }

    /**
     * Napomena = naziv sheet-a (+ opcioni dodatak posle zareza).
     *
     * @param  array<string, mixed>  $row
     */
    public static function resolveNapomenaForDinamika(array $row): ?string
    {
        $sheet = self::sheetName($row);
        $napomena = trim((string) ($row['napomene'] ?? ''));
        if ($napomena === '' && $sheet === '') {
            $napomena = trim((string) ($row['faza_podugovaranja'] ?? ''));
        }

        if ($napomena === '' || str_starts_with($napomena, 'Predmer draft #') || str_starts_with($napomena, 'Predmer /')) {
            return $sheet !== '' ? mb_substr($sheet, 0, 65000) : null;
        }

        if ($sheet !== '' && ! str_starts_with(mb_strtolower($napomena), mb_strtolower($sheet))) {
            $rest = $napomena;
            if (str_contains($napomena, ',')) {
                $rest = trim((string) (explode(',', $napomena, 2)[1] ?? ''));
            }
            $napomena = $rest !== '' && mb_strtolower($rest) !== mb_strtolower($sheet)
                ? $sheet.', '.$rest
                : $sheet;
        }

        return $napomena !== '' ? mb_substr($napomena, 0, 65000) : null;
    }

    /**
     * Ljudski čitljiv izvor za UI (nije polje napomene).
     *
     * @param  array<string, mixed>  $row
     */
    public static function buildIzvorLabel(array $row, int $draftId = 0): string
    {
        $parts = [];
        if ($draftId > 0) {
            $parts[] = 'Predmer draft #'.$draftId;
        }
        $sheet = trim((string) ($row['source_sheet'] ?? $row['predmer_source_sheet'] ?? ''));
        if ($sheet !== '') {
            $parts[] = 'sheet '.$sheet;
        }
        $oznaka = self::oznakaPozicije($row);
        if ($oznaka !== '') {
            $parts[] = 'oznaka '.$oznaka;
        }
        $jm = trim((string) ($row['jedinica_mere'] ?? ''));
        if ($jm !== '') {
            $parts[] = 'JM '.$jm;
        }

        return implode(' / ', $parts);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function oznakaPozicije(array $row): string
    {
        foreach (['sifra', 'pozicija_predmera', 'redni_broj_pozicije', 'pozicija'] as $key) {
            $v = trim((string) ($row[$key] ?? ''));
            if ($v !== '') {
                return $v;
            }
        }

        return '';
    }

    /**
     * @deprecated Use buildIzvorLabel / resolveNapomenaForDinamika
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $row
     */
    public static function buildDefaultNapomena(array $payload, array $row, int $draftId = 0): string
    {
        return self::buildIzvorLabel($row, $draftId);
    }
}
