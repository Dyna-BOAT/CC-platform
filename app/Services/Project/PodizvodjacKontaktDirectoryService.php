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

        $ids = $idsFromContracts
            ->merge($idsFromPlan)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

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
}
