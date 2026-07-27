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
     * @param  array<string, mixed>  $payload
     */
    public static function buildDefaultNapomena(array $payload, array $row, int $draftId = 0): string
    {
        $jm = trim((string) ($row['jedinica_mere'] ?? ''));
        $kolRaw = $row['kolicina_final'] ?? $row['kolicina'] ?? null;
        $kolicina = is_numeric($kolRaw) ? (float) $kolRaw : null;

        $napomena = $draftId > 0
            ? 'Predmer draft #'.$draftId
            : 'Predmer';
        $napomena .= ' / sheet '.($row['source_sheet'] ?? '');
        if ($jm !== '') {
            $napomena .= ' / JM '.$jm;
        }
        if ($kolicina !== null) {
            $napomena .= ' / kol '.$kolicina;
        }

        return mb_substr($napomena, 0, 65000);
    }
}
