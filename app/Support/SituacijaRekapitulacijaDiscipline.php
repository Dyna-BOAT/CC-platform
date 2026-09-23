<?php

namespace App\Support;

use App\Models\SituacijaIzlazna;
use App\Models\SituacijaIzlaznaRekapitulacijaStavka;
use Illuminate\Support\Collection;

class SituacijaRekapitulacijaDiscipline
{
    /**
     * @param  Collection<int, \App\Models\Kategorije\GrupaRadova>|null  $grupeFallback
     * @return list<array{rimski: string, naziv: string, iznos_eur: float}>
     */
    public static function resolveForSituacija(
        ?SituacijaIzlazna $situacija,
        float $brutoEur,
        ?Collection $grupeFallback = null,
    ): array {
        $brutoEur = round(max(0, $brutoEur), 4);
        if ($brutoEur <= 0 && $situacija) {
            $situacija->loadMissing('rekapitulacijaStavke');
            $brutoEur = round(max(0, (float) (SituacijaRekapitulacijaStavkeSync::brutoZaObracun($situacija) ?? 0)), 4);
        }
        if ($brutoEur <= 0) {
            return [];
        }

        $project = $situacija?->project;
        if ($project) {
            $project->loadMissing('rekapitulacijaRedovi');
            if ($project->rekapitulacijaRedovi->isNotEmpty()) {
                $situacija?->loadMissing('rekapitulacijaStavke');
                $iznosByNaziv = [];
                foreach ($situacija?->rekapitulacijaStavke ?? [] as $stavka) {
                    $key = ProjectRekapitulacijaStavkeSync::nazivKey($stavka->naziv);
                    if ($key !== '') {
                        $iznosByNaziv[$key] = (float) $stavka->iznos;
                    }
                }

                $result = [];
                $sumIznos = round(array_sum($iznosByNaziv), 4);

                foreach ($project->rekapitulacijaRedovi as $red) {
                    $naziv = trim((string) $red->naziv);
                    if ($naziv === '') {
                        continue;
                    }

                    $key = ProjectRekapitulacijaStavkeSync::nazivKey($naziv);
                    $iznos = $iznosByNaziv[$key] ?? 0.0;
                    if ($iznos <= 0 && $sumIznos <= 0) {
                        $iznos = round($brutoEur / max(1, $project->rekapitulacijaRedovi->count()), 4);
                    }

                    $result[] = [
                        'rimski' => RomanNumeral::fromInt(count($result) + 1),
                        'naziv' => $naziv,
                        'iznos_eur' => round($iznos, 4),
                    ];
                }

                if ($result !== []) {
                    return self::allocateToBruto($result, $brutoEur);
                }
            }
        }

        if ($situacija) {
            $stavke = $situacija->relationLoaded('rekapitulacijaStavke')
                ? $situacija->rekapitulacijaStavke
                : $situacija->rekapitulacijaStavke()->orderBy('sort_order')->orderBy('id')->get();

            if ($stavke->isNotEmpty()) {
                return self::allocateToBruto(self::fromStavke($stavke), $brutoEur);
            }
        }

        return self::allocateToBruto(
            ProjectRekapitulacijaDiscipline::resolve(
                $project ?? new \App\Models\Project,
                $brutoEur,
                $grupeFallback,
            ),
            $brutoEur,
        );
    }

    /**
     * Kumulativ izvedenih radova do tekuće privremene: zbir stavki rekapitulacije
     * svih privremenih (SUM = ukupno izvedeni radovi).
     *
     * @param  Collection<int, SituacijaIzlazna>  $privremene
     * @param  Collection<int, \App\Models\Kategorije\GrupaRadova>|null  $grupeFallback
     * @return list<array{rimski: string, naziv: string, iznos_eur: float}>
     */
    public static function resolveCumulative(
        Collection $privremene,
        float $kumulativEur,
        ?Collection $grupeFallback = null,
    ): array {
        $kumulativEur = round(max(0, $kumulativEur), 4);
        if ($kumulativEur <= 0) {
            return [];
        }

        $byNaziv = [];
        $last = null;
        foreach ($privremene as $situacija) {
            $last = $situacija;
            $situacija->loadMissing('rekapitulacijaStavke');
            foreach ($situacija->rekapitulacijaStavke as $stavka) {
                $naziv = trim((string) $stavka->naziv);
                if ($naziv === '') {
                    continue;
                }
                $key = ProjectRekapitulacijaStavkeSync::nazivKey($naziv);
                if ($key === '') {
                    continue;
                }
                if (! isset($byNaziv[$key])) {
                    $byNaziv[$key] = ['naziv' => $naziv, 'iznos_eur' => 0.0];
                }
                $byNaziv[$key]['iznos_eur'] += (float) $stavka->iznos;
            }
        }

        $rows = [];
        foreach ($byNaziv as $row) {
            $rows[] = [
                'rimski' => RomanNumeral::fromInt(count($rows) + 1),
                'naziv' => $row['naziv'],
                'iznos_eur' => round($row['iznos_eur'], 4),
            ];
        }

        if ($rows !== []) {
            return self::allocateToBruto($rows, $kumulativEur);
        }

        return self::resolveForSituacija($last, $kumulativEur, $grupeFallback);
    }

    /**
     * F kolona rekapitulacije mora da sabere tačno na bruto situacije (EUR),
     * inače formule F31→F51 i list situacije daju pogrešan iznos za uplatu.
     *
     * @param  list<array{rimski?: string, naziv?: string, iznos_eur?: float}>  $rows
     * @return list<array{rimski: string, naziv: string, iznos_eur: float}>
     */
    public static function allocateToBruto(array $rows, float $brutoEur): array
    {
        $brutoEur = round(max(0, $brutoEur), 4);
        if ($brutoEur <= 0) {
            return [];
        }

        $normalized = [];
        foreach ($rows as $row) {
            $naziv = trim((string) ($row['naziv'] ?? ''));
            if ($naziv === '') {
                continue;
            }
            $normalized[] = [
                'rimski' => (string) ($row['rimski'] ?? RomanNumeral::fromInt(count($normalized) + 1)),
                'naziv' => $naziv,
                'iznos_eur' => round((float) ($row['iznos_eur'] ?? 0), 4),
            ];
        }

        if ($normalized === []) {
            return [[
                'rimski' => RomanNumeral::fromInt(1),
                'naziv' => 'Izvedeni radovi',
                'iznos_eur' => $brutoEur,
            ]];
        }

        $n = count($normalized);
        $sum = round(array_sum(array_column($normalized, 'iznos_eur')), 4);

        $result = [];
        $assigned = 0.0;

        if ($sum <= 0) {
            $each = round($brutoEur / $n, 4);
            foreach ($normalized as $index => $row) {
                $iznos = $index === $n - 1
                    ? round($brutoEur - $assigned, 4)
                    : $each;
                $assigned += $iznos;
                $row['iznos_eur'] = $iznos;
                $result[] = $row;
            }

            return $result;
        }

        $remainderIndex = $n - 1;
        foreach ($normalized as $index => $row) {
            if ($row['iznos_eur'] > 0) {
                $remainderIndex = $index;
            }
        }

        foreach ($normalized as $index => $row) {
            if ($index === $remainderIndex) {
                continue;
            }
            $iznos = round($row['iznos_eur'] / $sum * $brutoEur, 4);
            $normalized[$index]['iznos_eur'] = $iznos;
            $assigned += $iznos;
        }
        $normalized[$remainderIndex]['iznos_eur'] = round($brutoEur - $assigned, 4);

        return array_values($normalized);
    }

    /**
     * @param  Collection<int, SituacijaIzlaznaRekapitulacijaStavka>  $stavke
     * @return list<array{rimski: string, naziv: string, iznos_eur: float}>
     */
    public static function fromStavke(Collection $stavke): array
    {
        $rows = $stavke->values();
        $result = [];

        foreach ($rows as $index => $stavka) {
            $naziv = trim((string) $stavka->naziv);
            if ($naziv === '') {
                continue;
            }

            $result[] = [
                'rimski' => RomanNumeral::fromInt(count($result) + 1),
                'naziv' => $naziv,
                'iznos_eur' => round((float) $stavka->iznos, 4),
            ];
        }

        return $result;
    }

    /**
     * @param  array<int, array{naziv?: string, iznos?: mixed}>  $input
     * @return list<array{naziv: string, iznos: float}>
     */
    public static function normalizeInput(array $input): array
    {
        $rows = [];
        foreach (array_values($input) as $row) {
            $naziv = trim((string) ($row['naziv'] ?? ''));
            if ($naziv === '') {
                continue;
            }
            $iznos = SituacijaObracunHelper::parseVrednostInput($row['iznos'] ?? null) ?? 0.0;
            $rows[] = [
                'naziv' => $naziv,
                'iznos' => round(max(0, (float) $iznos), 4),
            ];
        }

        return $rows;
    }

    /** @param  list<array{naziv: string, iznos: float}>  $rows */
    public static function sumIznos(array $rows): float
    {
        return round(array_sum(array_column($rows, 'iznos')), 4);
    }
}
