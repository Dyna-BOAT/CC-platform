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
     * Recap iznosi su ukupno izvedeni (kumulativ, F23).
     * Period (F31) = kumulativ − prethodna (F27).
     * Ako je zbir rekapitulacije manji od prethodnog kumulativa, tretiramo ga kao stari period-unos.
     *
     * @return array{period: float, kumulativ: float, prethodna: float}
     */
    public static function periodAndKumulativ(float $recapSum, float $prethodnaKumulativ, float $storedPeriod = 0.0): array
    {
        $prethodna = max(0.0, round($prethodnaKumulativ, 4));
        $recapSum = round($recapSum, 4);

        if ($recapSum > 0 && $recapSum + 0.0001 >= $prethodna) {
            $kumulativ = $recapSum;
            $period = round($kumulativ - $prethodna, 4);

            return [
                'period' => $period,
                'kumulativ' => $kumulativ,
                'prethodna' => $prethodna,
            ];
        }

        $period = $storedPeriod > 0
            ? round($storedPeriod, 4)
            : ($recapSum > 0 ? $recapSum : 0.0);

        return [
            'period' => $period,
            'kumulativ' => round($prethodna + $period, 4),
            'prethodna' => $prethodna,
        ];
    }

    public static function recapSum(SituacijaIzlazna $situacija): float
    {
        $situacija->loadMissing('rekapitulacijaStavke');

        return SituacijaRekapitulacijaDiscipline::sumIznos(
            $situacija->rekapitulacijaStavke
                ->map(fn ($st) => ['naziv' => $st->naziv, 'iznos' => (float) $st->iznos])
                ->all()
        );
    }

    public static function storedPeriod(SituacijaIzlazna $situacija): float
    {
        $obr = is_array($situacija->obracun_json) ? $situacija->obracun_json : [];
        if ((float) ($obr['bruto'] ?? 0) > 0) {
            return (float) $obr['bruto'];
        }

        return (float) ($situacija->vrednost ?? 0);
    }

    /**
     * Ukupno na situaciji (F23) — rekapitulacija / sačuvani kumulativ.
     * To se odbija na sledećoj (F27), ne zbir svih ranijih perioda.
     */
    public static function ukupnoNaSituaciji(SituacijaIzlazna $situacija): float
    {
        $recap = self::recapSum($situacija);
        if ($recap > 0) {
            return $recap;
        }

        $obr = is_array($situacija->obracun_json) ? $situacija->obracun_json : [];
        $kumulativ = (float) ($obr['kumulativ'] ?? 0);
        if ($kumulativ > 0) {
            return round($kumulativ, 4);
        }

        $prethodna = (float) ($obr['prethodna'] ?? 0);
        $period = self::storedPeriod($situacija);
        if ($prethodna > 0 || $period > 0) {
            return round($prethodna + $period, 4);
        }

        return 0.0;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, SituacijaIzlazna>|iterable<int, SituacijaIzlazna>  $situacije
     * @return \Illuminate\Support\Collection<int, SituacijaIzlazna>
     */
    public static function sortedPrivremene($situacije, ?int $excludeId = null)
    {
        return collect($situacije)
            ->filter(fn ($s) => (string) ($s->tip ?? '') === 'privremena'
                && ($excludeId === null || (int) $s->id !== (int) $excludeId))
            ->sortBy(function ($s) {
                $d = $s->datum_izdavanja ?? $s->datum ?? $s->created_at;

                return ($d ? $d->format('Y-m-d') : '0000-00-00') . '-' . str_pad((string) $s->id, 8, '0', STR_PAD_LEFT);
            })
            ->values();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, SituacijaIzlazna>  $situacije
     * @return array<int, array{period: float, kumulativ: float, prethodna: float}>
     */
    public static function runningSplits($situacije, ?int $excludeId = null): array
    {
        $privs = self::sortedPrivremene($situacije, $excludeId);

        $prethodnaUkupno = 0.0;
        $out = [];
        foreach ($privs as $s) {
            $ukupno = self::ukupnoNaSituaciji($s);
            $split = self::periodAndKumulativ($ukupno, $prethodnaUkupno, self::storedPeriod($s));
            $out[(int) $s->id] = $split;
            $prethodnaUkupno = $split['kumulativ'];
        }

        return $out;
    }

    /**
     * Novi unos: rekapitulacija / kumulativ je ukupno izvedeni (F23).
     * Stari unos: rekapitulacija ≈ bruto periode — sabiramo periode za F27.
     *
     * @return array{period: float, kumulativ: float, prethodna: float}
     */
    public static function splitFromStored(
        float $storedKumulativ,
        float $recapSum,
        float $storedPeriod,
        float $prethodnaKumulativ,
    ): array {
        // F23 snapshot samo kad je kumulativ jasno veći od period-bruto.
        // Stari unos često ima kumulativ = recap = bruto periode — to se SABIRA za F27.
        if ($storedKumulativ > 0.0001 && $storedPeriod > 0 && $storedKumulativ > $storedPeriod + 0.05) {
            return self::periodAndKumulativ($storedKumulativ, $prethodnaKumulativ);
        }

        if ($recapSum > 0 && $storedPeriod > 0 && $recapSum > $storedPeriod + 0.05) {
            return self::periodAndKumulativ($recapSum, $prethodnaKumulativ);
        }

        $period = $storedPeriod > 0
            ? $storedPeriod
            : ($recapSum > 0 ? $recapSum : $storedKumulativ);

        return [
            'period' => round($period, 4),
            'kumulativ' => round($prethodnaKumulativ + $period, 4),
            'prethodna' => round($prethodnaKumulativ, 4),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, SituacijaIzlazna>  $situacije
     */
    public static function prethodnaKumulativ($situacije, ?int $excludeId = null): float
    {
        $last = self::sortedPrivremene($situacije, $excludeId)->last();
        if (! $last) {
            return 0.0;
        }

        return self::ukupnoNaSituaciji($last);
    }

    /**
     * Bruto pri čuvanju: period F31 = zbir rekapitulacije (kumulativ) − prethodna.
     *
     * @param  array{sum?: float}  $parsed
     */
    public static function brutoFromSaveInput(
        string $tip,
        array $parsed,
        ?float $vrednostPolje,
        float $prethodnaKumulativ = 0.0,
    ): ?float {
        if (self::supportsRekapitulacija($tip)) {
            $sum = (float) ($parsed['sum'] ?? 0);
            if ($sum <= 0) {
                return null;
            }
            $split = self::periodAndKumulativ($sum, $prethodnaKumulativ);

            return $split['period'] > 0 ? $split['period'] : null;
        }

        return ($vrednostPolje !== null && $vrednostPolje > 0) ? $vrednostPolje : null;
    }

    /**
     * Period bruto za obračun/fakturu: sačuvani bruto, ne zbir rekapitulacije (to je kumulativ).
     */
    public static function brutoZaObracun(SituacijaIzlazna $situacija, ?float $rucno = null): ?float
    {
        if ($rucno !== null && $rucno > 0) {
            return $rucno;
        }

        $period = self::storedPeriod($situacija);
        if ($period > 0) {
            return $period;
        }

        $sum = self::recapSum($situacija);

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
