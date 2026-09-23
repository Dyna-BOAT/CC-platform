<?php

namespace App\Support;

class SituacijaObracunHelper
{
    /**
     * Opravdan avans na situaciji/fakturi (čita i staro polje odbitak_avans).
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
     * Opravdan avans u koloni Avans (čita i staro polje odbitak_avans).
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

    /** Opravdan avans u koloni Avans = ukupan avans × kumulativni % izvršenja. */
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
     * U koloni Avans upisuje opravdan avans i preostalo zadržavanje prema kumulativnom % izvršenja.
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

    /** Format iznosa: 1.234.567,89 ili 1.234.567 (bez nepotrebnih ,00). */
    public static function formatIznos(float $amount, int $maxDecimals = 2): string
    {
        $formatted = number_format($amount, $maxDecimals, ',', '.');
        if (! str_contains($formatted, ',')) {
            return $formatted;
        }

        return rtrim(rtrim($formatted, '0'), ',');
    }

    /** Format procenata: 30 ili 30,5 (bez nepotrebnih ,00). */
    public static function formatProcenat(float $value, int $maxDecimals = 2): string
    {
        return self::formatIznos($value, $maxDecimals);
    }

    /** Format iznosa sa valutom: 1.234.567,89 EUR */
    public static function formatIznosValuta(float $amount, string $valuta): string
    {
        $code = strtoupper(trim($valuta));
        if (! in_array($code, ['RSD', 'EUR', 'USD'], true)) {
            $code = 'RSD';
        }

        $suffix = match ($code) {
            'EUR' => '€',
            'USD' => 'USD',
            default => 'Din.',
        };

        return self::formatIznos($amount) . "\u{00a0}" . $suffix;
    }

    /**
     * Kurs i RSD iznos za avans (Excel rekapitulacija).
     *
     * @param  array<string, mixed>  $obr
     * @return array{kurs_eur_rsd: ?float, uplaceno_rsd: ?float, za_naplatu_rsd: ?float}
     */
    public static function kursPodaciIzObracuna(array $obr): array
    {
        $kurs = isset($obr['kurs_eur_rsd']) ? (float) $obr['kurs_eur_rsd'] : null;
        $uplaceno = isset($obr['uplaceno_rsd']) ? (float) $obr['uplaceno_rsd'] : null;
        $zaNaplatu = isset($obr['za_naplatu_rsd']) ? (float) $obr['za_naplatu_rsd'] : null;

        return [
            'kurs_eur_rsd' => $kurs > 0 ? round($kurs, 4) : null,
            'uplaceno_rsd' => $uplaceno !== null ? round($uplaceno, 2) : null,
            'za_naplatu_rsd' => $zaNaplatu !== null ? round($zaNaplatu, 2) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $obr
     * @return array<string, mixed>
     */
    public static function withKursKonverzija(array $obr, float $kurs, string $valuta): array
    {
        $kurs = max(0.0001, round($kurs, 4));
        $obr['kurs_eur_rsd'] = $kurs;

        if (! in_array(strtoupper($valuta), ['EUR', 'USD'], true)) {
            return $obr;
        }

        $bruto = (float) ($obr['bruto'] ?? 0);
        $zaNaplatu = (float) ($obr['za_naplatu'] ?? $bruto);
        $obr['uplaceno_rsd'] = round($bruto * $kurs, 2);
        $obr['za_naplatu_rsd'] = round($zaNaplatu * $kurs, 2);

        return $obr;
    }

    /**
     * Podrazumevane vrednosti za Excel export.
     * D49 = kurs poslednje privremene; N12 / M12 = kurs i RSD avansne profakture.
     *
     * @return array{kurs_eur_rsd: float, avans_uplacen_rsd: ?float, avans_kurs: ?float}
     */
    public static function avansExcelExportDefaults(
        ?\App\Models\SituacijaIzlazna $avans,
        string $ugovorValuta,
        ?\App\Models\SituacijaIzlazna $poslednjaPrivremena = null,
    ): array {
        $defaultKurs = (float) config('situacija-obracun.default_kurs_eur_rsd', 117.0);

        $avansObr = $avans && is_array($avans->obracun_json) ? $avans->obracun_json : [];
        $avansKursData = self::kursPodaciIzObracuna($avansObr);
        $avansKurs = $avansKursData['kurs_eur_rsd'];

        $sitObr = $poslednjaPrivremena && is_array($poslednjaPrivremena->obracun_json)
            ? $poslednjaPrivremena->obracun_json
            : [];
        $sitKurs = self::kursPodaciIzObracuna($sitObr)['kurs_eur_rsd'] ?? $defaultKurs;

        $uplaceno = $avansKursData['uplaceno_rsd'];
        $brutoEur = (float) ($avansObr['bruto'] ?? $avans?->vrednost ?? 0);
        if (in_array(strtoupper($ugovorValuta), ['EUR', 'USD'], true) && $brutoEur > 0 && $avansKurs) {
            $uplaceno = round($brutoEur * $avansKurs, 2);
        }

        return [
            'kurs_eur_rsd' => $sitKurs,
            'avans_uplacen_rsd' => $uplaceno,
            'avans_kurs' => $avansKurs,
        ];
    }

    /** Parsira kurs iz forme (npr. 117,2543). */
    public static function parseKursInput(mixed $value): ?float
    {
        $parsed = self::parseVrednostInput($value);

        return $parsed !== null && $parsed > 0 ? round($parsed, 4) : null;
    }

    /** Parsira unos vrednosti iz forme (npr. 1.234,56 ili 1234.56 iz JS). */
    public static function parseVrednostInput(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value) && is_numeric($value)) {
            return round((float) $value, 2);
        }

        $v = trim((string) $value);
        $v = str_replace(["\xc2\xa0", ' '], '', $v);

        if ($v === '') {
            return null;
        }

        $hasComma = str_contains($v, ',');
        $hasDot = str_contains($v, '.');

        if ($hasComma && $hasDot) {
            // sr: 1.998.478,65 — tačke su hiljade, zarez decimala
            $v = str_replace('.', '', $v);
            $v = str_replace(',', '.', $v);
        } elseif ($hasComma) {
            $v = str_replace(',', '.', $v);
        } elseif ($hasDot) {
            // JS/API: 1998478.65 (decimalna tačka) ili 1.998.478 (hiljade)
            if (preg_match('/^\d{1,3}(\.\d{3})+$/', $v)) {
                $v = str_replace('.', '', $v);
            }
        }

        $v = preg_replace('/[^0-9.\-]/', '', $v);

        return $v === '' || ! is_numeric($v) ? null : round((float) $v, 2);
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

        if ($tip === 'privremena' && ! empty($obr['dinar_stavke']) && is_array($obr['dinar_stavke'])) {
            return array_map(function (array $row) {
                return [
                    'opis' => (string) ($row['opis'] ?? ''),
                    'bezpdv' => (float) ($row['bezpdv'] ?? 0),
                    'pdv' => 0,
                    'ukupno_za_placanje' => ! empty($row['ukupno_za_placanje']),
                ];
            }, $obr['dinar_stavke']);
        }

        if (abs($bruto) > 0.0001) {
            $rows[] = [
                'opis' => 'Vrednost situacije (bruto)',
                'bezpdv' => $bruto,
                'pdv' => 0,
                'vrednost_situacije' => true,
            ];
        }

        if ($tip === 'privremena') {
            $odbitakAvans = (float) ($obr['odbitak_avans_iznos'] ?? 0);
            if (abs($odbitakAvans) > 0.0001) {
                $rows[] = [
                    'opis' => 'Odbija se uplaćen avans',
                    'bezpdv' => -$odbitakAvans,
                    'pdv' => 0,
                ];
            }
            $depozit = (float) ($obr['depozit_iznos'] ?? $retencija);
            $depozitProc = $obr['depozit_procenat'] ?? null;
            $label = 'Zadržava se ' . self::formatProcenat((float) ($depozitProc ?? 0)) . '% na ime garancije za dobro izvršenje posla';
            $rows[] = ['opis' => $label, 'bezpdv' => -$depozit, 'pdv' => 0];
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
