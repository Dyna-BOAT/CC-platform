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
     * @param  array<string, mixed>  $row
     */
    public static function buildDefaultNapomena(array $payload, array $row, int $draftId = 0): string
    {
        $jm = trim((string) ($row['jedinica_mere'] ?? ''));
        $kolRaw = $row['kolicina_final'] ?? $row['kolicina'] ?? null;
        $kolicina = is_numeric($kolRaw) ? (float) $kolRaw : null;
        $oznaka = self::oznakaPozicije($row);

        $parts = [
            $draftId > 0 ? 'Predmer draft #'.$draftId : 'Predmer',
        ];
        $sheet = trim((string) ($row['source_sheet'] ?? ''));
        if ($sheet !== '') {
            $parts[] = 'sheet '.$sheet;
        }
        if ($oznaka !== '') {
            $parts[] = 'oznaka '.$oznaka;
        }
        if ($jm !== '') {
            $parts[] = 'JM '.$jm;
        }
        if ($kolicina !== null) {
            $parts[] = 'kol '.$kolicina;
        }

        return mb_substr(implode(' / ', $parts), 0, 65000);
    }

    /**
     * Oznaka iz predmera (šifra / r.br. pozicije) — korisno kad kategorija pozicije nije mapirana.
     *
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
     * Spoji AI napomenu (faza…) sa podrazumevanim izvorom; dodaj oznaku ako pozicija nije mapirana.
     *
     * @param  array<string, mixed>  $row
     */
    public static function resolveNapomenaForDinamika(array $row, int $draftId, ?int $pozicijaRadovaId = null): string
    {
        $default = self::buildDefaultNapomena([], $row, $draftId);
        $napomena = trim((string) ($row['napomene'] ?? ''));

        if ($napomena === '') {
            $napomena = $default;
        } elseif (! str_contains($napomena, 'Predmer draft #') && ! str_contains($napomena, 'Predmer /')) {
            $napomena = $default.' | '.$napomena;
        }

        $oznaka = self::oznakaPozicije($row);
        $pozicijaMapped = $pozicijaRadovaId !== null && $pozicijaRadovaId > 0;
        if ($oznaka !== '' && ! $pozicijaMapped && ! str_contains($napomena, 'oznaka '.$oznaka)) {
            $napomena .= ' / oznaka '.$oznaka.' (nije mapirana)';
        }

        return mb_substr($napomena, 0, 65000);
    }
}
