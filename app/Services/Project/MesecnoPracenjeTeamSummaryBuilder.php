<?php

namespace App\Services\Project;

use App\Models\CommunicationPlan;
use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class MesecnoPracenjeTeamSummaryBuilder
{
    /**
     * @return array{
     *     stats: array{total_matrix: int, active_count: int, arrived_count: int, left_count: int},
     *     active_by_position: list<array{position: string, count: int, members: list<array<string, mixed>>}>,
     *     arrived_by_position: list<array{position: string, count: int, members: list<array<string, mixed>>}>,
     *     left_by_position: list<array{position: string, count: int, members: list<array<string, mixed>>}>
     * }
     */
    public function build(Project $project, int $year, int $month): array
    {
        $monthStart = Carbon::create($year, $month, 1)->startOfMonth()->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->endOfDay();

        $all = CommunicationPlan::query()
            ->where('project_id', $project->id)
            ->orderBy('position')
            ->orderBy('name')
            ->get(['id', 'company_name', 'contributor_role', 'position', 'name', 'email', 'inactive', 'created_at', 'updated_at']);

        $active = $all->filter(fn (CommunicationPlan $p) => ! (bool) $p->inactive);

        $arrived = $all->filter(function (CommunicationPlan $p) use ($monthStart, $monthEnd) {
            if (! $p->created_at) {
                return false;
            }

            return $p->created_at->between($monthStart, $monthEnd);
        });

        $left = $all->filter(function (CommunicationPlan $p) use ($monthStart, $monthEnd) {
            if (! (bool) $p->inactive || ! $p->updated_at) {
                return false;
            }

            return $p->updated_at->between($monthStart, $monthEnd);
        });

        return [
            'stats' => [
                'total_matrix' => $all->count(),
                'active_count' => $active->count(),
                'arrived_count' => $arrived->count(),
                'left_count' => $left->count(),
            ],
            'active_by_position' => $this->groupByPosition($active),
            'arrived_by_position' => $this->groupByPosition($arrived, 'created_at'),
            'left_by_position' => $this->groupByPosition($left, 'updated_at'),
        ];
    }

    /**
     * @return list<array{position: string, count: int, members: list<array<string, mixed>>}>
     */
    private function groupByPosition(Collection $people, ?string $dateField = null): array
    {
        return $people
            ->groupBy(fn (CommunicationPlan $p) => $this->positionLabel($p))
            ->map(function (Collection $group, string $position) use ($dateField) {
                return [
                    'position' => $position,
                    'count' => $group->count(),
                    'members' => $group->map(function (CommunicationPlan $p) use ($dateField) {
                        $row = [
                            'name' => trim((string) ($p->name ?: '—')),
                            'company_name' => trim((string) ($p->company_name ?: '')),
                            'contributor_role' => trim((string) ($p->contributor_role ?: '')),
                            'email' => trim((string) ($p->email ?: '')),
                        ];
                        if ($dateField) {
                            $date = $p->{$dateField};
                            $row['date'] = $date ? $date->format('d.m.Y') : null;
                        }

                        return $row;
                    })->values()->all(),
                ];
            })
            ->sortBy('position', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    private function positionLabel(CommunicationPlan $plan): string
    {
        $position = trim((string) ($plan->position ?? ''));
        if ($position !== '') {
            return $position;
        }

        $role = trim((string) ($plan->contributor_role ?? ''));

        return $role !== '' ? $role : 'Bez pozicije';
    }
}
