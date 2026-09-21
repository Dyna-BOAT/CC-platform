<?php

namespace App\Services\Project;

use App\Models\PlanUgovaranja;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\UgovorPodizvodjac;
use Illuminate\Support\Collection;

class PodizvodjacKontaktDirectoryService
{
    /**
     * Podizvođači na projektu (ugovor ili dodeljen kooperant) sa kontakt osobama.
     *
     * @return Collection<int, PoslovniPartner>
     */
    public function forProject(Project $project): Collection
    {
        $ids = $this->partnerIdsForProject($project);
        if ($ids->isEmpty()) {
            return collect();
        }

        return PoslovniPartner::query()
            ->whereIn('id', $ids)
            ->with(['kontakti' => function ($q) {
                $q->orderBy('inactive')
                    ->orderBy('ime')
                    ->orderBy('prezime');
            }])
            ->orderBy('naziv')
            ->get();
    }

    public function partnerBelongsToProject(Project $project, int $partnerId): bool
    {
        return $partnerId > 0 && $this->partnerIdsForProject($project)->contains($partnerId);
    }

    /**
     * @return Collection<int, int>
     */
    public function partnerIdsForProject(Project $project): Collection
    {
        $idsFromContracts = UgovorPodizvodjac::query()
            ->whereHas('planUgovaranja', function ($q) use ($project) {
                $q->where('project_id', $project->id);
            })
            ->whereNotNull('poslovni_partner_id')
            ->pluck('poslovni_partner_id');

        $idsFromPlan = PlanUgovaranja::query()
            ->where('project_id', $project->id)
            ->whereNotNull('poslovni_partner_id')
            ->pluck('poslovni_partner_id');

        return $idsFromContracts
            ->merge($idsFromPlan)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();
    }
}
