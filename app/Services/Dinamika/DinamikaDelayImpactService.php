<?php

namespace App\Services\Dinamika;

use App\Models\DinamikaIzvodjenja;
use App\Models\DinamikaZavisnost;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class DinamikaDelayImpactService
{
    /**
     * @return array{
     *     delayed: bool,
     *     start_delay_days: int,
     *     end_delay_days: int,
     *     source_label: string,
     *     affected: list<array<string, mixed>>
     * }
     */
    public function preview(DinamikaIzvodjenja $source, ?string $realStart, ?string $realEnd): array
    {
        $items = DinamikaIzvodjenja::query()
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
            ->where('project_id', $source->project_id)
            ->where('verzija_br', $source->verzija_br)
            ->get();

        $nodes = [];
        foreach ($items as $item) {
            $nodes[(int) $item->id] = [
                'id' => (int) $item->id,
                'msp_id' => (int) ($item->msp_id ?? 0),
                'sifra' => (string) ($item->sifra ?? ''),
                'opis' => trim((string) ($item->opis_radova ?? '')),
                'kategorija' => trim(implode(' / ', array_filter([
                    $item->grupaRadova->naziv ?? null,
                    $item->vrstaRadova->naziv ?? null,
                    $item->pozicijaRadova->naziv ?? null,
                ]))),
                'pocetak_ir' => $this->dateString($item->pocetak_ir),
                'kraj_ir' => $this->dateString($item->kraj_ir),
                'realni_pocetak' => $this->dateString($item->realni_pocetak),
                'realni_kraj' => $this->dateString($item->realni_kraj),
                'plan_ugovaranja_id' => (int) ($item->plan_ugovaranja_id ?? 0) ?: null,
            ];
        }

        $computed = self::compute(
            $nodes,
            $this->edgesForItems($items),
            (int) $source->id,
            $realStart,
            $realEnd
        );

        $computed['source_label'] = $this->itemLabel($nodes[(int) $source->id] ?? [
            'msp_id' => (int) ($source->msp_id ?? 0),
            'sifra' => (string) ($source->sifra ?? ''),
            'opis' => trim((string) ($source->opis_radova ?? '')),
        ]);

        return $computed;
    }

    /**
     * @param  array<int, array<string, mixed>>  $nodes
     * @param  list<array{from: int, to: int, type: string, lag_days: int}>  $edges
     * @return array{delayed: bool, start_delay_days: int, end_delay_days: int, affected: list<array<string, mixed>>}
     */
    public static function compute(array $nodes, array $edges, int $sourceId, ?string $realStart, ?string $realEnd): array
    {
        $empty = [
            'delayed' => false,
            'start_delay_days' => 0,
            'end_delay_days' => 0,
            'affected' => [],
            'latest_end' => null,
        ];
        $src = $nodes[$sourceId] ?? null;
        if (! $src) {
            return $empty;
        }

        $planStart = self::parseDate($src['pocetak_ir'] ?? null);
        $planEnd = self::parseDate($src['kraj_ir'] ?? null);
        $newStart = self::parseDate($realStart) ?? $planStart;
        $newEnd = self::parseDate($realEnd) ?? $planEnd;

        $startDelay = self::delayDays($planStart, self::parseDate($realStart));
        $endDelay = self::delayDays($planEnd, self::parseDate($realEnd));

        if ($startDelay === 0 && $endDelay === 0) {
            return $empty;
        }

        $effStart = $newStart;
        $effEnd = $newEnd;
        if ($startDelay > 0 && $endDelay === 0 && $planStart && $planEnd && $effStart) {
            $duration = (int) $planStart->diffInDays($planEnd);
            $effEnd = $effStart->copy()->addDays($duration);
        }

        $outgoing = [];
        foreach ($edges as $edge) {
            $from = (int) $edge['from'];
            $outgoing[$from][] = $edge;
        }

        $effective = [
            $sourceId => ['start' => $effStart, 'end' => $effEnd],
        ];
        $affected = [];
        $queue = [$sourceId];
        $queued = [$sourceId => true];

        while ($queue !== []) {
            $fromId = array_shift($queue);
            $fromEff = $effective[$fromId] ?? null;
            if (! $fromEff) {
                continue;
            }

            foreach ($outgoing[$fromId] ?? [] as $edge) {
                $toId = (int) $edge['to'];
                $to = $nodes[$toId] ?? null;
                if (! $to || $toId === $sourceId) {
                    continue;
                }

                $impact = self::applyConstraint(
                    $fromEff['start'],
                    $fromEff['end'],
                    self::parseDate($to['pocetak_ir'] ?? null),
                    self::parseDate($to['kraj_ir'] ?? null),
                    strtoupper((string) ($edge['type'] ?? 'FS')),
                    (int) ($edge['lag_days'] ?? 0)
                );
                if ($impact === null) {
                    continue;
                }

                $prev = $affected[$toId] ?? null;
                $prevDelay = (int) ($prev['delay_days'] ?? 0);
                if ($prev && $prevDelay >= $impact['delay_days']) {
                    continue;
                }

                $affected[$toId] = [
                    'id' => $toId,
                    'msp_id' => (int) ($to['msp_id'] ?? 0) ?: null,
                    'sifra' => (string) ($to['sifra'] ?? ''),
                    'opis' => (string) ($to['opis'] ?? ''),
                    'kategorija' => (string) ($to['kategorija'] ?? ''),
                    'label' => self::formatNodeLabel($to),
                    'type' => strtoupper((string) ($edge['type'] ?? 'FS')),
                    'lag_days' => (int) ($edge['lag_days'] ?? 0),
                    'direct' => $fromId === $sourceId,
                    'plan_ugovaranja_id' => (int) ($to['plan_ugovaranja_id'] ?? 0) ?: null,
                    'plan_start' => self::formatDisplay(self::parseDate($to['pocetak_ir'] ?? null)),
                    'plan_end' => self::formatDisplay(self::parseDate($to['kraj_ir'] ?? null)),
                    'estimated_start' => self::formatDisplay($impact['start']),
                    'estimated_end' => self::formatDisplay($impact['end']),
                    'estimated_start_ymd' => $impact['start']?->toDateString(),
                    'estimated_end_ymd' => $impact['end']?->toDateString(),
                    'delay_days' => $impact['delay_days'],
                ];

                $effective[$toId] = [
                    'start' => $impact['start'],
                    'end' => $impact['end'],
                ];
                if (! isset($queued[$toId])) {
                    $queue[] = $toId;
                    $queued[$toId] = true;
                }
            }
        }

        $list = array_values($affected);
        usort($list, function (array $a, array $b) {
            if ((bool) $a['direct'] !== (bool) $b['direct']) {
                return $a['direct'] ? -1 : 1;
            }

            return ((int) ($a['msp_id'] ?? 0)) <=> ((int) ($b['msp_id'] ?? 0));
        });

        $latestEnd = $effEnd;
        foreach ($list as $row) {
            $end = self::parseDate($row['estimated_end_ymd'] ?? null);
            if ($end && ($latestEnd === null || $end->gt($latestEnd))) {
                $latestEnd = $end;
            }
        }

        return [
            'delayed' => true,
            'start_delay_days' => $startDelay,
            'end_delay_days' => $endDelay,
            'affected' => $list,
            'latest_end' => $latestEnd?->toDateString(),
        ];
    }

    /**
     * Pomeri postojeće realne datume za isti broj dana kao planirani pomeraj.
     *
     * @return array{realni_pocetak?: string, realni_kraj?: string}
     */
    public static function shiftExistingRealDates(?string $realStart, ?string $realEnd, int $delayDays): array
    {
        if ($delayDays === 0) {
            return [];
        }
        $out = [];
        $start = self::parseDate($realStart);
        if ($start) {
            $out['realni_pocetak'] = $start->copy()->addDays($delayDays)->toDateString();
        }
        $end = self::parseDate($realEnd);
        if ($end) {
            $out['realni_kraj'] = $end->copy()->addDays($delayDays)->toDateString();
        }

        return $out;
    }

    /**
     * Pomeri planirane i postojeće realne datume naslednih aktivnosti prema proceni iz compute/preview.
     *
     * @param  list<array<string, mixed>>  $affected
     */
    public function applyAffectedPlanDates(array $affected, ?int $userId = null): int
    {
        if ($affected === []) {
            return 0;
        }

        $logger = app(DinamikaStavkaChangeLogger::class);
        $hasPomereno = Schema::hasColumn('dinamika_izvodjenjas', 'pomereno_pocetak_ir');
        $updated = 0;

        foreach ($affected as $row) {
            $id = (int) ($row['id'] ?? 0);
            $newStart = $row['estimated_start_ymd'] ?? null;
            $newEnd = $row['estimated_end_ymd'] ?? null;
            if ($id <= 0 || ! $newStart || ! $newEnd) {
                continue;
            }

            $item = DinamikaIzvodjenja::query()->find($id);
            if (! $item) {
                continue;
            }

            $newDates = [
                'pocetak_ir' => $newStart,
                'kraj_ir' => $newEnd,
            ];
            $realShift = self::shiftExistingRealDates(
                $this->dateString($item->realni_pocetak),
                $this->dateString($item->realni_kraj),
                (int) ($row['delay_days'] ?? 0)
            );
            $newDates = array_merge($newDates, $realShift);

            $before = $logger->captureAttributes($item);
            $shift = $logger->applyDateShiftTracking(
                $item,
                $before,
                $newDates,
                $item->napomene
            );
            if (! $hasPomereno) {
                unset(
                    $shift['pomereno_pocetak_ir'],
                    $shift['pomereno_kraj_ir'],
                    $shift['pomereno_realni_pocetak'],
                    $shift['pomereno_realni_kraj']
                );
            }

            $item->update(array_merge([
                'pocetak_ir' => $newStart,
                'kraj_ir' => $newEnd,
                'updated_by' => $userId,
                'is_changed' => true,
            ], $realShift, $shift));
            $logger->logUpdated($item, $before, $userId);
            $updated++;
        }

        return $updated;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, DinamikaIzvodjenja>  $items
     * @return list<array{from: int, to: int, type: string, lag_days: int}>
     */
    private function edgesForItems($items): array
    {
        $ids = $items->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return [];
        }

        if (Schema::hasTable('dinamika_zavisnosti')) {
            $rows = DinamikaZavisnost::query()
                ->whereIn('from_dinamika_id', $ids)
                ->get();
            if ($rows->isNotEmpty()) {
                $edges = [];
                foreach ($rows as $row) {
                    $edges[] = [
                        'from' => (int) $row->from_dinamika_id,
                        'to' => (int) $row->to_dinamika_id,
                        'type' => strtoupper((string) ($row->type ?: 'FS')),
                        'lag_days' => (int) $row->lag_days,
                    ];
                }

                return $edges;
            }
        }

        $byMsp = [];
        foreach ($items as $item) {
            $msp = (int) ($item->msp_id ?? 0);
            if ($msp > 0 && ! isset($byMsp[$msp])) {
                $byMsp[$msp] = $item;
            }
        }

        $edges = [];
        $seen = [];
        foreach ($items as $item) {
            foreach (DinamikaDependencyParser::parse($item->prethodnici) as $token) {
                $from = $byMsp[$token['msp_id']] ?? null;
                if (! $from || (int) $from->id === (int) $item->id) {
                    continue;
                }
                $key = $from->id.'|'.$item->id.'|'.$token['type'];
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $edges[] = [
                    'from' => (int) $from->id,
                    'to' => (int) $item->id,
                    'type' => $token['type'],
                    'lag_days' => $token['lag_days'],
                ];
            }
            foreach (DinamikaDependencyParser::parse($item->naslednici) as $token) {
                $to = $byMsp[$token['msp_id']] ?? null;
                if (! $to || (int) $to->id === (int) $item->id) {
                    continue;
                }
                $key = $item->id.'|'.$to->id.'|'.$token['type'];
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $edges[] = [
                    'from' => (int) $item->id,
                    'to' => (int) $to->id,
                    'type' => $token['type'],
                    'lag_days' => $token['lag_days'],
                ];
            }
        }

        return $edges;
    }

    /**
     * @return array{start: Carbon, end: Carbon, delay_days: int}|null
     */
    private static function applyConstraint(
        ?Carbon $fromStart,
        ?Carbon $fromEnd,
        ?Carbon $toStart,
        ?Carbon $toEnd,
        string $type,
        int $lagDays
    ): ?array {
        $type = in_array($type, DinamikaDependencyParser::TYPES, true) ? $type : 'FS';
        $duration = ($toStart && $toEnd) ? (int) $toStart->diffInDays($toEnd) : 0;

        $estStart = $toStart?->copy();
        $estEnd = $toEnd?->copy();
        $delay = 0;

        if (in_array($type, ['FS', 'SS'], true)) {
            $anchor = $type === 'FS' ? $fromEnd : $fromStart;
            if (! $anchor || ! $toStart) {
                return null;
            }
            $requiredStart = $anchor->copy()->addDays($lagDays);
            if ($requiredStart->gt($toStart)) {
                $delay = (int) $toStart->diffInDays($requiredStart);
                $estStart = $requiredStart;
                $estEnd = $toEnd ? $requiredStart->copy()->addDays($duration) : $toEnd;
            }
        } else {
            $anchor = $type === 'FF' ? $fromEnd : $fromStart;
            if (! $anchor || ! $toEnd) {
                return null;
            }
            $requiredEnd = $anchor->copy()->addDays($lagDays);
            if ($requiredEnd->gt($toEnd)) {
                $delay = (int) $toEnd->diffInDays($requiredEnd);
                $estEnd = $requiredEnd;
                $estStart = $toStart ? $requiredEnd->copy()->subDays($duration) : $toStart;
            }
        }

        if ($delay <= 0 || ! $estStart || ! $estEnd) {
            return null;
        }

        return [
            'start' => $estStart,
            'end' => $estEnd,
            'delay_days' => $delay,
        ];
    }

    private static function delayDays(?Carbon $planned, ?Carbon $actual): int
    {
        if (! $planned || ! $actual) {
            return 0;
        }
        $planned = $planned->copy()->startOfDay();
        $actual = $actual->copy()->startOfDay();
        if ($actual->lte($planned)) {
            return 0;
        }

        return (int) $planned->diffInDays($actual);
    }

    private static function parseDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof Carbon) {
            return $value->copy()->startOfDay();
        }
        try {
            return Carbon::parse((string) $value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private static function formatDisplay(?Carbon $date): ?string
    {
        return $date ? $date->format('d.m.Y') : null;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private static function formatNodeLabel(array $node): string
    {
        $msp = (int) ($node['msp_id'] ?? 0);
        $sifra = trim((string) ($node['sifra'] ?? ''));
        $opis = trim((string) ($node['opis'] ?? ''));
        $parts = [];
        if ($msp > 0) {
            $parts[] = '#'.$msp;
        }
        if ($sifra !== '') {
            $parts[] = $sifra;
        }
        if ($opis !== '') {
            $parts[] = $opis;
        }

        return $parts !== [] ? implode(' — ', $parts) : ('ID '.(int) ($node['id'] ?? 0));
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function itemLabel(array $node): string
    {
        return self::formatNodeLabel($node);
    }

    private function dateString(mixed $value): ?string
    {
        $date = self::parseDate($value);

        return $date ? $date->format('Y-m-d') : null;
    }
}
