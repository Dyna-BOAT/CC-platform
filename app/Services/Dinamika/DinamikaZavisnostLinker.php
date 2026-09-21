<?php

namespace App\Services\Dinamika;

use App\Models\DinamikaIzvodjenja;
use App\Models\DinamikaZavisnost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DinamikaZavisnostLinker
{
    /**
     * Parse prethodnici/naslednici for one version, persist graph edges,
     * assign missing msp_id values, and fill empty inverse text only.
     *
     * @return array{linked: int, unresolved: int, assigned_msp: int}
     */
    public function rebuildForVersion(int $projectId, int $verzija): array
    {
        $empty = ['linked' => 0, 'unresolved' => 0, 'assigned_msp' => 0];
        if ($projectId <= 0 || $verzija <= 0) {
            return $empty;
        }
        if (! Schema::hasColumn('dinamika_izvodjenjas', 'msp_id')
            || ! Schema::hasTable('dinamika_zavisnosti')
        ) {
            return $empty;
        }

        return DB::transaction(function () use ($projectId, $verzija) {
            $assigned = $this->assignMissingMspIds($projectId, $verzija);

            $items = DinamikaIzvodjenja::query()
                ->where('project_id', $projectId)
                ->where('verzija_br', $verzija)
                ->get();

            $ids = $items->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($ids === []) {
                return ['linked' => 0, 'unresolved' => 0, 'assigned_msp' => $assigned];
            }

            $byMsp = [];
            $byId = [];
            foreach ($items as $item) {
                $byId[(int) $item->id] = $item;
                $msp = (int) ($item->msp_id ?? 0);
                if ($msp > 0 && ! isset($byMsp[$msp])) {
                    $byMsp[$msp] = $item;
                }
            }

            DinamikaZavisnost::query()
                ->where(function ($q) use ($ids) {
                    $q->whereIn('from_dinamika_id', $ids)
                        ->orWhereIn('to_dinamika_id', $ids);
                })
                ->delete();

            $edges = [];
            $unresolved = 0;

            foreach ($items as $item) {
                foreach (DinamikaDependencyParser::parse($item->prethodnici) as $token) {
                    $from = $byMsp[$token['msp_id']] ?? null;
                    if (! $from) {
                        $unresolved++;
                        continue;
                    }
                    if ((int) $from->id === (int) $item->id) {
                        continue;
                    }
                    $this->putEdge($edges, (int) $from->id, (int) $item->id, $token['type'], $token['lag_days']);
                }

                foreach (DinamikaDependencyParser::parse($item->naslednici) as $token) {
                    $to = $byMsp[$token['msp_id']] ?? null;
                    if (! $to) {
                        $unresolved++;
                        continue;
                    }
                    if ((int) $to->id === (int) $item->id) {
                        continue;
                    }
                    $this->putEdge($edges, (int) $item->id, (int) $to->id, $token['type'], $token['lag_days']);
                }
            }

            $now = now();
            $rows = [];
            foreach ($edges as $edge) {
                $rows[] = [
                    'from_dinamika_id' => $edge['from'],
                    'to_dinamika_id' => $edge['to'],
                    'type' => $edge['type'],
                    'lag_days' => $edge['lag_days'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                DinamikaZavisnost::insert($chunk);
            }

            $this->syncEmptyInverseText($byId, $edges);

            return [
                'linked' => count($edges),
                'unresolved' => $unresolved,
                'assigned_msp' => $assigned,
            ];
        });
    }

    /**
     * Attach predecessor/successor labels onto Plan ugovaranja Gantt rows.
     *
     * @param  iterable<mixed>  $planItems
     */
    public function decoratePlanItems(iterable $planItems): void
    {
        $items = collect($planItems);
        if ($items->isEmpty()) {
            return;
        }
        foreach ($items as $item) {
            $item->gantt_prethodnici = [];
            $item->gantt_naslednici = [];
        }

        if (! Schema::hasTable('dinamika_zavisnosti')
            || ! Schema::hasColumn('dinamika_izvodjenjas', 'msp_id')
        ) {
            return;
        }

        $planIds = $items->pluck('id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $projectId = (int) ($items->first()->project_id ?? 0);
        if ($planIds === [] || $projectId <= 0) {
            return;
        }

        $latestVer = (int) DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->max('verzija_br');
        if ($latestVer <= 0) {
            return;
        }

        $dins = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', $latestVer)
            ->whereIn('plan_ugovaranja_id', $planIds)
            ->with(['predecessorLinks.fromDinamika', 'successorLinks.toDinamika'])
            ->get();

        $predsByPlan = [];
        $succsByPlan = [];

        foreach ($dins as $din) {
            $planId = (int) $din->plan_ugovaranja_id;
            foreach ($din->predecessorLinks as $link) {
                $from = $link->fromDinamika;
                if (! $from) {
                    continue;
                }
                if ((int) ($from->plan_ugovaranja_id ?? 0) === $planId && $planId > 0) {
                    continue;
                }
                $label = $this->peerLabel($from, (string) $link->type, (int) $link->lag_days);
                if ($label !== '') {
                    $predsByPlan[$planId][$label] = [
                        'label' => $label,
                        'plan_id' => (int) ($from->plan_ugovaranja_id ?? 0) ?: null,
                        'dinamika_id' => (int) $from->id,
                    ];
                }
            }
            foreach ($din->successorLinks as $link) {
                $to = $link->toDinamika;
                if (! $to) {
                    continue;
                }
                if ((int) ($to->plan_ugovaranja_id ?? 0) === $planId && $planId > 0) {
                    continue;
                }
                $label = $this->peerLabel($to, (string) $link->type, (int) $link->lag_days);
                if ($label !== '') {
                    $succsByPlan[$planId][$label] = [
                        'label' => $label,
                        'plan_id' => (int) ($to->plan_ugovaranja_id ?? 0) ?: null,
                        'dinamika_id' => (int) $to->id,
                    ];
                }
            }
        }

        foreach ($items as $item) {
            $planId = (int) $item->id;
            $item->gantt_prethodnici = array_values($predsByPlan[$planId] ?? []);
            $item->gantt_naslednici = array_values($succsByPlan[$planId] ?? []);
        }
    }

    private function assignMissingMspIds(int $projectId, int $verzija): int
    {
        $items = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->orderBy('id')
            ->get(['id', 'msp_id']);

        $used = [];
        foreach ($items as $item) {
            $msp = (int) ($item->msp_id ?? 0);
            if ($msp > 0) {
                $used[$msp] = true;
            }
        }

        $next = 1;
        $assigned = 0;
        foreach ($items as $item) {
            if ((int) ($item->msp_id ?? 0) > 0) {
                continue;
            }
            while (isset($used[$next])) {
                $next++;
            }
            $item->msp_id = $next;
            $item->save();
            $used[$next] = true;
            $assigned++;
            $next++;
        }

        return $assigned;
    }

    /**
     * @param  array<string, array{from: int, to: int, type: string, lag_days: int}>  $edges
     */
    private function putEdge(array &$edges, int $fromId, int $toId, string $type, int $lagDays): void
    {
        $type = strtoupper($type);
        if (! in_array($type, DinamikaDependencyParser::TYPES, true)) {
            $type = 'FS';
        }
        $key = $fromId.'|'.$toId.'|'.$type;
        if (! isset($edges[$key])) {
            $edges[$key] = [
                'from' => $fromId,
                'to' => $toId,
                'type' => $type,
                'lag_days' => $lagDays,
            ];
        }
    }

    /**
     * @param  array<int, DinamikaIzvodjenja>  $byId
     * @param  array<string, array{from: int, to: int, type: string, lag_days: int}>  $edges
     */
    private function syncEmptyInverseText(array $byId, array $edges): void
    {
        $fillPred = [];
        $fillSucc = [];

        foreach ($edges as $edge) {
            $from = $byId[$edge['from']] ?? null;
            $to = $byId[$edge['to']] ?? null;
            if (! $from || ! $to) {
                continue;
            }

            if (trim((string) ($from->naslednici ?? '')) === '' && (int) ($to->msp_id ?? 0) > 0) {
                $fillSucc[(int) $from->id][] = [
                    'msp_id' => (int) $to->msp_id,
                    'type' => $edge['type'],
                    'lag_days' => $edge['lag_days'],
                ];
            }
            if (trim((string) ($to->prethodnici ?? '')) === '' && (int) ($from->msp_id ?? 0) > 0) {
                $fillPred[(int) $to->id][] = [
                    'msp_id' => (int) $from->msp_id,
                    'type' => $edge['type'],
                    'lag_days' => $edge['lag_days'],
                ];
            }
        }

        foreach ($fillPred as $id => $tokens) {
            $item = $byId[$id] ?? null;
            if (! $item) {
                continue;
            }
            $item->prethodnici = DinamikaDependencyParser::formatList($tokens);
            $item->save();
        }
        foreach ($fillSucc as $id => $tokens) {
            $item = $byId[$id] ?? null;
            if (! $item) {
                continue;
            }
            $item->naslednici = DinamikaDependencyParser::formatList($tokens);
            $item->save();
        }
    }

    private function peerLabel(DinamikaIzvodjenja $peer, string $type, int $lagDays): string
    {
        $name = trim((string) ($peer->opis_radova ?? ''));
        if ($name === '') {
            $name = trim((string) ($peer->sifra ?? ''));
        }
        $msp = (int) ($peer->msp_id ?? 0);

        return DinamikaDependencyParser::displayLabel(
            $msp > 0 ? $msp : (int) $peer->id,
            $type,
            $lagDays,
            $name
        );
    }
}
