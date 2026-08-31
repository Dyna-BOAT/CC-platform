<?php

namespace App\Services\Dinamika;

use App\Models\DinamikaIzvodjenja;
use App\Models\DinamikaPlanLink;
use App\Models\PlanUgovaranja;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Copies plan_ugovaranja_id and dinamika_plan_links from a previous dinamika version
 * onto unmatched rows of a newer version (typical after Excel import of v2).
 */
class DinamikaPlanLinkFromPreviousVersion
{
    /**
     * @return array{matched:int,linked:int,skipped:int,unmatched:int,from:int,to:int}
     */
    public function relink(int $projectId, ?int $toVerzija = null, ?int $fromVerzija = null): array
    {
        $latest = (int) (DinamikaIzvodjenja::query()->where('project_id', $projectId)->max('verzija_br') ?? 0);
        $to = $toVerzija ?: $latest;
        $from = $fromVerzija ?: max(1, $to - 1);

        if ($projectId <= 0 || $to <= 1 || $from < 1 || $from >= $to) {
            return ['matched' => 0, 'linked' => 0, 'skipped' => 0, 'unmatched' => 0, 'from' => $from, 'to' => $to];
        }

        return DB::transaction(function () use ($projectId, $from, $to) {
            $prev = DinamikaIzvodjenja::query()
                ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova'])
                ->where('project_id', $projectId)
                ->where('verzija_br', $from)
                ->get();
            $curr = DinamikaIzvodjenja::query()
                ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova'])
                ->where('project_id', $projectId)
                ->where('verzija_br', $to)
                ->get();

            $byId = $prev->keyBy('id');
            $indexes = $this->buildUniqueIndexes($prev);
            $prevByCategory = $this->groupByCategory($prev);
            $prevLinksByDinamika = $this->linksByDinamikaId($prev);
            $planStavke = PlanUgovaranja::query()
                ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova'])
                ->where('project_id', $projectId)
                ->get();
            $planById = $planStavke->keyBy('id');
            $plansByCategory = $this->groupPlansByCategory($planStavke);
            $usedPrevIds = [];

            $matched = 0;
            $linked = 0;
            $skipped = 0;
            $unmatched = 0;

            foreach ($curr as $row) {
                if ($this->hasPlanAssignment($row) && ! $this->assignmentMatchesLeaf($row, $planById)) {
                    $this->clearPlanAssignment($row);
                }
                $hadPlan = $this->hasPlanAssignment($row);

                $prevRow = $this->findPrevious($row, $byId, $indexes, $usedPrevIds);
                if ($prevRow) {
                    $usedPrevIds[(int) $prevRow->id] = true;
                    $this->copyIdentityFromPrevious($row, $prevRow);
                    $this->copyPlanFromPreviousRow($row, $prevRow, $prevLinksByDinamika);
                    if ($this->hasPlanAssignment($row) && ! $this->assignmentMatchesLeaf($row, $planById)) {
                        $this->clearPlanAssignment($row);
                    }
                }

                if (! $this->hasPlanAssignment($row)) {
                    $this->copyLinksBySharedCategory($row, $prevByCategory, $prevLinksByDinamika);
                }
                if (! $this->hasPlanAssignment($row)) {
                    $this->copyPlanFromMatchingPlanStavka($row, $plansByCategory);
                }
                $this->ensureFkAndPivotBothWays($row);

                if ($this->hasPlanAssignment($row)) {
                    $matched++;
                    if ($hadPlan) {
                        $skipped++;
                    } else {
                        $linked++;
                    }
                } else {
                    $unmatched++;
                }
            }

            return compact('matched', 'linked', 'skipped', 'unmatched') + ['from' => $from, 'to' => $to];
        });
    }

    /**
     * @param  Collection<int, DinamikaIzvodjenja>  $prev
     * @return array<string, array<string, DinamikaIzvodjenja>>
     */
    public function buildUniqueIndexes(Collection $prev): array
    {
        return [
            'msp' => $this->uniqueBy($prev, fn ($r) => $this->mspKey($r)),
            'sifra' => $this->uniqueBy($prev, fn ($r) => $this->sifraKey($r)),
            'wbs' => $this->uniqueBy($prev, fn ($r) => $this->wbsKey($r)),
            'sifra_ug' => $this->uniqueBy($prev, fn ($r) => $this->sifraUgovaranjaKey($r)),
            'kategorije' => $this->uniqueBy($prev, fn ($r) => $this->leafIdKey($r)),
            'opis_grupa' => $this->uniqueBy($prev, fn ($r) => $this->opisGrupaKey($r)),
            'opis' => $this->uniqueBy($prev, fn ($r) => $this->opisKey($r)),
        ];
    }

    public static function leafKind(?int $grupaId, ?int $vrstaId): string
    {
        if ((int) ($vrstaId ?? 0) > 0) {
            return 'vrsta';
        }
        if ((int) ($grupaId ?? 0) > 0) {
            return 'grupa';
        }

        return '';
    }

    public static function normCode(?string $value): string
    {
        $s = str_replace(["\xc2\xa0", "\u{00A0}"], ' ', (string) $value);
        $s = trim(preg_replace('/\s+/', ' ', $s) ?? $s);
        $s = rtrim($s, ". \t\n\r");

        return mb_strtolower($s);
    }

    public static function normText(?string $value): string
    {
        $s = str_replace(["\xc2\xa0", "\u{00A0}"], ' ', (string) $value);
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? $s);

        return mb_strtolower($s);
    }

    public static function categoryKeyFromIds(?int $grupaId, ?int $vrstaId, ?int $pozicijaId, ?int $podpozicijaId): string
    {
        $g = (int) ($grupaId ?? 0);
        if ($g <= 0) {
            return '';
        }

        return 'k:'.$g.'|'
            .(int) ($vrstaId ?? 0).'|'
            .(int) ($pozicijaId ?? 0).'|'
            .(int) ($podpozicijaId ?? 0);
    }

    /**
     * @param  array<int, true>  $usedPrevIds
     * @param  array<string, array<string, DinamikaIzvodjenja>>  $indexes
     */
    private function findPrevious(
        DinamikaIzvodjenja $row,
        Collection $byId,
        array $indexes,
        array $usedPrevIds
    ): ?DinamikaIzvodjenja {
        $copied = (int) ($row->copied_from_id ?? 0);
        if ($copied > 0 && isset($byId[$copied]) && ! isset($usedPrevIds[$copied])) {
            return $byId[$copied];
        }

        // msp_id last: Excel import without column "id" auto-assigns 1..N and that
        // must not override šifra / WBS / opis matches.
        foreach (['sifra', 'wbs', 'sifra_ug', 'kategorije', 'opis_grupa', 'opis', 'msp'] as $idx) {
            $key = match ($idx) {
                'sifra' => $this->sifraKey($row),
                'wbs' => $this->wbsKey($row),
                'sifra_ug' => $this->sifraUgovaranjaKey($row),
                'kategorije' => $this->leafIdKey($row),
                'opis_grupa' => $this->opisGrupaKey($row),
                'opis' => $this->opisKey($row),
                default => $this->mspKey($row),
            };
            if ($key === '') {
                continue;
            }
            $hit = $indexes[$idx][$key] ?? null;
            if ($hit && ! isset($usedPrevIds[(int) $hit->id])) {
                return $hit;
            }
        }

        return null;
    }

    private function copyIdentityFromPrevious(DinamikaIzvodjenja $current, DinamikaIzvodjenja $previous): void
    {
        $changed = false;
        if (Schema::hasColumn('dinamika_izvodjenjas', 'copied_from_id') && empty($current->copied_from_id)) {
            $current->copied_from_id = $previous->id;
            $changed = true;
        }
        if (Schema::hasColumn('dinamika_izvodjenjas', 'odobrena_lista_ponuda_id')
            && empty($current->odobrena_lista_ponuda_id)
            && ! empty($previous->odobrena_lista_ponuda_id)
        ) {
            $current->odobrena_lista_ponuda_id = $previous->odobrena_lista_ponuda_id;
            $changed = true;
        }
        if ($changed) {
            $current->save();
        }
    }

    /**
     * Writes both plan_ugovaranja_id (Gantt / plan.dinamike) and dinamika_plan_links.
     *
     * @param  array<int, list<DinamikaPlanLink>>  $prevLinksByDinamika
     */
    private function copyPlanFromPreviousRow(
        DinamikaIzvodjenja $current,
        DinamikaIzvodjenja $previous,
        array $prevLinksByDinamika
    ): bool {
        $links = $prevLinksByDinamika[(int) $previous->id] ?? [];
        $planIds = $this->planIdsOf($previous, $links);
        if ($planIds === []) {
            return false;
        }
        $tipByPlan = [];
        foreach ($links as $link) {
            $pid = (int) ($link->plan_id ?? 0);
            if ($pid > 0 && ! isset($tipByPlan[$pid])) {
                $tipByPlan[$pid] = $link->tip_angazovanja;
            }
        }
        $ok = false;
        foreach ($planIds as $planId) {
            $tip = $tipByPlan[$planId] ?? ($previous->tip_angazovanja ?: 'rad');
            if ($this->attachToPlan($current, $planId, $tip, $previous->odobrena_lista_ponuda_id)) {
                $ok = true;
            }
        }
        if ($this->copyPivotLinks($current, $previous)) {
            $ok = true;
        }

        return $ok;
    }

    private function attachToPlan(
        DinamikaIzvodjenja $current,
        int $planId,
        ?string $tip = null,
        mixed $odobrenaListaId = null
    ): bool {
        if ($planId <= 0) {
            return false;
        }
        $changed = false;
        if (empty($current->plan_ugovaranja_id)) {
            $current->plan_ugovaranja_id = $planId;
            $changed = true;
        }
        if (Schema::hasColumn('dinamika_izvodjenjas', 'odobrena_lista_ponuda_id')
            && empty($current->odobrena_lista_ponuda_id)
            && ! empty($odobrenaListaId)
        ) {
            $current->odobrena_lista_ponuda_id = $odobrenaListaId;
            $changed = true;
        }
        if ($changed) {
            $current->save();
        }

        return $this->ensurePivot($current, $planId, $tip) || $changed;
    }

    private function ensurePivot(DinamikaIzvodjenja $current, int $planId, ?string $tip = null): bool
    {
        if ($planId <= 0 || ! Schema::hasTable('dinamika_plan_links')) {
            return false;
        }
        $tip = $tip !== null && $tip !== '' ? $tip : 'rad';
        $exists = DinamikaPlanLink::query()
            ->where('dinamika_id', $current->id)
            ->where('plan_id', $planId)
            ->where(function ($q) use ($tip) {
                $q->where('tip_angazovanja', $tip)->orWhereNull('tip_angazovanja');
            })
            ->exists();
        if ($exists) {
            return false;
        }
        DinamikaPlanLink::query()->insert([
            'project_id' => $current->project_id,
            'dinamika_id' => $current->id,
            'plan_id' => $planId,
            'tip_angazovanja' => $tip,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return true;
    }

    /**
     * @param  Collection<int, PlanUgovaranja>  $planById
     */
    private function assignmentMatchesLeaf(DinamikaIzvodjenja $row, Collection $planById): bool
    {
        $itemLeaf = $this->leafIdKey($row);
        if ($itemLeaf === '') {
            return true;
        }
        $planId = (int) ($row->plan_ugovaranja_id ?? 0);
        if ($planId <= 0 && Schema::hasTable('dinamika_plan_links')) {
            $planId = (int) (DinamikaPlanLink::query()->where('dinamika_id', $row->id)->value('plan_id') ?: 0);
        }
        if ($planId <= 0) {
            return false;
        }
        $plan = $planById->get($planId);
        if (! $plan) {
            return true;
        }

        return $itemLeaf === $this->leafIdKey($this->planAsDinamikaProxy($plan));
    }

    private function clearPlanAssignment(DinamikaIzvodjenja $row): void
    {
        $row->plan_ugovaranja_id = null;
        $row->save();
        if (Schema::hasTable('dinamika_plan_links')) {
            DinamikaPlanLink::query()->where('dinamika_id', $row->id)->delete();
        }
    }

    private function hasPlanAssignment(DinamikaIzvodjenja $row): bool
    {
        if (! empty($row->plan_ugovaranja_id)) {
            return true;
        }

        return Schema::hasTable('dinamika_plan_links')
            && DinamikaPlanLink::query()->where('dinamika_id', $row->id)->exists();
    }

    private function ensureFkAndPivotBothWays(DinamikaIzvodjenja $row): void
    {
        if (! empty($row->plan_ugovaranja_id)) {
            $this->ensurePivot($row, (int) $row->plan_ugovaranja_id, $row->tip_angazovanja ?: 'rad');

            return;
        }
        if (! Schema::hasTable('dinamika_plan_links')) {
            return;
        }
        $planId = (int) (DinamikaPlanLink::query()->where('dinamika_id', $row->id)->value('plan_id') ?: 0);
        if ($planId <= 0) {
            return;
        }
        $row->plan_ugovaranja_id = $planId;
        $row->save();
    }

    /**
     * Ako v1 stavke iste kategorije nisu bile vezane, veži na jedinstvenu stavku plana
     * sa istom vrstom/grupom.
     *
     * @param  array<string, list<PlanUgovaranja>>  $plansByCategory
     */
    private function copyPlanFromMatchingPlanStavka(DinamikaIzvodjenja $current, array $plansByCategory): bool
    {
        foreach ($this->categoryKeysMostSpecificFirst($current) as $key) {
            $hits = $plansByCategory[$key] ?? [];
            if ($hits === []) {
                continue;
            }
            $unique = [];
            foreach ($hits as $plan) {
                $unique[(int) $plan->id] = $plan;
            }
            if (count($unique) !== 1) {
                continue;
            }
            $plan = array_values($unique)[0];

            return $this->attachToPlan(
                $current,
                (int) $plan->id,
                $current->tip_angazovanja ?: 'rad',
                $plan->odobrena_lista_ponuda_id ?? null
            );
        }

        return false;
    }

    /**
     * @param  Collection<int, PlanUgovaranja>  $plans
     * @return array<string, list<PlanUgovaranja>>
     */
    private function groupPlansByCategory(Collection $plans): array
    {
        $out = [];
        foreach ($plans as $plan) {
            foreach ($this->planCategoryKeys($plan) as $key) {
                $out[$key][] = $plan;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function planCategoryKeys(PlanUgovaranja $plan): array
    {
        return $this->categoryKeysMostSpecificFirst($this->planAsDinamikaProxy($plan));
    }

    private function planAsDinamikaProxy(PlanUgovaranja $plan): DinamikaIzvodjenja
    {
        $proxy = new DinamikaIzvodjenja([
            'grupa_radova_id' => $plan->grupa_radova_id,
            'vrsta_radova_id' => $plan->vrsta_radova_id,
            'pozicija_radova_id' => $plan->pozicija_radova_id,
            'podpozicija_radova_id' => $plan->podpozicija_radova_id ?? null,
            'sifra' => $plan->sifra,
            'sifra_ugovaranja' => $plan->sifra_ugovaranja,
            'opis_radova' => $plan->opis,
        ]);
        $proxy->setRelation('grupaRadova', $plan->grupaRadova);
        $proxy->setRelation('vrstaRadova', $plan->vrstaRadova);
        $proxy->setRelation('pozicijaRadova', $plan->pozicijaRadova);
        $proxy->setRelation('podpozicijaRadova', $plan->podpozicijaRadova);

        return $proxy;
    }

    private function copyPivotLinks(DinamikaIzvodjenja $current, DinamikaIzvodjenja $previous): bool
    {
        if (! Schema::hasTable('dinamika_plan_links')) {
            return false;
        }

        $existing = DinamikaPlanLink::query()
            ->where('dinamika_id', $current->id)
            ->get(['plan_id', 'tip_angazovanja']);
        $existingKeys = [];
        foreach ($existing as $e) {
            $existingKeys[(int) $e->plan_id.'|'.(string) $e->tip_angazovanja] = true;
        }

        $links = DinamikaPlanLink::query()->where('dinamika_id', $previous->id)->get();
        if ($links->isEmpty()) {
            return false;
        }

        $now = now();
        $rows = [];
        foreach ($links as $link) {
            $key = (int) $link->plan_id.'|'.(string) $link->tip_angazovanja;
            if (isset($existingKeys[$key])) {
                continue;
            }
            $rows[] = [
                'project_id' => $link->project_id ?: $current->project_id,
                'dinamika_id' => $current->id,
                'plan_id' => $link->plan_id,
                'tip_angazovanja' => $link->tip_angazovanja,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $existingKeys[$key] = true;
        }
        if ($rows === []) {
            return false;
        }
        DinamikaPlanLink::insert($rows);

        return true;
    }

    /**
     * Copy the plan assignment shared by previous items in the same kategorija.
     *
     * @param  array<string, list<DinamikaIzvodjenja>>  $prevByCategory
     * @param  array<int, list<DinamikaPlanLink>>  $prevLinksByDinamika
     */
    private function copyLinksBySharedCategory(
        DinamikaIzvodjenja $current,
        array $prevByCategory,
        array $prevLinksByDinamika
    ): bool {
        if (! empty($current->plan_ugovaranja_id) && $this->hasPlanAssignment($current)) {
            return false;
        }

        $donors = $this->donorsForSharedCategory($current, $prevByCategory, $prevLinksByDinamika);
        if ($donors === []) {
            return false;
        }

        $ok = false;
        foreach ($donors as $donor) {
            if ($this->copyPlanFromPreviousRow($current, $donor, $prevLinksByDinamika)) {
                $ok = true;
            }
        }

        return $ok;
    }

    /**
     * Most specific category key that maps to previous items sharing one plan.
     *
     * @param  array<string, list<DinamikaIzvodjenja>>  $prevByCategory
     * @param  array<int, list<DinamikaPlanLink>>  $prevLinksByDinamika
     * @return list<DinamikaIzvodjenja>
     */
    private function donorsForSharedCategory(
        DinamikaIzvodjenja $current,
        array $prevByCategory,
        array $prevLinksByDinamika
    ): array {
        foreach ($this->categoryKeysMostSpecificFirst($current) as $key) {
            $sameCat = $prevByCategory[$key] ?? [];
            if ($sameCat === []) {
                continue;
            }
            $planSets = [];
            foreach ($sameCat as $prevRow) {
                $ids = $this->planIdsOf($prevRow, $prevLinksByDinamika[(int) $prevRow->id] ?? []);
                if ($ids === []) {
                    continue;
                }
                $planSets[implode(',', $ids)][] = $prevRow;
            }
            if ($planSets === []) {
                continue;
            }
            if (count($planSets) !== 1) {
                // Conflict at this level (e.g. two vrste under same grupa) — do not widen.
                return [];
            }

            return array_values($planSets)[0];
        }

        return [];
    }

    /**
     * Samo poslednji nivo kategorije za plan: vrsta ako postoji, inače grupa.
     * Ne ulazi u pozicije i ne penje se na nadređenu grupu.
     *
     * @return list<string>
     */
    public function categoryKeysMostSpecificFirst(DinamikaIzvodjenja $r): array
    {
        $leaf = $this->leafCategory($r);
        if ($leaf === null) {
            return [];
        }
        $keys = ['leaf:'.$leaf['kind'].':'.$leaf['id']];
        if ($leaf['code'] !== '') {
            $keys[] = 'leafcode:'.$leaf['kind'].':'.$leaf['code'];
        }
        if ($leaf['name'] !== '') {
            $keys[] = 'leafname:'.$leaf['kind'].':'.$leaf['name'];
        }

        return $keys;
    }

    private function leafIdKey(DinamikaIzvodjenja $r): string
    {
        $leaf = $this->leafCategory($r);

        return $leaf ? 'leaf:'.$leaf['kind'].':'.$leaf['id'] : '';
    }

    /**
     * Poslednji nivo šifarnika za ugovaranje: vrsta (npr. Geodetski radovi),
     * ili grupa ako vrsta nije popunjena (npr. 1.0.0. Pripremni radovi).
     *
     * @return array{kind:string,id:int,code:string,name:string}|null
     */
    private function leafCategory(DinamikaIzvodjenja $r): ?array
    {
        $v = (int) ($r->vrsta_radova_id ?? 0);
        if ($v > 0) {
            $rel = $r->vrstaRadova;

            return [
                'kind' => 'vrsta',
                'id' => $v,
                'code' => self::normCode($rel?->sifra ?? null),
                'name' => self::normText($rel?->naziv ?? null),
            ];
        }
        $g = (int) ($r->grupa_radova_id ?? 0);
        if ($g > 0) {
            $rel = $r->grupaRadova;

            return [
                'kind' => 'grupa',
                'id' => $g,
                'code' => self::normCode($rel?->sifra ?? null),
                'name' => self::normText($rel?->naziv ?? null),
            ];
        }

        return null;
    }

    /**
     * "1.1.0.15" → ["1.1.0.15", "1.1.0"]; "1.1.0" → ["1.1.0"].
     *
     * @return list<string>
     */
    public static function codePrefixes(?string $code): array
    {
        $code = self::normCode($code);
        if ($code === '') {
            return [];
        }
        $parts = preg_split('/\./', $code, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [$code];
        while (count($parts) > 3) {
            array_pop($parts);
            $out[] = implode('.', $parts);
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  list<DinamikaPlanLink>  $links
     * @return list<int>
     */
    private function planIdsOf(DinamikaIzvodjenja $row, array $links): array
    {
        $ids = [];
        $fk = (int) ($row->plan_ugovaranja_id ?? 0);
        if ($fk > 0) {
            $ids[] = $fk;
        }
        foreach ($links as $link) {
            $pid = (int) ($link->plan_id ?? 0);
            if ($pid > 0) {
                $ids[] = $pid;
            }
        }
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * @param  Collection<int, DinamikaIzvodjenja>  $prev
     * @return array<string, list<DinamikaIzvodjenja>>
     */
    private function groupByCategory(Collection $prev): array
    {
        $out = [];
        foreach ($prev as $row) {
            foreach ($this->categoryKeysMostSpecificFirst($row) as $key) {
                $out[$key][] = $row;
            }
        }

        return $out;
    }

    /**
     * @param  Collection<int, DinamikaIzvodjenja>  $prev
     * @return array<int, list<DinamikaPlanLink>>
     */
    private function linksByDinamikaId(Collection $prev): array
    {
        if ($prev->isEmpty() || ! Schema::hasTable('dinamika_plan_links')) {
            return [];
        }
        $out = [];
        $links = DinamikaPlanLink::query()
            ->whereIn('dinamika_id', $prev->pluck('id')->all())
            ->get();
        foreach ($links as $link) {
            $out[(int) $link->dinamika_id][] = $link;
        }

        return $out;
    }

    private function categoryKey(DinamikaIzvodjenja $r): string
    {
        return self::categoryKeyFromIds(
            isset($r->grupa_radova_id) ? (int) $r->grupa_radova_id : null,
            isset($r->vrsta_radova_id) ? (int) $r->vrsta_radova_id : null,
            isset($r->pozicija_radova_id) ? (int) $r->pozicija_radova_id : null,
            isset($r->podpozicija_radova_id) ? (int) $r->podpozicija_radova_id : null
        );
    }

    /**
     * @param  Collection<int, DinamikaIzvodjenja>  $items
     * @return array<string, DinamikaIzvodjenja>
     */
    private function uniqueBy(Collection $items, callable $keyFn): array
    {
        $buckets = [];
        foreach ($items as $item) {
            $key = (string) $keyFn($item);
            if ($key === '') {
                continue;
            }
            $buckets[$key][] = $item;
        }
        $unique = [];
        foreach ($buckets as $key => $list) {
            if (count($list) === 1) {
                $unique[$key] = $list[0];
            }
        }

        return $unique;
    }

    private function mspKey(DinamikaIzvodjenja $r): string
    {
        $id = (int) ($r->msp_id ?? 0);

        return $id > 0 ? 'm:'.$id : '';
    }

    private function sifraKey(DinamikaIzvodjenja $r): string
    {
        $s = self::normCode($r->sifra ?? null);

        return $s !== '' ? 's:'.$s : '';
    }

    private function wbsKey(DinamikaIzvodjenja $r): string
    {
        $s = self::normCode($r->wbs_kod ?? null);

        return $s !== '' ? 'w:'.$s : '';
    }

    private function sifraUgovaranjaKey(DinamikaIzvodjenja $r): string
    {
        $s = self::normCode($r->sifra_ugovaranja ?? null);

        return $s !== '' ? 'u:'.$s : '';
    }

    private function opisKey(DinamikaIzvodjenja $r): string
    {
        $s = self::normText($r->opis_radova ?? null);

        return $s !== '' ? 'o:'.$s : '';
    }

    private function opisGrupaKey(DinamikaIzvodjenja $r): string
    {
        $opis = self::normText($r->opis_radova ?? null);
        $g = (int) ($r->grupa_radova_id ?? 0);
        if ($opis === '' || $g <= 0) {
            return '';
        }

        return 'og:'.$g.'|'.$opis;
    }
}
