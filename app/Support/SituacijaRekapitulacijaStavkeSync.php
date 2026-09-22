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
     * Čuvanje samo stavki rekapitulacije — bruto/obračun kasnije pri generisanju dokumenta.
     */
    public static function shouldDeferObracun(
        ?string $tip,
        array $parsed,
        ?float $brutoRucno,
        ?float $procenat,
    ): bool {
        if (! self::supportsRekapitulacija($tip)) {
            return false;
        }

        if ($brutoRucno !== null && $brutoRucno > 0) {
            return false;
        }

        if ($procenat !== null && $procenat > 0) {
            return false;
        }

        return ((float) ($parsed['sum'] ?? 0)) > 0;
    }

    /**
     * Bruto za obračun: ručni unos → sačuvana vrednost → zbir stavki rekapitulacije.
     */
    public static function brutoZaObracun(SituacijaIzlazna $situacija, ?float $rucno = null): ?float
    {
        if ($rucno !== null && $rucno > 0) {
            return $rucno;
        }

        if ($situacija->vrednost !== null && (float) $situacija->vrednost > 0) {
            return (float) $situacija->vrednost;
        }

        $situacija->loadMissing('rekapitulacijaStavke');
        $sum = SituacijaRekapitulacijaDiscipline::sumIznos(
            $situacija->rekapitulacijaStavke
                ->map(fn ($st) => ['naziv' => $st->naziv, 'iznos' => (float) $st->iznos])
                ->all()
        );

        return $sum > 0 ? $sum : null;
    }

    /**
     * @param  list<array{naziv: string, iznos: float}>  $rows
     */
    public static function persist(SituacijaIzlazna $situacija, array $rows, ?string $izvor = null): void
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

            if ($izvor !== null) {
                $situacija->vrednost_izvor = $izvor;
            }

            $situacija->save();
        });
    }

    /**
     * @deprecated Koristiti brutoZaObracun pri generisanju dokumenta.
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
