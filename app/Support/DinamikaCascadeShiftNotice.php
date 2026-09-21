<?php

namespace App\Support;

/**
 * Tekst obaveštenja kad se pomeri stavka dinamike i (opciono) njene zavisne stavke,
 * bez pomeranja ugovorenog roka završetka radova.
 */
final class DinamikaCascadeShiftNotice
{
    /**
     * @param  array{
     *     id?:int,
     *     sifra?:string|null,
     *     opis?:string|null,
     *     plan_ugovaranja_id?:int|null,
     *     realni_pocetak?:mixed,
     *     realni_kraj?:mixed
     * }  $source
     * @param  array<string, mixed>  $delayImpact
     * @return list<array{dinamika_id:?int,sifra:?string,opis:string,izmena:string,plan_ugovaranja_id:?int,gantt_url?:string}>
     */
    public static function izmene(array $source, array $delayImpact): array
    {
        $rows = [];
        $sourceLabel = trim((string) ($delayImpact['source_label'] ?? $source['opis'] ?? ''));
        if ($sourceLabel === '') {
            $sourceLabel = 'Izmenjena stavka';
        }

        $srcParts = [];
        $startDelay = (int) ($delayImpact['start_delay_days'] ?? 0);
        $endDelay = (int) ($delayImpact['end_delay_days'] ?? 0);
        if ($startDelay > 0) {
            $srcParts[] = 'početak +'.$startDelay.'d';
        }
        if ($endDelay > 0) {
            $srcParts[] = 'kraj +'.$endDelay.'d';
        }
        $realStart = self::fmtDate($source['realni_pocetak'] ?? null);
        $realEnd = self::fmtDate($source['realni_kraj'] ?? null);
        if ($realStart !== null) {
            $srcParts[] = 'realni početak '.$realStart;
        }
        if ($realEnd !== null) {
            $srcParts[] = 'realni kraj '.$realEnd;
        }
        if ($srcParts !== []) {
            $rows[] = [
                'dinamika_id' => isset($source['id']) ? (int) $source['id'] : null,
                'sifra' => $source['sifra'] ?? null,
                'opis' => $sourceLabel,
                'plan_ugovaranja_id' => isset($source['plan_ugovaranja_id']) ? (int) $source['plan_ugovaranja_id'] : null,
                'izmena' => 'Pomerena stavka: '.implode(', ', $srcParts),
            ];
        }

        foreach ($delayImpact['affected'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $opis = trim((string) ($row['label'] ?? $row['opis'] ?? ''));
            if ($opis === '') {
                $opis = isset($row['id']) ? ('Stavka #'.$row['id']) : 'Povezana stavka';
            }
            $direct = ! empty($row['direct']) ? 'direktna zavisnost' : 'kaskadno';
            $rows[] = [
                'dinamika_id' => isset($row['id']) ? (int) $row['id'] : null,
                'sifra' => $row['sifra'] ?? null,
                'opis' => $opis,
                'plan_ugovaranja_id' => isset($row['plan_ugovaranja_id']) ? (int) $row['plan_ugovaranja_id'] : null,
                'izmena' => sprintf(
                    'Planirani i realni datumi %s–%s → %s–%s (+%d d, %s)',
                    $row['plan_start'] ?? '—',
                    $row['plan_end'] ?? '—',
                    $row['estimated_start'] ?? '—',
                    $row['estimated_end'] ?? '—',
                    (int) ($row['delay_days'] ?? 0),
                    $direct
                ),
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function withGanttUrls(array $rows, int $projectId): array
    {
        foreach ($rows as &$row) {
            $planId = (int) ($row['plan_ugovaranja_id'] ?? 0);
            $row['gantt_url'] = route('plan-ugovaranja.gantt-view', $projectId)
                .($planId > 0 ? '#gantt-plan-'.$planId : '');
        }
        unset($row);

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $delayImpact
     */
    public static function shouldNotify(array $delayImpact): bool
    {
        if (! empty($delayImpact['affected']) && is_array($delayImpact['affected'])) {
            return true;
        }

        return (int) ($delayImpact['start_delay_days'] ?? 0) > 0
            || (int) ($delayImpact['end_delay_days'] ?? 0) > 0;
    }

    /**
     * @param  array<string, mixed>  $delayImpact
     */
    public static function fingerprint(int $projectId, int $sourceId, array $delayImpact): string
    {
        $parts = [
            'pomereno',
            $projectId,
            $sourceId,
            (int) ($delayImpact['start_delay_days'] ?? 0),
            (int) ($delayImpact['end_delay_days'] ?? 0),
        ];
        foreach ($delayImpact['affected'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $parts[] = ($row['id'] ?? '').':'
                .($row['estimated_start_ymd'] ?? '').':'
                .($row['estimated_end_ymd'] ?? '');
        }

        return implode('|', $parts);
    }

    private static function fmtDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('d.m.Y');
        }
        try {
            return \Carbon\Carbon::parse($value)->format('d.m.Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }
}
