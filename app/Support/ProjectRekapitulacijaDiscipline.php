<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Support\Collection;

class ProjectRekapitulacijaDiscipline
{
    /**
     * Ravnomerna podela bruta po grupama radova (fallback kad nema stavki rekapitulacije).
     *
     * @param  Collection<int, \App\Models\Kategorije\GrupaRadova>|null  $grupeFallback
     * @return list<array{rimski: string, naziv: string, iznos_eur: float}>
     */
    public static function resolve(Project $project, float $brutoEur, ?Collection $grupeFallback = null): array
    {
        $brutoEur = round(max(0, $brutoEur), 4);
        if ($brutoEur <= 0) {
            return [];
        }

        $grupe = $grupeFallback ?? collect();
        if ($grupe->isEmpty()) {
            return [[
                'rimski' => RomanNumeral::fromInt(1),
                'naziv' => 'Izvedeni radovi',
                'iznos_eur' => $brutoEur,
            ]];
        }

        $n = $grupe->count();
        $each = round($brutoEur / $n, 4);
        $result = [];
        $assigned = 0.0;

        foreach ($grupe->values() as $index => $grupa) {
            $iznos = $index === $n - 1
                ? round($brutoEur - $assigned, 4)
                : $each;
            $assigned += $iznos;

            $result[] = [
                'rimski' => RomanNumeral::fromInt(count($result) + 1),
                'naziv' => (string) ($grupa->naziv ?? $grupa->sifra ?? 'Grupa radova'),
                'iznos_eur' => $iznos,
            ];
        }

        return $result;
    }
}
