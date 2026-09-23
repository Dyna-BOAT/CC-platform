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
        $rows = SituacijaRekapitulacijaDiscipline::normalizeInput(
            (array) $request->input('rekapitulacija_stavke', [])
        );
        $sum = SituacijaRekapitulacijaDiscipline::sumIznos($rows);

        $izvor = (string) $request->input('vrednost_izvor', '');
        if (! in_array($izvor, ['rekapitulacija', 'rucno'], true)) {
            $izvor = $sum > 0 ? 'rekapitulacija' : 'rucno';
        }

        return [
            'rows' => $rows,
            'sum' => $sum,
            'izvor' => $izvor,
        ];
    }

    public static function supportsRekapitulacija(?string $tip): bool
    {
        return in_array((string) $tip, ['privremena', 'konacna'], true);
    }

    /**
     * Obračun se uvek radi pri čuvanju (zbir rekapitulacije → bruto → za naplatu).
     */
    public static function shouldDeferObracun(
        ?string $tip,
        array $parsed,
        ?float $brutoRucno,
        ?float $procenat,
    ): bool {
        return false;
    }

    /**
     * Bruto pri čuvanju: za privremenu/konačnu uvek zbir rekapitulacije, inače polje vrednost.
     *
     * @param  array{sum?: float}  $parsed
     */
    public static function brutoFromSaveInput(string $tip, array $parsed, ?float $vrednostPolje): ?float
    {
        if (self::supportsRekapitulacija($tip)) {
            $sum = (float) ($parsed['sum'] ?? 0);

            return $sum > 0 ? $sum : null;
        }

        return ($vrednostPolje !== null && $vrednostPolje > 0) ? $vrednostPolje : null;
    }

    /**
     * Bruto za obračun: ručni unos → zbir stavki rekapitulacije → sačuvana vrednost.
     */
    public static function brutoZaObracun(SituacijaIzlazna $situacija, ?float $rucno = null): ?float
    {
        if ($rucno !== null && $rucno > 0) {
            return $rucno;
        }

        $situacija->loadMissing('rekapitulacijaStavke');
        $sum = SituacijaRekapitulacijaDiscipline::sumIznos(
            $situacija->rekapitulacijaStavke
                ->map(fn ($st) => ['naziv' => $st->naziv, 'iznos' => (float) $st->iznos])
                ->all()
        );
        if ($sum > 0) {
            return $sum;
        }

        if ($situacija->vrednost !== null && (float) $situacija->vrednost > 0) {
            return (float) $situacija->vrednost;
        }

        return null;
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
