<?php

namespace App\Services\Predmer;

use App\Models\DinamikaIzvodjenja;
use App\Models\Kategorije\GrupaRadova;
use App\Models\ListaPonuda;
use App\Models\PlanUgovaranja;
use App\Models\PredmerPrepareDraft;
use App\Models\PredmerPrepareDraftRow;
use App\Models\Project;
use App\Models\UgovorPodizvodjac;
use App\Support\PredmerPositionKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PredmerPodugovaranjePregledService
{
    /**
     * @return array<string, mixed>
     */
    public function forProject(Project $project): array
    {
        $draft = $this->latestCategorizedDraft($project);
        $positions = $draft ? $this->positions($draft) : [];
        $offers = $this->offers($project);
        $matched = $this->matchThroughDinamika($project, $positions);

        $grupe = $this->grupe($positions, $offers, $matched);
        $sheets = $this->sheets($positions, $offers, $matched, $grupe);

        return [
            'draft' => $draft ? [
                'id' => (int) $draft->id,
                'version' => (int) ($draft->version_no ?? 1),
            ] : null,
            'totals' => [
                'upiti' => (int) ($offers['upiti'] ?? 0),
                'pristigle' => (int) ($offers['pristigle'] ?? 0),
                'pozicije' => count($positions),
                'prepoznato' => count(array_filter($matched)),
                'ugovoreno' => count(array_filter($matched, fn (array $hit) => $hit['ugovoreno'])),
            ],
            'grupe' => $grupe,
            'sheets' => $sheets,
        ];
    }

    private function latestCategorizedDraft(Project $project): ?PredmerPrepareDraft
    {
        if (! Schema::hasTable('predmer_prepare_drafts') || ! Schema::hasTable('predmer_prepare_draft_rows')) {
            return null;
        }

        $id = PredmerPrepareDraftRow::query()
            ->where(function ($query) {
                $query->whereNotNull('grupa_radova_id')
                    ->orWhereNotNull('vrsta_radova_id')
                    ->orWhereNotNull('pozicija_radova_id')
                    ->orWhereNotNull('podpozicija_radova_id');
            })
            ->whereIn('predmer_prepare_draft_id', PredmerPrepareDraft::query()
                ->where('project_id', $project->id)
                ->where('document_type', 'predmer')
                ->select('id'))
            ->max('predmer_prepare_draft_id');

        return $id ? PredmerPrepareDraft::query()->find($id, ['id', 'version_no', 'project_id']) : null;
    }

    /**
     * @return list<array{key: string, sheet: string, grupa_id: int, opis: string}>
     */
    private function positions(PredmerPrepareDraft $draft): array
    {
        $rows = PredmerPrepareDraftRow::query()
            ->where('predmer_prepare_draft_id', $draft->id)
            ->where(function ($query) {
                $query->whereNull('row_type')->orWhere('row_type', 'stavka');
            })
            ->with('source:id,source_sheet')
            ->get(['id', 'predmer_prepare_draft_source_id', 'sifra', 'pozicija_predmera', 'opis_aktivnosti', 'grupa_radova_id']);

        $out = [];
        $seen = [];
        foreach ($rows as $row) {
            $key = PredmerPositionKey::sifraKey($row->sifra)
                ?? PredmerPositionKey::rbKey($row->pozicija_predmera);
            if ($key === null) {
                continue;
            }
            $sheet = trim((string) ($row->source?->source_sheet ?? ''));
            if ($sheet === '') {
                $sheet = 'Bez sheeta';
            }
            $uniq = $sheet.'|'.$key;
            if (isset($seen[$uniq])) {
                continue;
            }
            $seen[$uniq] = true;
            $out[] = [
                'key' => $key,
                'sheet' => $sheet,
                'grupa_id' => (int) ($row->grupa_radova_id ?? 0),
                'opis' => trim((string) ($row->opis_aktivnosti ?? '')),
            ];
        }

        return $out;
    }

    /**
     * @return array{by_grupa: array<int, array{upiti: int, pristigle: int}>}
     */
    private function offers(Project $project): array
    {
        $byGrupa = [];
        $uniqueSent = 0;
        $docSum = 0;
        if (! Schema::hasTable('lista_ponudas')) {
            return ['by_grupa' => $byGrupa, 'upiti' => 0, 'pristigle' => 0];
        }

        $query = ListaPonuda::query();
        if (Schema::hasTable('lista_ponuda_grupe_radova')) {
            $query->with('grupeRadova:id');
        }
        if (Schema::hasTable('ponuda_dokuments')) {
            $query->withCount('documents');
        }
        $tenderId = $project->tender_id;
        $query->where(function ($inner) use ($project, $tenderId) {
            $inner->where('project_id', $project->id);
            if ($tenderId) {
                $inner->orWhere('tender_id', $tenderId);
            }
        });

        foreach ($query->limit(800)->get(['id', 'grupa_radova_id', 'email_sent_at', 'emails_sent_count']) as $lista) {
            $ids = collect([(int) ($lista->grupa_radova_id ?? 0)]);
            if ($lista->relationLoaded('grupeRadova')) {
                $ids = $ids->merge($lista->grupeRadova->pluck('id')->map(fn ($id) => (int) $id));
            }
            $ids = $ids->filter(fn (int $id) => $id > 0)->unique();
            if ($ids->isEmpty()) {
                $ids = collect([0]);
            }
            $sent = $lista->email_sent_at !== null || (int) ($lista->emails_sent_count ?? 0) > 0;
            $docs = (int) ($lista->documents_count ?? 0);
            if ($sent) {
                $uniqueSent++;
            }
            $docSum += $docs;
            foreach ($ids as $grupaId) {
                $slot = $byGrupa[$grupaId] ?? ['upiti' => 0, 'pristigle' => 0];
                if ($sent) {
                    $slot['upiti']++;
                }
                $slot['pristigle'] += $docs;
                $byGrupa[$grupaId] = $slot;
            }
        }

        return ['by_grupa' => $byGrupa, 'upiti' => $uniqueSent, 'pristigle' => $docSum];
    }

    /**
     * Predmer position is tracked when the current dinamika version carries the same
     * sheet and šifra or redni broj. It is contracted when that stavka is linked to a
     * plan that has a subcontractor contract or status ugovoreno.
     *
     * @param  list<array{key: string, sheet: string, grupa_id: int, opis: string}>  $positions
     * @return array<string, array{ugovoreno: bool}>
     */
    private function matchThroughDinamika(Project $project, array $positions): array
    {
        if ($positions === [] || ! Schema::hasTable('dinamika_izvodjenjas')) {
            return [];
        }

        $verzija = (int) (DinamikaIzvodjenja::query()->where('project_id', $project->id)->max('verzija_br') ?? 0);
        if ($verzija <= 0) {
            return [];
        }

        $hasSheet = Schema::hasColumn('dinamika_izvodjenjas', 'predmer_source_sheet');
        $columns = ['id', 'sifra', 'pozicija_predmera', 'plan_ugovaranja_id'];
        if ($hasSheet) {
            $columns[] = 'predmer_source_sheet';
        }

        $bySheet = [];
        $byKey = [];
        $planIdsByDinamika = [];
        $rows = DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->where('verzija_br', $verzija)
            ->get($columns);

        foreach ($rows as $row) {
            $key = PredmerPositionKey::sifraKey($row->sifra)
                ?? PredmerPositionKey::rbKey($row->pozicija_predmera);
            if ($key === null) {
                continue;
            }
            $dinamikaId = (int) $row->id;
            $planId = (int) ($row->plan_ugovaranja_id ?? 0);
            if ($planId > 0) {
                $planIdsByDinamika[$dinamikaId][$planId] = $planId;
            }
            $sheet = $hasSheet ? trim((string) ($row->predmer_source_sheet ?? '')) : '';
            if ($sheet !== '') {
                $bySheet[$sheet.'|'.$key][$dinamikaId] = $dinamikaId;
            } else {
                $byKey[$key][$dinamikaId] = $dinamikaId;
            }
        }

        $dinamikaIds = [];
        foreach ([$bySheet, $byKey] as $index) {
            foreach ($index as $ids) {
                foreach ($ids as $id) {
                    $dinamikaIds[$id] = $id;
                }
            }
        }

        if ($dinamikaIds !== [] && Schema::hasTable('dinamika_plan_links')) {
            $links = DB::table('dinamika_plan_links')
                ->whereIn('dinamika_id', array_values($dinamikaIds))
                ->get(['dinamika_id', 'plan_id']);
            foreach ($links as $link) {
                $planId = (int) ($link->plan_id ?? 0);
                $dinamikaId = (int) ($link->dinamika_id ?? 0);
                if ($planId > 0 && $dinamikaId > 0) {
                    $planIdsByDinamika[$dinamikaId][$planId] = $planId;
                }
            }
        }

        $planIds = [];
        foreach ($planIdsByDinamika as $set) {
            foreach ($set as $planId) {
                $planIds[$planId] = $planId;
            }
        }

        $contractedPlans = [];
        if ($planIds !== [] && Schema::hasTable('ugovor_podizvodjacs')) {
            foreach (UgovorPodizvodjac::query()->whereIn('plan_ugovaranja_id', array_values($planIds))->pluck('plan_ugovaranja_id') as $planId) {
                $contractedPlans[(int) $planId] = true;
            }
        }
        if ($planIds !== [] && Schema::hasTable('plan_ugovaranjas')) {
            foreach (PlanUgovaranja::query()->whereIn('id', array_values($planIds))->where('status', 'ugovoreno')->pluck('id') as $planId) {
                $contractedPlans[(int) $planId] = true;
            }
        }

        $matched = [];
        foreach ($positions as $position) {
            $sheetKey = $position['sheet'].'|'.$position['key'];
            $ids = $bySheet[$sheetKey] ?? $byKey[$position['key']] ?? [];
            if ($ids === []) {
                continue;
            }
            $ugovoreno = false;
            foreach ($ids as $dinamikaId) {
                foreach ($planIdsByDinamika[$dinamikaId] ?? [] as $planId) {
                    if (isset($contractedPlans[$planId])) {
                        $ugovoreno = true;
                        break 2;
                    }
                }
            }
            $matched[$sheetKey] = ['ugovoreno' => $ugovoreno];
        }

        return $matched;
    }

    /**
     * @param  list<array{key: string, sheet: string, grupa_id: int, opis: string}>  $positions
     * @param  array{by_grupa: array<int, array{upiti: int, pristigle: int}>}  $offers
     * @param  array<string, array{ugovoreno: bool}>  $matched
     * @return list<array<string, mixed>>
     */
    private function grupe(array $positions, array $offers, array $matched): array
    {
        $ids = collect(array_keys($offers['by_grupa']))
            ->merge(array_column($positions, 'grupa_id'))
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();
        $names = $ids->isEmpty()
            ? collect()
            : GrupaRadova::query()->whereIn('id', $ids)->get(['id', 'sifra', 'naziv'])->keyBy('id');

        $buckets = [];
        foreach ($offers['by_grupa'] as $grupaId => $counts) {
            $buckets[(int) $grupaId] = [
                'upiti' => (int) $counts['upiti'],
                'pristigle' => (int) $counts['pristigle'],
                'pozicije' => 0,
                'prepoznato' => 0,
                'ugovoreno' => 0,
            ];
        }
        foreach ($positions as $position) {
            $id = (int) $position['grupa_id'];
            $slot = $buckets[$id] ?? ['upiti' => 0, 'pristigle' => 0, 'pozicije' => 0, 'prepoznato' => 0, 'ugovoreno' => 0];
            $slot['pozicije']++;
            $hit = $matched[$position['sheet'].'|'.$position['key']] ?? null;
            if ($hit) {
                $slot['prepoznato']++;
                if ($hit['ugovoreno']) {
                    $slot['ugovoreno']++;
                }
            }
            $buckets[$id] = $slot;
        }

        $rows = [];
        foreach ($buckets as $id => $slot) {
            $grupa = $names->get($id);
            $label = $grupa
                ? trim(($grupa->sifra ? $grupa->sifra.' — ' : '').$grupa->naziv)
                : 'Bez grupe';
            $rows[] = array_merge($slot, ['id' => $id, 'label' => $label]);
        }
        usort($rows, fn (array $a, array $b) => strcasecmp($a['label'], $b['label']));

        return $rows;
    }

    /**
     * @param  list<array{key: string, sheet: string, grupa_id: int, opis: string}>  $positions
     * @param  array{by_grupa: array<int, array{upiti: int, pristigle: int}>}  $offers
     * @param  array<string, array{ugovoreno: bool}>  $matched
     * @param  list<array<string, mixed>>  $grupe
     * @return list<array<string, mixed>>
     */
    private function sheets(array $positions, array $offers, array $matched, array $grupe): array
    {
        $grupaLabel = [];
        foreach ($grupe as $grupa) {
            $grupaLabel[(int) $grupa['id']] = $grupa['label'];
        }
        $buckets = [];
        foreach ($positions as $position) {
            $sheet = $position['sheet'];
            $slot = $buckets[$sheet] ?? [
                'sheet' => $sheet,
                'grupa' => $grupaLabel[$position['grupa_id']] ?? 'Bez grupe',
                'grupa_id' => $position['grupa_id'],
                'pozicije' => 0,
                'prepoznato' => 0,
                'ugovoreno' => 0,
            ];
            $slot['pozicije']++;
            $hit = $matched[$sheet.'|'.$position['key']] ?? null;
            if ($hit) {
                $slot['prepoznato']++;
                if ($hit['ugovoreno']) {
                    $slot['ugovoreno']++;
                }
            }
            $buckets[$sheet] = $slot;
        }
        foreach ($buckets as &$slot) {
            $offer = $offers['by_grupa'][$slot['grupa_id']] ?? ['upiti' => 0, 'pristigle' => 0];
            $slot['upiti'] = (int) $offer['upiti'];
            $slot['pristigle'] = (int) $offer['pristigle'];
        }
        unset($slot);
        $rows = array_values($buckets);
        usort($rows, fn (array $a, array $b) => strcasecmp($a['sheet'], $b['sheet']));

        return $rows;
    }
}
