<?php

namespace App\Services\Finance;

use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use App\Models\UgovorPodizvodjac;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Planirani avans po mesecu za Gantt cash flow.
 *
 * Mesec = mesec početka radova iz dinamike (min pocetak_ir poslednje verzije
 * povezanih stavki), pa fallback plan.pocetak_ir, pa ugovor.pocetak.
 * Iznos = vrednost ugovora × avans (%) / 100.
 */
class GanttPlanAvansService
{
    /**
     * @return array{
     *   by_month: array<string, float>,
     *   details_by_month: array<string, list<array<string, mixed>>>
     * }
     */
    public function forProject(Project $project, ?Collection $planIds = null): array
    {
        $byMonth = [];
        $detailsByMonth = [];

        $query = UgovorPodizvodjac::query()
            ->where('avans', true)
            ->with([
                'partner:id,naziv',
                'planUgovaranja:id,project_id,pocetak_ir,sifra_ugovaranja',
            ]);

        if ($planIds !== null) {
            $ids = $planIds->filter()->unique()->values()->all();
            if ($ids === []) {
                return ['by_month' => [], 'details_by_month' => []];
            }
            $query->whereIn('plan_ugovaranja_id', $ids);
        } else {
            $query->whereHas('planUgovaranja', function ($q) use ($project) {
                $q->where('project_id', $project->id);
            });
        }

        $ugovori = $query->get([
            'id',
            'plan_ugovaranja_id',
            'poslovni_partner_id',
            'avans',
            'avans_iznos',
            'vrednost',
            'valuta',
            'pocetak',
        ]);

        if ($ugovori->isEmpty()) {
            return ['by_month' => [], 'details_by_month' => []];
        }

        $dinamikaStarts = $this->dinamikaStartByPlanIds(
            $ugovori->pluck('plan_ugovaranja_id')->filter()->unique()->values()->all()
        );

        foreach ($ugovori as $ug) {
            $amt = $ug->izracunatiAvansIznos();
            if ($amt <= 0) {
                continue;
            }

            $resolved = $this->resolveAvansDate($ug, $dinamikaStarts);
            if ($resolved === null) {
                continue;
            }

            /** @var Carbon $date */
            $date = $resolved['date'];
            $monthKey = $date->format('Y-m');
            $byMonth[$monthKey] = ($byMonth[$monthKey] ?? 0) + $amt;

            $partnerName = trim((string) ($ug->partner?->naziv ?? ''));
            if ($partnerName === '') {
                $partnerName = 'Podizvođač #'.($ug->poslovni_partner_id ?: $ug->id);
            }

            $detailsByMonth[$monthKey][] = [
                'ugovor_id' => $ug->id,
                'partner' => $partnerName,
                'plan_id' => $ug->plan_ugovaranja_id,
                'plan_sifra' => $ug->planUgovaranja?->sifra_ugovaranja,
                'amount' => $amt,
                'procenat' => $ug->avansProcenat(),
                'vrednost_ugovora' => (float) ($ug->vrednost ?? 0),
                'valuta' => (string) ($ug->valuta ?: 'RSD'),
                'date' => $date->toDateString(),
                'date_source' => $resolved['source'],
            ];
        }

        foreach ($detailsByMonth as $k => $rows) {
            usort($rows, fn ($a, $b) => ($b['amount'] <=> $a['amount']) ?: strcmp($a['partner'], $b['partner']));
            $detailsByMonth[$k] = $rows;
        }

        ksort($byMonth);

        return [
            'by_month' => $byMonth,
            'details_by_month' => $detailsByMonth,
        ];
    }

    /**
     * @param  list<int|string>  $planIds
     * @return array<int, string> plan_id => Y-m-d
     */
    private function dinamikaStartByPlanIds(array $planIds): array
    {
        $planIds = array_values(array_unique(array_filter(array_map('intval', $planIds))));
        if ($planIds === []) {
            return [];
        }

        // Poslednja verzija dinamike po plan stavci, pa najraniji početak_ir u toj verziji.
        $maxVerzije = DinamikaIzvodjenja::query()
            ->whereIn('plan_ugovaranja_id', $planIds)
            ->whereNotNull('pocetak_ir')
            ->selectRaw('plan_ugovaranja_id, MAX(verzija_br) as max_verzija')
            ->groupBy('plan_ugovaranja_id')
            ->pluck('max_verzija', 'plan_ugovaranja_id');

        if ($maxVerzije->isEmpty()) {
            return [];
        }

        $out = [];
        $rows = DinamikaIzvodjenja::query()
            ->whereIn('plan_ugovaranja_id', $maxVerzije->keys()->all())
            ->whereNotNull('pocetak_ir')
            ->get(['plan_ugovaranja_id', 'verzija_br', 'pocetak_ir']);

        foreach ($rows as $row) {
            $planId = (int) $row->plan_ugovaranja_id;
            $maxV = $maxVerzije[$planId] ?? null;
            if ($maxV === null || (int) $row->verzija_br !== (int) $maxV) {
                continue;
            }
            $d = Carbon::parse($row->pocetak_ir)->toDateString();
            if (! isset($out[$planId]) || $d < $out[$planId]) {
                $out[$planId] = $d;
            }
        }

        return $out;
    }

    /**
     * @param  array<int, string>  $dinamikaStarts
     * @return array{date: Carbon, source: string}|null
     */
    private function resolveAvansDate(UgovorPodizvodjac $ug, array $dinamikaStarts): ?array
    {
        $planId = (int) ($ug->plan_ugovaranja_id ?? 0);

        if ($planId > 0 && ! empty($dinamikaStarts[$planId])) {
            return [
                'date' => Carbon::parse($dinamikaStarts[$planId])->startOfDay(),
                'source' => 'dinamika',
            ];
        }

        if (! empty($ug->planUgovaranja?->pocetak_ir)) {
            return [
                'date' => Carbon::parse($ug->planUgovaranja->pocetak_ir)->startOfDay(),
                'source' => 'plan',
            ];
        }

        if (! empty($ug->pocetak)) {
            return [
                'date' => Carbon::parse($ug->pocetak)->startOfDay(),
                'source' => 'ugovor',
            ];
        }

        return null;
    }
}
