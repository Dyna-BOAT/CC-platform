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
        if ($brutoEur <= 0) {
            return [];
        }

        if ($situacija) {
            $stavke = $situacija->relationLoaded('rekapitulacijaStavke')
                ? $situacija->rekapitulacijaStavke
                : $situacija->rekapitulacijaStavke()->orderBy('sort_order')->orderBy('id')->get();

            if ($stavke->isNotEmpty()) {
                return self::fromStavke($stavke);
            }
        }

        return ProjectRekapitulacijaDiscipline::resolve(
            $situacija?->project ?? new \App\Models\Project,
            $brutoEur,
            $grupeFallback,
        );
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
