<?php

namespace App\Services\Finance;

use App\Models\DinamikaPlanLink;
use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use App\Models\UgovorPodizvodjac;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class GanttPlanAvansService
{
    /**
     * @param  iterable<int>|null  $onlyPlanIds
     * @return array{
     *   by_month: array<string, float>,
     *   by_month_eur: array<string, float>,
     *   by_month_rsd: array<string, float>,
     *   details_by_month: array<string, list<array<string, mixed>>>,
     *   by_month_by_partner: array<string, array<string, float>>,
     *   totals_by_partner: array<string, float>
     * }
     */
    public function forProject(Project $project, iterable $onlyPlanIds = null): array
    {
        $byMonth = [];
        $byMonthEur = [];
        $byMonthRsd = [];
        $detailsByMonth = [];
        $byMonthByPartner = [];
        $totalsByPartner = [];

        /** @var Collection<int, int> $filteredPlanIds */
        $filteredPlanIds = collect($onlyPlanIds ?? [])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        /** @var Collection<int, UgovorPodizvodjac> $ugovori */
        $ugovori = UgovorPodizvodjac::query()
            ->whereHas('planUgovaranja', function ($q) use ($project, $filteredPlanIds) {
                $q->where('project_id', $project->id);
                if ($filteredPlanIds->isNotEmpty()) {
                    $q->whereIn('id', $filteredPlanIds->all());
                }
            })
            ->with([
                'partner:id,naziv,broj_dana_placanja',
                'planUgovaranja:id,project_id,kooperant,opis,sifra,sifra_ugovaranja,pocetak_ir,vrednost_radova',
                'odobrenaPonudaFile:id,value,currency',
            ])
            ->orderBy('id')
            ->get();

        $planIds = $ugovori->pluck('plan_ugovaranja_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $baseDatesByPlanId = $this->resolveBaseDatesByPlanId($planIds);

        foreach ($ugovori as $ugovor) {
            $amount = round($ugovor->izracunatiAvansIznos(), 2);
            if ($amount <= 0) {
                continue;
            }

            $plan = $ugovor->planUgovaranja;
            $planId = (int) ($ugovor->plan_ugovaranja_id ?? 0);
            [$baseDate, $baseSource] = $this->resolveAvansBaseDate(
                $ugovor,
                $plan,
                $baseDatesByPlanId[$planId] ?? null
            );
            if (! $baseDate) {
                continue;
            }

            $paymentDays = $this->resolvePaymentDays($ugovor);
            $dueDate = $baseDate->copy()->addDays($paymentDays);
            $monthKey = $dueDate->format('Y-m');

            $partnerName = trim((string) ($ugovor->partner?->naziv ?: $plan?->kooperant ?: '—'));
            $partnerKey = mb_strtolower($partnerName);
            $valuta = $ugovor->avansValuta();
            $avansTip = $ugovor->avansTip();

            $row = [
                'ugovor_id' => (int) $ugovor->id,
                'plan_id' => $planId,
                'partner' => $partnerName !== '' ? $partnerName : '—',
                'partner_key' => $partnerKey !== '' ? $partnerKey : '—',
                'opis' => trim((string) ($plan?->opis ?? '')),
                'sifra' => trim((string) ($plan?->sifra_ugovaranja ?: $plan?->sifra ?: '')),
                'valuta' => $valuta,
                'amount' => $amount,
                'avans_tip' => $avansTip,
                'procenat' => round($ugovor->avansProcenat(), 2),
                'date' => $dueDate->format('Y-m-d'),
                'month_key' => $monthKey,
                'base_date' => $baseDate->format('Y-m-d'),
                'date_source' => $baseSource ?: 'ugovor',
                'avans_osnova_datuma' => $ugovor->avansOsnovaDatuma(),
                'payment_days' => $paymentDays,
                'uslovi_placanja' => trim((string) ($ugovor->uslovi_placanja ?? '')),
            ];

            $byMonth[$monthKey] = round(($byMonth[$monthKey] ?? 0) + $amount, 2);
            if (self::isEurValuta($valuta)) {
                $byMonthEur[$monthKey] = round(($byMonthEur[$monthKey] ?? 0) + $amount, 2);
            } else {
                $byMonthRsd[$monthKey] = round(($byMonthRsd[$monthKey] ?? 0) + $amount, 2);
            }
            $detailsByMonth[$monthKey] ??= [];
            $detailsByMonth[$monthKey][] = $row;

            $byMonthByPartner[$partnerKey] ??= [];
            $byMonthByPartner[$partnerKey][$monthKey] = round(($byMonthByPartner[$partnerKey][$monthKey] ?? 0) + $amount, 2);
            $totalsByPartner[$partnerKey] = round(($totalsByPartner[$partnerKey] ?? 0) + $amount, 2);
        }

        foreach ($detailsByMonth as &$rows) {
            usort($rows, function (array $a, array $b): int {
                $dateCmp = strcmp((string) ($a['date'] ?? ''), (string) ($b['date'] ?? ''));
                if ($dateCmp !== 0) {
                    return $dateCmp;
                }

                return strcmp((string) ($a['partner'] ?? ''), (string) ($b['partner'] ?? ''));
            });
        }
        unset($rows);

        ksort($byMonth);
        ksort($byMonthEur);
        ksort($byMonthRsd);
        ksort($detailsByMonth);
        ksort($byMonthByPartner);
        ksort($totalsByPartner);

        return [
            'by_month' => $byMonth,
            'by_month_eur' => $byMonthEur,
            'by_month_rsd' => $byMonthRsd,
            'details_by_month' => $detailsByMonth,
            'by_month_by_partner' => $byMonthByPartner,
            'totals_by_partner' => $totalsByPartner,
        ];
    }

    public static function isEurValuta(?string $valuta): bool
    {
        $c = strtoupper(trim((string) $valuta));

        return in_array($c, ['EUR', '€', 'EVRO', 'EURO'], true);
    }

    /**
     * @param  array{date: Carbon, source: string}|null  $dinamikaInfo
     * @return array{0: ?Carbon, 1: ?string}
     */
    private function resolveAvansBaseDate(
        UgovorPodizvodjac $ugovor,
        mixed $plan,
        ?array $dinamikaInfo
    ): array {
        if ($ugovor->avansOsnovaDatuma() === UgovorPodizvodjac::AVANS_OSNOVA_POTPISIVANJE) {
            if (! empty($ugovor->datum_potpisivanja)) {
                return [Carbon::parse($ugovor->datum_potpisivanja)->startOfDay(), 'potpisivanje'];
            }
            if (! empty($ugovor->pocetak)) {
                return [Carbon::parse($ugovor->pocetak)->startOfDay(), 'ugovor'];
            }

            return [null, null];
        }

        // uvođenje u posao: dinamika → plan → ugovor.pocetak
        $baseDate = $dinamikaInfo['date'] ?? null;
        $baseSource = $dinamikaInfo['source'] ?? null;

        if (! $baseDate && ! empty($plan?->pocetak_ir)) {
            $baseDate = Carbon::parse($plan->pocetak_ir)->startOfDay();
            $baseSource = 'plan';
        }
        if (! $baseDate && ! empty($ugovor->pocetak)) {
            $baseDate = Carbon::parse($ugovor->pocetak)->startOfDay();
            $baseSource = 'ugovor';
        }

        return [$baseDate, $baseSource];
    }

    /**
     * @param  list<int>  $planIds
     * @return array<int, array{date: Carbon, source: string}>
     */
    private function resolveBaseDatesByPlanId(array $planIds): array
    {
        if ($planIds === []) {
            return [];
        }

        $groupedRows = [];

        /** @var Collection<int, DinamikaIzvodjenja> $legacyRows */
        $legacyRows = DinamikaIzvodjenja::query()
            ->whereIn('plan_ugovaranja_id', $planIds)
            ->whereNotNull('pocetak_ir')
            ->get(['plan_ugovaranja_id', 'pocetak_ir', 'verzija_br', 'status_verzije']);

        foreach ($legacyRows as $row) {
            $planId = (int) ($row->plan_ugovaranja_id ?? 0);
            if ($planId <= 0) {
                continue;
            }
            $groupedRows[$planId] ??= [];
            $groupedRows[$planId][] = $row;
        }

        if (Schema::hasTable('dinamika_plan_links')) {
            $links = DinamikaPlanLink::query()
                ->whereIn('plan_id', $planIds)
                ->get(['plan_id', 'dinamika_id']);

            $linkedDinIds = $links->pluck('dinamika_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($linkedDinIds !== []) {
                /** @var Collection<int, DinamikaIzvodjenja> $linkedRows */
                $linkedRows = DinamikaIzvodjenja::query()
                    ->whereIn('id', $linkedDinIds)
                    ->whereNotNull('pocetak_ir')
                    ->get(['id', 'pocetak_ir', 'verzija_br', 'status_verzije']);

                $linkedById = $linkedRows->keyBy(fn ($row) => (int) $row->id);
                foreach ($links as $link) {
                    $planId = (int) ($link->plan_id ?? 0);
                    $dinamikaId = (int) ($link->dinamika_id ?? 0);
                    if ($planId <= 0 || $dinamikaId <= 0) {
                        continue;
                    }

                    $row = $linkedById->get($dinamikaId);
                    if (! $row) {
                        continue;
                    }

                    $groupedRows[$planId] ??= [];
                    $groupedRows[$planId][] = $row;
                }
            }
        }

        $resolved = [];
        foreach ($groupedRows as $planId => $rowsForPlan) {
            $planRows = collect($rowsForPlan);
            $preferred = $planRows->where('status_verzije', 'confirmed');
            if ($preferred->isEmpty()) {
                $preferred = $planRows;
            }

            $targetVersion = (int) $preferred->max('verzija_br');
            $date = $preferred
                ->where('verzija_br', $targetVersion)
                ->pluck('pocetak_ir')
                ->filter()
                ->map(fn ($v) => Carbon::parse($v)->startOfDay())
                ->sort()
                ->first();

            if ($date instanceof Carbon) {
                $resolved[(int) $planId] = [
                    'date' => $date,
                    'source' => 'dinamika',
                ];
            }
        }

        return $resolved;
    }

    private function resolvePaymentDays(UgovorPodizvodjac $ugovor): int
    {
        $fromContract = $this->parsePaymentDays((string) ($ugovor->uslovi_placanja ?? ''));
        if ($fromContract !== null) {
            return $fromContract;
        }

        $fromPartner = $ugovor->partner?->broj_dana_placanja;
        if ($fromPartner !== null && is_numeric($fromPartner)) {
            return max(0, (int) $fromPartner);
        }

        return 0;
    }

    private function parsePaymentDays(string $value): ?int
    {
        $text = trim(mb_strtolower($value));
        if ($text === '') {
            return null;
        }

        if (preg_match_all('/\d{1,3}/u', $text, $matches) && ! empty($matches[0])) {
            return max(0, array_sum(array_map('intval', $matches[0])));
        }

        return null;
    }
}
