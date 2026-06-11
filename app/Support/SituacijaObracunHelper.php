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
     * Odbitak avansa — samo na avansnom računu (ne na privremenim situacijama).
     *
     * @param  array<string, mixed>  $obr
     */
    public static function odbitakAvans(array $obr): float
    {
        return (float) ($obr['odbitak_avans'] ?? 0);
    }

    /**
     * @param  array<string, mixed>  $obr
     * @return array<string, mixed>
     */
    public static function withOdbitakAvans(array $obr, float $iznos): array
    {
        $obr['odbitak_avans'] = round($iznos, 2);

        return $obr;
    }

    public static function retencija(array $obr): float
    {
        return (float) ($obr['retencija'] ?? 0);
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

    /**
     * Stavke za generisanje fakture / DOCX.
     *
     * @param  array<string, mixed>  $obr
     * @return array<int, array<string, mixed>>
     */
    public static function invoiceLineItems(array $obr, string $tip, bool $isUlazna): array
    {
        $bruto = (float) ($obr['bruto'] ?? 0);
        $opravdan = self::opravdanAvansIznos($obr);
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
            $odbitak = self::odbitakAvans($obr);
            if (abs($odbitak) > 0.0001) {
                $rows[] = ['opis' => 'Odbitak avansa', 'bezpdv' => -$odbitak, 'pdv' => 0];
            }
            if (abs($retencija) > 0.0001) {
                $label = $isUlazna ? 'Zadržavanje (garancija dobro izvršenje)' : 'Retencija (garancija dobro izvršenje)';
                $rows[] = ['opis' => $label, 'bezpdv' => -$retencija, 'pdv' => 0];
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

        if (in_array($tip, ['privremena', 'konacna'], true) && abs($opravdan) > 0.0001) {
            $rows[] = [
                'opis' => 'Opravđen avans iznos (po % izvršenja)',
                'bezpdv' => $opravdan,
                'pdv' => 0,
                'opravdan_avans' => true,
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
