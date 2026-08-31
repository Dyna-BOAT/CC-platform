<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Odstupanje završetka radova od ugovorenog roka (ugovor investitora).
 * Obaveštenje od 10. dana kašnjenja.
 */
final class DinamikaRealizacijaSlip
{
    public const THRESHOLD_DAYS = 10;

    /**
     * @return array{field:string,label:string,days:int,plan:string,real:?string,kind:string}|null
     */
    public static function evaluateContractEnd(
        mixed $ugovoreniKraj,
        mixed $realniKraj,
        mixed $planiraniKraj = null,
        ?Carbon $today = null
    ): ?array {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $contract = self::day($ugovoreniKraj);
        if ($contract === null) {
            return null;
        }

        $real = self::day($realniKraj);
        if ($real !== null) {
            return self::delayAfterContract($contract, $real, 'pomereno');
        }

        $plan = self::day($planiraniKraj);
        if ($plan !== null && $plan->gt($contract)) {
            $fromPlan = self::delayAfterContract($contract, $plan, 'pomereno');
            if ($fromPlan !== null) {
                return $fromPlan;
            }
        }

        if ($contract->gte($today)) {
            return null;
        }
        $days = (int) $contract->diffInDays($today);
        if ($days < self::THRESHOLD_DAYS) {
            return null;
        }

        return [
            'field' => 'kraj',
            'label' => 'završetak radova',
            'days' => $days,
            'plan' => $contract->toDateString(),
            'real' => null,
            'kind' => 'nije_uneto',
        ];
    }

    public static function fingerprint(int $projectId, array $slip): string
    {
        return $projectId.'|ugovoreni_kraj|'.$slip['plan'].'|'.($slip['real'] ?? 'nije_uneto').'|'.$slip['kind'];
    }

    /**
     * @return array{field:string,label:string,days:int,plan:string,real:?string,kind:string}|null
     */
    private static function delayAfterContract(Carbon $contract, Carbon $actual, string $kind): ?array
    {
        if ($actual->lte($contract)) {
            return null;
        }
        $days = (int) $contract->diffInDays($actual);
        if ($days < self::THRESHOLD_DAYS) {
            return null;
        }

        return [
            'field' => 'kraj',
            'label' => 'završetak radova',
            'days' => $days,
            'plan' => $contract->toDateString(),
            'real' => $actual->toDateString(),
            'kind' => $kind,
        ];
    }

    private static function day(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
