<?php

namespace App\Services\Dinamika;

use App\Models\DinamikaIzvodjenja;
use App\Models\DinamikaPlanLink;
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
            $usedPrevIds = [];

            $matched = 0;
            $linked = 0;
            $skipped = 0;
            $unmatched = 0;

            foreach ($curr as $row) {
                $prevRow = $this->findPrevious($row, $byId, $indexes, $usedPrevIds);
                if ($prevRow) {
                    $usedPrevIds[(int) $prevRow->id] = true;
                    $matched++;
                    if ($this->copyLinks($row, $prevRow)) {
                        $linked++;
                    } else {
                        $skipped++;
                    }
                    continue;
                }

                // Ista kategorija radova (vrsta/grupa, šifra 1.1.0., naziv) prenosi
                // vezu sa planom i kad stavka ima WBS i kad u kategoriji ima više stavki.
                $byCat = $this->copyLinksBySharedCategory($row, $prevByCategory, $prevLinksByDinamika);
                if ($byCat === 'linked') {
                    $matched++;
                    $linked++;
                    continue;
                }
                if ($byCat === 'skipped') {
                    $matched++;
                    $skipped++;
                    continue;
                }

                $unmatched++;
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
            'kategorije' => $this->uniqueBy($prev, fn ($r) => $this->categoryKey($r)),
            'opis_grupa' => $this->uniqueBy($prev, fn ($r) => $this->opisGrupaKey($r)),
            'opis' => $this->uniqueBy($prev, fn ($r) => $this->opisKey($r)),
        ];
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
                'kategorije' => $this->categoryKey($row),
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

    private function copyLinks(DinamikaIzvodjenja $current, DinamikaIzvodjenja $previous): bool
    {
        $alreadyHasPivot = Schema::hasTable('dinamika_plan_links')
            && DinamikaPlanLink::query()->where('dinamika_id', $current->id)->exists();
        $alreadyHasFk = ! empty($current->plan_ugovaranja_id);
        if ($alreadyHasFk || $alreadyHasPivot) {
            if (Schema::hasColumn('dinamika_izvodjenjas', 'copied_from_id') && empty($current->copied_from_id)) {
                $current->copied_from_id = $previous->id;
                $current->save();
            }

            return false;
        }

        $changed = false;

        if (Schema::hasColumn('dinamika_izvodjenjas', 'copied_from_id') && empty($current->copied_from_id)) {
            $current->copied_from_id = $previous->id;
            $changed = true;
        }
        if (empty($current->plan_ugovaranja_id) && ! empty($previous->plan_ugovaranja_id)) {
            $current->plan_ugovaranja_id = $previous->plan_ugovaranja_id;
            $changed = true;
        } elseif (empty($current->plan_ugovaranja_id) && Schema::hasTable('dinamika_plan_links')) {
            $fromPivot = (int) (DinamikaPlanLink::query()->where('dinamika_id', $previous->id)->value('plan_id') ?: 0);
            if ($fromPivot > 0) {
                $current->plan_ugovaranja_id = $fromPivot;
                $changed = true;
            }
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

        $copiedPivot = $this->copyPivotLinks($current, $previous);

        return $changed || $copiedPivot;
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
     * Copy the plan assignment shared by previous items in the same kategorija
     * (vrsta/grupa, šifra 1.1.0., naziv), even when WBS exists and there are many rows.
     *
     * @param  array<string, list<DinamikaIzvodjenja>>  $prevByCategory
     * @param  array<int, list<DinamikaPlanLink>>  $prevLinksByDinamika
     * @return 'linked'|'skipped'|'none'
     */
    private function copyLinksBySharedCategory(
        DinamikaIzvodjenja $current,
        array $prevByCategory,
        array $prevLinksByDinamika
    ): string {
        $alreadyHasPivot = Schema::hasTable('dinamika_plan_links')
            && DinamikaPlanLink::query()->where('dinamika_id', $current->id)->exists();
        $alreadyHasFk = ! empty($current->plan_ugovaranja_id);
        if ($alreadyHasFk || $alreadyHasPivot) {
            return 'skipped';
        }

        $donors = $this->donorsForSharedCategory($current, $prevByCategory, $prevLinksByDinamika);
        if ($donors === []) {
            return 'none';
        }
        $first = $donors[0];
        $changed = false;

        if (empty($current->plan_ugovaranja_id)) {
            $fk = (int) ($first->plan_ugovaranja_id ?? 0);
            if ($fk <= 0) {
                $ids = $this->planIdsOf($first, $prevLinksByDinamika[(int) $first->id] ?? []);
                $fk = (int) ($ids[0] ?? 0);
            }
            if ($fk > 0) {
                $current->plan_ugovaranja_id = $fk;
                $changed = true;
            }
        }
        if (Schema::hasColumn('dinamika_izvodjenjas', 'odobrena_lista_ponuda_id')
            && empty($current->odobrena_lista_ponuda_id)
        ) {
            foreach ($donors as $donor) {
                if (! empty($donor->odobrena_lista_ponuda_id)) {
                    $current->odobrena_lista_ponuda_id = $donor->odobrena_lista_ponuda_id;
                    $changed = true;
                    break;
                }
            }
        }
        if ($changed) {
            $current->save();
        }

        $copiedPivot = false;
        foreach ($donors as $donor) {
            if ($this->copyPivotLinks($current, $donor)) {
                $copiedPivot = true;
            }
        }

        return ($changed || $copiedPivot) ? 'linked' : 'none';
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
     * Keys from pozicija/vrsta/grupa IDs, šifra (1.1.0) and naziv (Geodetski radovi).
     *
     * @return list<string>
     */
    public function categoryKeysMostSpecificFirst(DinamikaIzvodjenja $r): array
    {
        $keys = [];
        $push = static function (string $key) use (&$keys): void {
            if ($key === '' || str_ends_with($key, ':')) {
                return;
            }
            if (! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        };

        $pp = (int) ($r->podpozicija_radova_id ?? 0);
        $p = (int) ($r->pozicija_radova_id ?? 0);
        $v = (int) ($r->vrsta_radova_id ?? 0);
        $g = (int) ($r->grupa_radova_id ?? 0);
        if ($pp > 0) {
            $push('id:pp:'.$pp);
        }
        if ($p > 0) {
            $push('id:p:'.$p);
        }
        if ($v > 0) {
            $push('id:v:'.$v);
        }

        $poz = $r->pozicijaRadova;
        if ($poz) {
            $push('code:'.self::normCode($poz->sifra ?? null));
            $push('name:'.self::normText($poz->naziv ?? null));
        }
        $vrsta = $r->vrstaRadova;
        if ($vrsta) {
            $push('code:'.self::normCode($vrsta->sifra ?? null));
            $push('name:'.self::normText($vrsta->naziv ?? null));
        }

        foreach ([$r->sifra ?? null, $r->wbs_kod ?? null, $r->sifra_ugovaranja ?? null] as $rawCode) {
            foreach (self::codePrefixes($rawCode) as $prefix) {
                $push('code:'.$prefix);
            }
        }

        if ($g > 0) {
            $push('id:g:'.$g);
        }
        $grupa = $r->grupaRadova;
        if ($grupa) {
            $push('code:'.self::normCode($grupa->sifra ?? null));
            $push('name:'.self::normText($grupa->naziv ?? null));
        }

        $opis = self::normText($r->opis_radova ?? null);
        if ($opis !== '') {
            $push('name:'.$opis);
        }

        return $keys;
    }

    /**
     * "1.1.0.15" → ["1.1.0.15", "1.1.0"]; "1.1.0" → ["1.1.0"].
     * Parents shorter than 3 segments (e.g. "1.1" / "1") are skipped — too broad.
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
