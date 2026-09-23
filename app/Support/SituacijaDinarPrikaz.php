<?php

namespace App\Support;

class SituacijaDinarPrikaz
{
    /**
     * Sedam redova privremene situacije u dinarima (kao na listu situacije).
     *
     * @param  array<string, mixed>  $priv
     * @param  array<string, mixed>  $data
     * @return list<array{br: int, opis: string, bezpdv: float, pdv: float, ukupno_za_placanje?: bool}>
     */
    public static function rows(array $priv, array $data): array
    {
        $n = (int) ($priv['redni_broj'] ?? 1);
        $bar = trim((string) ($priv['bar'] ?? ''));
        $rim = (string) ($priv['rimski'] ?? RomanNumeral::fromInt($n));
        $prethN = $n - 1;
        $prethRim = $prethN > 0 ? RomanNumeral::fromInt($prethN) : '';
        $prethBar = trim((string) ($priv['prethodna_bar'] ?? ''));
        $depozitProc = (float) ($data['depozit_procenat'] ?? $priv['depozit_procenat'] ?? 0);
        $avansSit = is_array($data['avans_situacija'] ?? null) ? $data['avans_situacija'] : [];
        $avans = is_array($data['avans'] ?? null) ? $data['avans'] : [];
        $avansBar = trim((string) ($avansSit['bar'] ?? ''));
        $avansDatum = trim((string) ($avansSit['datum'] ?? ''));
        $avansKurs = (float) ($avans['kurs'] ?? $priv['kurs_eur_rsd'] ?? 0);
        $lokativ = mb_strtolower(RomanNumeral::srZenskiLokativ($n));

        $row2 = $prethN > 0
            ? 'Odbija se vrednost izvedenih radova po '.$prethRim.' privremenoj situaciji'
                .($prethBar !== '' ? ' br '.$prethBar : '')
            : 'Odbija se vrednost izvedenih radova po prethodnoj privremenoj situaciji (nema)';

        $row3 = 'Ukupno po '.$rim.' privremenoj situaciji'.($bar !== '' ? ' br: '.$bar : '');

        $row4 = 'Odbija se uplaćen avans';
        if ($avansBar !== '') {
            $row4 .= ' po avansnom računu '.$avansBar;
        }
        if ($avansDatum !== '') {
            $row4 .= ' od '.$avansDatum;
        }
        if ($avansKurs > 0) {
            $row4 .= ' po srednjem kursu '.self::formatKurs($avansKurs).'din';
        }

        $row5 = 'Preostalo za uplatu po '.$lokativ.' privremenoj situaciji'.($bar !== '' ? ' '.$bar : '');
        $row6 = 'Zadržava se '.self::formatPct($depozitProc).'% na ime garancije za dobro izvršenje posla';

        $prethodna = round((float) ($priv['prethodna_rsd'] ?? 0), 2);
        $period = round((float) ($priv['this_period_rsd'] ?? 0), 2);
        $kumulativ = round((float) ($priv['kumulativ_rsd'] ?? 0), 2);
        if ($kumulativ <= 0) {
            $kumulativ = round($prethodna + $period, 2);
        }

        return [
            ['br' => 1, 'opis' => 'Ukupna vrednost izvedenih radova', 'bezpdv' => $kumulativ, 'pdv' => 0.0],
            ['br' => 2, 'opis' => $row2, 'bezpdv' => $prethodna, 'pdv' => 0.0],
            ['br' => 3, 'opis' => $row3, 'bezpdv' => $period, 'pdv' => 0.0],
            ['br' => 4, 'opis' => $row4, 'bezpdv' => round((float) ($priv['odbitak_avans_rsd'] ?? 0), 2), 'pdv' => 0.0],
            ['br' => 5, 'opis' => $row5, 'bezpdv' => round((float) ($priv['posle_avansa_rsd'] ?? 0), 2), 'pdv' => 0.0],
            ['br' => 6, 'opis' => $row6, 'bezpdv' => round((float) ($priv['retencija_rsd'] ?? 0), 2), 'pdv' => 0.0],
            [
                'br' => 7,
                'opis' => 'Ukupno za uplatu po situaciji',
                'bezpdv' => round((float) ($priv['za_uplatu_rsd'] ?? 0), 2),
                'pdv' => 0.0,
                'ukupno_za_placanje' => true,
            ],
        ];
    }

    public static function formatKurs(float $kurs): string
    {
        return number_format($kurs, 4, ',', '');
    }

    public static function formatPct(float $pct): string
    {
        if (abs($pct - round($pct)) < 0.001) {
            return (string) (int) round($pct);
        }

        return rtrim(rtrim(number_format($pct, 2, ',', ''), '0'), ',');
    }
}
