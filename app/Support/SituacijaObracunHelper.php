<?php

namespace App\Support;

class SituacijaObracunHelper
{
    /**
     * Opravđen avans na situaciji/fakturi (čita i staro polje odbitak_avans).
     *
     * @param  array<string, mixed>  $obr
     */
    public static function opravdanAvansIznos(array $obr): float
    {
        return (float) ($obr['opravdan_avans_iznos'] ?? $obr['odbitak_avans'] ?? 0);
    }

    /**
     * @param  array<string, mixed>  $obr
     * @return array<string, mixed>
     */
    public static function withOpravdanAvans(array $obr, float $iznos): array
    {
        $obr['opravdan_avans_iznos'] = round($iznos, 2);

        return $obr;
    }

    /**
     * Opravđen avans u koloni Avans (čita i staro polje odbitak_avans).
     *
     * @param  array<string, mixed>  $obr
     */
    public static function opravdanAvansUKoloni(array $obr): float
    {
        return (float) ($obr['opravdan_avans'] ?? $obr['odbitak_avans'] ?? 0);
    }

    /** @deprecated Koristiti opravdanAvansUKoloni() */
    public static function odbitakAvans(array $obr): float
    {
        return self::opravdanAvansUKoloni($obr);
    }

    public static function retencija(array $obr): float
    {
        return (float) ($obr['retencija'] ?? 0);
    }

    public static function pocetnaRetencijaNaAvansu(array $obr): float
    {
        return (float) ($obr['retencija_pocetna'] ?? $obr['retencija'] ?? 0);
    }

    /** Opravđen avans u koloni Avans = ukupan avans × kumulativni % izvršenja. */
    public static function opravdanAvansPoIzvrsenju(float $avansIznos, float $kumulativniProcenat): float
    {
        $kum = min(100.0, max(0.0, $kumulativniProcenat));

        return round($avansIznos * $kum / 100, 2);
    }

    /** Zadržavanje koje je još vezano za avans (smanjuje se sa % izvršenja). */
    public static function zadrzavanjeOstaloNaAvansu(float $pocetnaRetencija, float $kumulativniProcenat): float
    {
        $kum = min(100.0, max(0.0, $kumulativniProcenat));

        return round($pocetnaRetencija * (1 - $kum / 100), 2);
    }

    /**
     * U koloni Avans upisuje opravđen avans i preostalo zadržavanje prema kumulativnom % izvršenja.
     *
     * @param  list<array<string, mixed>>  $columns
     */
    public static function applyAvansColumnStanje(array &$columns, float $avansIznos, float $kumulativniProcenat): void
    {
        foreach ($columns as &$col) {
            if ((string) ($col['tip'] ?? '') !== 'avans') {
                continue;
            }

            $pocetna = self::pocetnaRetencijaNaAvansu($col);
            $col['retencija_pocetna'] = round($pocetna, 2);
            $col['opravdan_avans'] = self::opravdanAvansPoIzvrsenju($avansIznos, $kumulativniProcenat);
            $col['odbitak_avans'] = null;
            $col['zadrzavanje_ostalo'] = self::zadrzavanjeOstaloNaAvansu($pocetna, $kumulativniProcenat);
            $col['retencija'] = $col['zadrzavanje_ostalo'];
            $col['opravdan_avans_iznos'] = null;

            break;
        }
        unset($col);
    }

    /**
     * Vrednost situacije = bruto (ne umanjuje se avansom).
     *
     * @param  array<string, mixed>  $obr
     */
    public static function vrednostSituacije(array $obr, ?float $fallback = null): ?float
    {
        if (isset($obr['bruto'])) {
            return round((float) $obr['bruto'], 2);
        }

        return $fallback !== null ? round($fallback, 2) : null;
    }

    /**
     * @param  array<string, mixed>  $obr
     */
    public static function zaPlacanje(array $obr, ?float $fallback = null): float
    {
        return round((float) ($obr['za_isplatu'] ?? $obr['za_naplatu'] ?? $fallback ?? 0), 2);
    }

    /** Format iznosa sa valutom: 1.234.567,89 EUR */
    public static function formatIznosValuta(float $amount, string $valuta): string
    {
        $code = strtoupper(trim($valuta));
        if (! in_array($code, ['RSD', 'EUR', 'USD'], true)) {
            $code = 'RSD';
        }

        return number_format($amount, 2, ',', '.') . "\u{00a0}" . $code;
    }

    /** Parsira unos vrednosti iz forme (npr. 1.234,56). */
    public static function parseVrednostInput(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value) && is_numeric($value)) {
            return round((float) $value, 2);
        }

        $v = trim((string) $value);
        $v = str_replace("\xc2\xa0", ' ', $v);
        $v = str_replace(['.', ' '], '', $v);
        $v = str_replace(',', '.', $v);
        $v = preg_replace('/[^0-9.\-]/', '', $v);

        return $v === '' ? null : round((float) $v, 2);
    }

    /**
     * Stavke za generisanje fakture / DOCX.
     *
     * @param  array<string, mixed>  $obr
     * @return array<int, array<string, mixed>>
     */
    public static function invoiceLineItems(array $obr, string $tip, bool $isUlazna): array
    {
        $bruto = (float) ($obr['bruto'] ?? 0);
        $retencija = (float) ($obr['retencija'] ?? 0);
        $oslobodjena = (float) ($obr['oslobodjena_retencija'] ?? 0);
        $zaPlacanje = self::zaPlacanje($obr);

        $rows = [];

        if ($tip === 'avans') {
            if (abs($bruto) > 0.0001) {
                $rows[] = [
                    'opis' => 'Avans po ugovoru (bruto)',
                    'bezpdv' => $bruto,
                    'pdv' => 0,
                    'vrednost_situacije' => true,
                ];
            }
            $zadrzavanjePriIsplati = self::pocetnaRetencijaNaAvansu($obr);
            if (abs($zadrzavanjePriIsplati) > 0.0001) {
                $label = $isUlazna ? 'Zadržavanje pri isplati avansa' : 'Retencija pri naplati avansa';
                $rows[] = ['opis' => $label, 'bezpdv' => -$zadrzavanjePriIsplati, 'pdv' => 0];
            }
            $totalLabel = $isUlazna ? 'Ukupno za isplatu' : 'Ukupno za naplatu';
            $rows[] = ['opis' => $totalLabel, 'bezpdv' => $zaPlacanje, 'pdv' => 0, 'ukupno_za_placanje' => true];

            return $rows;
        }

        if (abs($bruto) > 0.0001) {
            $rows[] = [
                'opis' => 'Vrednost situacije (bruto)',
                'bezpdv' => $bruto,
                'pdv' => 0,
                'vrednost_situacije' => true,
            ];
        }

        if (abs($oslobodjena) > 0.0001) {
            $rows[] = ['opis' => 'Oslobođena retencija', 'bezpdv' => $oslobodjena, 'pdv' => 0];
        }

        $totalLabel = $isUlazna ? 'Ukupno za isplatu' : 'Ukupno za naplatu';
        $rows[] = [
            'opis' => $totalLabel,
            'bezpdv' => $zaPlacanje,
            'pdv' => 0,
            'ukupno_za_placanje' => true,
        ];

        return $rows;
    }
}
