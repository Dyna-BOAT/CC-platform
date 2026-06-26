<?php

namespace App\Support;

use App\Models\SituacijaIzlazna;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SituacijaRekapitulacijaStavkeSync
{
    /**
     * @return array{rows: list<array{naziv: string, iznos: float}>, sum: float, izvor: string}
     */
    public static function parseRequest(Request $request): array
    {
        $izvor = (string) $request->input('vrednost_izvor', 'rucno');
        if (! in_array($izvor, ['rekapitulacija', 'rucno'], true)) {
            $izvor = 'rucno';
        }

        $rows = SituacijaRekapitulacijaDiscipline::normalizeInput(
            (array) $request->input('rekapitulacija_stavke', [])
        );

        return [
            'rows' => $rows,
            'sum' => SituacijaRekapitulacijaDiscipline::sumIznos($rows),
            'izvor' => $izvor,
        ];
    }

    public static function supportsRekapitulacija(?string $tip): bool
    {
        return in_array((string) $tip, ['privremena', 'konacna'], true);
    }

    /**
     * @param  list<array{naziv: string, iznos: float}>  $rows
     */
    public static function persist(SituacijaIzlazna $situacija, array $rows, string $izvor): void
    {
        if (! self::supportsRekapitulacija($situacija->tip)) {
            $situacija->rekapitulacijaStavke()->delete();
            $situacija->vrednost_izvor = null;
            $situacija->save();

            return;
        }

        DB::transaction(function () use ($situacija, $rows, $izvor): void {
            $situacija->rekapitulacijaStavke()->delete();

            foreach ($rows as $index => $row) {
                $situacija->rekapitulacijaStavke()->create([
                    'sort_order' => $index,
                    'naziv' => $row['naziv'],
                    'iznos' => $row['iznos'],
                ]);
            }

            $situacija->vrednost_izvor = $izvor;
            $situacija->save();
        });
    }

    /**
     * Ako je izvor rekapitulacija i ima stavke, vraća zbir; inače null (koristi ručni unos).
     */
    public static function brutoFromRekapitulacija(array $parsed): ?float
    {
        if (($parsed['izvor'] ?? '') !== 'rekapitulacija') {
            return null;
        }

        $sum = (float) ($parsed['sum'] ?? 0);

        return $sum > 0 ? $sum : null;
    }
}
