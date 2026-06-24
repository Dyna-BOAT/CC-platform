<?php

namespace App\Support;

use App\Models\Project;
use App\Models\ProjectLicnaKarta;
use App\Models\UgovorInvestitor;

class ProjectLicnaKartaUgovornaDokumentacija
{
    /**
     * @return array{
     *     ud_ugovor_broj: string,
     *     ud_datum_potpisivanja: ?string,
     *     ud_predmet_ugovora: string,
     *     ud_tip_ugovora: string,
     *     ud_ukupna_vrednost: string,
     *     ud_avans: string,
     *     ud_rok: string,
     *     ud_garantni_period: string,
     *     ud_ugovorne_kazne: string,
     *     ud_garancija_za_avans: string,
     *     ud_garancije: list<array{tip: string, instrument: string, vrednost: string, datum_od: string, datum_do: string, napomena: string}>
     * }
     */
    public static function resolve(Project $project, ?UgovorInvestitor $ugovor, ?ProjectLicnaKarta $licnaKarta): array
    {
        $defaults = self::defaultsFromSources($project, $ugovor);

        return [
            'ud_ugovor_broj' => (string) ($licnaKarta?->ud_ugovor_broj ?? $defaults['ud_ugovor_broj']),
            'ud_datum_potpisivanja' => $licnaKarta?->ud_datum_potpisivanja?->format('Y-m-d')
                ?? $defaults['ud_datum_potpisivanja'],
            'ud_predmet_ugovora' => (string) ($licnaKarta?->ud_predmet_ugovora ?? $defaults['ud_predmet_ugovora']),
            'ud_tip_ugovora' => (string) ($licnaKarta?->ud_tip_ugovora ?? $defaults['ud_tip_ugovora']),
            'ud_ukupna_vrednost' => (string) ($licnaKarta?->ud_ukupna_vrednost ?? $defaults['ud_ukupna_vrednost']),
            'ud_avans' => (string) ($licnaKarta?->ud_avans ?? $defaults['ud_avans']),
            'ud_rok' => (string) ($licnaKarta?->ud_rok ?? $defaults['ud_rok']),
            'ud_garantni_period' => (string) ($licnaKarta?->ud_garantni_period ?? $defaults['ud_garantni_period']),
            'ud_ugovorne_kazne' => (string) ($licnaKarta?->ud_ugovorne_kazne ?? ''),
            'ud_garancija_za_avans' => (string) ($licnaKarta?->ud_garancija_za_avans ?? $defaults['ud_garancija_za_avans']),
            'ud_garancije' => self::resolveGarancije($ugovor, $licnaKarta),
        ];
    }

    /**
     * @return list<array{tip: string, instrument: string, vrednost: string, datum_od: string, datum_do: string, napomena: string}>
     */
    public static function resolveGarancije(?UgovorInvestitor $ugovor, ?ProjectLicnaKarta $licnaKarta): array
    {
        $saved = $licnaKarta?->ud_garancije;
        if (is_array($saved) && $saved !== []) {
            return array_values(array_map([self::class, 'normalizeGarancijaRow'], $saved));
        }

        if (! $ugovor) {
            return [self::emptyGarancijaRow()];
        }

        $instrument = self::instrumentLabel($ugovor);
        $rows = [];

        $map = [
            'garancija_avans' => 'Avans',
            'garancija_dobro_izvrsenje_posla' => 'Dobro izvršenje posla',
            'garancija_garantni_rok' => 'Garancija za otklanjanje nedostataka u garantnom roku',
            'garancija_depozit' => 'Depozit',
        ];

        foreach ($map as $flag => $tip) {
            if ($ugovor->{$flag}) {
                $rows[] = [
                    'tip' => $tip,
                    'instrument' => $instrument,
                    'vrednost' => '',
                    'datum_od' => '',
                    'datum_do' => '',
                    'napomena' => '',
                ];
            }
        }

        return $rows !== [] ? $rows : [self::emptyGarancijaRow()];
    }

    /**
     * @return array{tip: string, instrument: string, vrednost: string, datum_od: string, datum_do: string, napomena: string}
     */
    public static function normalizeGarancijaRow(mixed $row): array
    {
        $row = is_array($row) ? $row : [];

        return [
            'tip' => trim((string) ($row['tip'] ?? '')),
            'instrument' => trim((string) ($row['instrument'] ?? '')),
            'vrednost' => trim((string) ($row['vrednost'] ?? '')),
            'datum_od' => self::normalizeDate($row['datum_od'] ?? ''),
            'datum_do' => self::normalizeDate($row['datum_do'] ?? ''),
            'napomena' => trim((string) ($row['napomena'] ?? '')),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{tip: string, instrument: string, vrednost: string, datum_od: string, datum_do: string, napomena: string}>
     */
    public static function filterGarancijeForSave(array $rows): array
    {
        $normalized = array_map([self::class, 'normalizeGarancijaRow'], $rows);

        return array_values(array_filter($normalized, function (array $row): bool {
            return $row['tip'] !== ''
                || $row['instrument'] !== ''
                || $row['vrednost'] !== ''
                || $row['datum_od'] !== ''
                || $row['datum_do'] !== ''
                || $row['napomena'] !== '';
        }));
    }

    /**
     * @return array<string, string|null>
     */
    private static function defaultsFromSources(Project $project, ?UgovorInvestitor $ugovor): array
    {
        $broj = trim((string) ($project->zavodni_broj ?? ''));
        if ($broj === '' && $ugovor) {
            $broj = 'UI-'.$ugovor->id;
        }

        $datumPotpisivanja = $ugovor?->pocetak?->format('Y-m-d');

        $ukupnaVrednost = '';
        if ($ugovor && $ugovor->vrednost_ugovora !== null) {
            $ukupnaVrednost = number_format((float) $ugovor->vrednost_ugovora, 2, ',', '.')
                .' '.($ugovor->valuta ?? 'RSD');
        }

        $avans = '';
        if ($ugovor && $ugovor->avans !== null && $ugovor->avans !== '') {
            $avans = (int) $ugovor->avans.'%';
        }

        $rok = '';
        if ($ugovor?->pocetak && $ugovor->kraj) {
            $rok = $ugovor->pocetak->format('d.m.Y').' – '.$ugovor->kraj->format('d.m.Y');
        }
        if ($ugovor && $ugovor->dana_od_datuma_prometa !== null) {
            $rokDana = 'Rok plaćanja: '.$ugovor->dana_od_datuma_prometa.' dana od datuma prometa';
            $rok = $rok !== '' ? $rok."\n".$rokDana : $rokDana;
        }

        $garancijaZaAvans = '';
        if ($ugovor?->garancija_avans) {
            $garancijaZaAvans = 'Da';
            $instrument = self::instrumentLabel($ugovor);
            if ($instrument !== '') {
                $garancijaZaAvans .= ' ('.$instrument.')';
            }
        }

        return [
            'ud_ugovor_broj' => $broj,
            'ud_datum_potpisivanja' => $datumPotpisivanja,
            'ud_predmet_ugovora' => trim((string) ($ugovor?->predmet_ugovora ?? '')),
            'ud_tip_ugovora' => 'Ugovor sa investitorom',
            'ud_ukupna_vrednost' => $ukupnaVrednost,
            'ud_avans' => $avans,
            'ud_rok' => $rok,
            'ud_garantni_period' => trim((string) ($ugovor?->garantni_rok ?? '')),
            'ud_garancija_za_avans' => $garancijaZaAvans,
        ];
    }

    private static function instrumentLabel(?UgovorInvestitor $ugovor): string
    {
        if (! $ugovor) {
            return '';
        }

        if ($ugovor->bankarska_garancija) {
            return 'Bankarska garancija';
        }
        if ($ugovor->menica) {
            return 'Menična';
        }

        return '';
    }

    /**
     * @return array{tip: string, instrument: string, vrednost: string, datum_od: string, datum_do: string, napomena: string}
     */
    private static function emptyGarancijaRow(): array
    {
        return [
            'tip' => '',
            'instrument' => '',
            'vrednost' => '',
            'datum_od' => '',
            'datum_do' => '',
            'napomena' => '',
        ];
    }

    private static function normalizeDate(mixed $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        try {
            return \Carbon\Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return '';
        }
    }
}
