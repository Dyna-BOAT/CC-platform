<?php

namespace App\Services\Predmer;

use App\Models\Kategorije\GrupaRadova;
use App\Models\ListaPonuda;
use App\Models\PlanUgovaranja;
use App\Models\PredmerPrepareDraft;
use App\Models\PredmerPrepareDraftRow;
use App\Models\Project;
use App\Support\PredmerPositionKey;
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
        $plan = $this->planIndex($project);
        $matched = $this->matchPositions($positions, $plan);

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
     * @return list<array{keys: list<string>, opis: string, grupa_id: int, ugovoreno: bool}>
     */
    private function planIndex(Project $project): array
    {
        if (! Schema::hasTable('plan_ugovaranjas')) {
            return [];
        }

        $items = PlanUgovaranja::query()
            ->where('project_id', $project->id)
            ->withCount('ugovoriPodizvodjaca')
            ->limit(1500)
            ->get(['id', 'sifra', 'opis', 'grupa_radova_id', 'potpisivanje_ugovora']);

        $out = [];
        foreach ($items as $item) {
            $keys = array_values(array_filter([
                PredmerPositionKey::sifraKey($item->sifra),
                PredmerPositionKey::rbKey($item->sifra),
            ]));
            $out[] = [
                'keys' => $keys,
                'opis' => trim((string) ($item->opis ?? '')),
                'grupa_id' => (int) ($item->grupa_radova_id ?? 0),
                'ugovoreno' => (int) ($item->ugovori_podizvodjaca_count ?? 0) > 0 || $item->potpisivanje_ugovora !== null,
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{key: string, sheet: string, grupa_id: int, opis: string}>  $positions
     * @param  list<array{keys: list<string>, opis: string, grupa_id: int, ugovoreno: bool}>  $plan
     * @return array<string, array{ugovoreno: bool}>
     */
    private function matchPositions(array $positions, array $plan): array
    {
        $byKey = [];
        foreach ($plan as $index => $item) {
            foreach ($item['keys'] as $key) {
                $byKey[$key][] = $index;
            }
        }

        $matched = [];
        foreach ($positions as $position) {
            $hit = null;
            foreach ($byKey[$position['key']] ?? [] as $index) {
                $hit = $plan[$index];
                break;
            }
            if ($hit === null && $position['opis'] !== '') {
                $best = 0.0;
                foreach ($plan as $item) {
                    if ($position['grupa_id'] > 0 && $item['grupa_id'] > 0 && $position['grupa_id'] !== $item['grupa_id']) {
                        continue;
                    }
                    $score = PredmerPositionKey::opisSimilarity($position['opis'], $item['opis']);
                    if ($score >= 0.78 && $score > $best) {
                        $best = $score;
                        $hit = $item;
                    }
                }
            }
            if ($hit !== null) {
                $matched[$position['sheet'].'|'.$position['key']] = ['ugovoreno' => $hit['ugovoreno']];
            }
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
