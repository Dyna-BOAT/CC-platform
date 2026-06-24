<?php

namespace App\Support;

use App\Models\Project;
use App\Models\ProjectRekapitulacijaRed;
use Illuminate\Support\Collection;

class ProjectRekapitulacijaDiscipline
{
    /**
     * @param  Collection<int, \App\Models\Kategorije\GrupaRadova>|null  $grupeFallback
     * @return list<array{rimski: string, naziv: string, iznos_eur: float, procenat: ?float}>
     */
    public static function resolve(Project $project, float $ukupnoEur, ?Collection $grupeFallback = null): array
    {
        $ukupnoEur = round(max(0, $ukupnoEur), 4);
        if ($ukupnoEur <= 0) {
            return [];
        }

        $reds = $project->relationLoaded('rekapitulacijaRedovi')
            ? $project->rekapitulacijaRedovi
            : $project->rekapitulacijaRedovi()->orderBy('sort_order')->orderBy('id')->get();

        if ($reds->isEmpty()) {
            return self::fromGrupeRadova($grupeFallback, $ukupnoEur);
        }

        return self::fromSavedRows($reds, $ukupnoEur);
    }

    /**
     * @param  Collection<int, ProjectRekapitulacijaRed>  $reds
     * @return list<array{rimski: string, naziv: string, iznos_eur: float, procenat: ?float}>
     */
    private static function fromSavedRows(Collection $reds, float $ukupnoEur): array
    {
        $rows = $reds->values();
        $count = $rows->count();
        $explicitSum = 0.0;
        $withoutProc = 0;

        foreach ($rows as $red) {
            $p = $red->procenat !== null ? (float) $red->procenat : null;
            if ($p !== null && $p > 0) {
                $explicitSum += $p;
            } else {
                $withoutProc++;
            }
        }

        $remaining = max(0.0, 100.0 - $explicitSum);
        $defaultProc = $withoutProc > 0 ? round($remaining / $withoutProc, 4) : 0.0;

        $result = [];
        $sumIznos = 0.0;

        foreach ($rows as $index => $red) {
            $proc = $red->procenat !== null && (float) $red->procenat > 0
                ? (float) $red->procenat
                : $defaultProc;

            $isLast = $index === $count - 1;
            $iznos = $isLast
                ? round($ukupnoEur - $sumIznos, 4)
                : round($ukupnoEur * $proc / 100, 4);
            $sumIznos += $iznos;

            $result[] = [
                'rimski' => RomanNumeral::fromInt($index + 1),
                'naziv' => trim((string) $red->naziv),
                'iznos_eur' => $iznos,
                'procenat' => round($proc, 2),
            ];
        }

        return $result;
    }

    /**
     * @param  Collection<int, \App\Models\Kategorije\GrupaRadova>|null  $grupe
     * @return list<array{rimski: string, naziv: string, iznos_eur: float, procenat: ?float}>
     */
    private static function fromGrupeRadova(?Collection $grupe, float $ukupnoEur): array
    {
        if (! $grupe || $grupe->isEmpty()) {
            return [[
                'rimski' => 'I',
                'naziv' => 'UKUPNO RADOVI',
                'iznos_eur' => round($ukupnoEur, 4),
                'procenat' => 100.0,
            ]];
        }

        $count = $grupe->count();
        $poGrupi = round($ukupnoEur / $count, 4);
        $procPoGrupi = round(100 / $count, 2);
        $rows = [];
        $sum = 0.0;
        $i = 0;

        foreach ($grupe as $grupa) {
            $i++;
            $iznos = $i === $count ? round($ukupnoEur - $sum, 4) : $poGrupi;
            $sum += $iznos;
            $rows[] = [
                'rimski' => RomanNumeral::fromInt($i),
                'naziv' => (string) ($grupa->naziv ?? $grupa->sifra ?? 'Grupa'),
                'iznos_eur' => $iznos,
                'procenat' => $procPoGrupi,
            ];
        }

        return $rows;
    }
}
