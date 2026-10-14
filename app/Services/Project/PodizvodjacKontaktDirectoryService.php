<?php

namespace App\Services\Project;

use App\Models\PlanUgovaranja;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\ProjectPodizvodjacImenik;
use App\Models\UgovorPodizvodjac;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class PodizvodjacKontaktDirectoryService
{
    /**
     * Podizvođači na projektu (ugovor ili dodeljen kooperant) sa kontakt osobama.
     *
     * @return Collection<int, PoslovniPartner>
     */
    public function forProject(Project $project): Collection
    {
        $planIds = $this->planPartnerIds($project);
        $picked = $this->pickedKontaktIds($project);
        $ids = $planIds
            ->merge($picked->keys())
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        $partners = PoslovniPartner::query()
            ->whereIn('id', $ids)
            ->with(['kontakti' => function ($q) {
                $q->orderBy('inactive')
                    ->orderBy('ime')
                    ->orderBy('prezime');
            }])
            ->orderBy('naziv')
            ->get();

        return $partners->each(function (PoslovniPartner $partner) use ($planIds, $picked) {
            $onPlan = $planIds->contains((int) $partner->id);
            $partner->setAttribute('imenik_rucno', ! $onPlan);
            if ($onPlan || ! $picked->has((int) $partner->id)) {
                return;
            }
            $allowed = $picked->get((int) $partner->id, collect());
            $partner->setRelation(
                'kontakti',
                $partner->kontakti->filter(fn ($kontakt) => $allowed->contains((int) $kontakt->id))->values()
            );
        });
    }

    /**
     * @return list<array{id: int, naziv: string, pib: string, email: string, kontakti: list<array{id: int, ime: string, email: string, telefon: string, pozicija: string, inactive: bool}>}>
     */
    public function searchFirms(string $term): array
    {
        $term = trim(str_replace(['%', '_'], '', $term));
        if (mb_strlen($term) < 2) {
            return [];
        }

        return PoslovniPartner::query()
            ->visibleInLists()
            ->where(function ($query) use ($term) {
                $query->where('naziv', 'like', '%'.$term.'%')
                    ->orWhere('pib', 'like', '%'.$term.'%');
            })
            ->with(['kontakti' => function ($q) {
                $q->orderBy('inactive')->orderBy('ime')->orderBy('prezime');
            }])
            ->orderBy('naziv')
            ->limit(12)
            ->get()
            ->map(function (PoslovniPartner $partner) {
                return [
                    'id' => (int) $partner->id,
                    'naziv' => (string) $partner->naziv,
                    'pib' => (string) ($partner->pib ?? ''),
                    'email' => (string) ($partner->email ?? ''),
                    'kontakti' => $partner->kontakti->map(fn ($kontakt) => [
                        'id' => (int) $kontakt->id,
                        'ime' => $kontakt->punoIme(),
                        'email' => (string) ($kontakt->email ?? ''),
                        'telefon' => (string) ($kontakt->telefon ?? ''),
                        'pozicija' => (string) ($kontakt->pozicija ?? ''),
                        'inactive' => (bool) $kontakt->inactive,
                    ])->values()->all(),
                ];
            })
            ->all();
    }

    /**
     * @param  list<int>  $kontaktIds
     */
    public function attach(Project $project, PoslovniPartner $partner, array $kontaktIds): void
    {
        if (! Schema::hasTable('project_podizvodjac_imenici')) {
            return;
        }

        $this->remember($project, $partner, null);
        foreach ($kontaktIds as $kontaktId) {
            $kontaktId = (int) $kontaktId;
            if ($kontaktId > 0) {
                $this->remember($project, $partner, $kontaktId);
            }
        }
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
        return $this->planPartnerIds($project)
            ->merge($this->pickedKontaktIds($project)->keys())
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();
    }

    /**
     * @return Collection<int, int>
     */
    private function planPartnerIds(Project $project): Collection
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

    /**
     * @return Collection<int, Collection<int, int>>
     */
    private function pickedKontaktIds(Project $project): Collection
    {
        if (! Schema::hasTable('project_podizvodjac_imenici')) {
            return collect();
        }

        return ProjectPodizvodjacImenik::query()
            ->where('project_id', $project->id)
            ->get(['partner_id', 'kontakt_id'])
            ->groupBy(fn ($row) => (int) $row->partner_id)
            ->map(fn (Collection $rows) => $rows
                ->pluck('kontakt_id')
                ->filter(fn ($id) => $id !== null)
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values());
    }

    private function remember(Project $project, PoslovniPartner $partner, ?int $kontaktId): void
    {
        $query = ProjectPodizvodjacImenik::query()
            ->where('project_id', $project->id)
            ->where('partner_id', $partner->id);
        if ($kontaktId === null) {
            $query->whereNull('kontakt_id');
        } else {
            $query->where('kontakt_id', $kontaktId);
        }
        if ($query->exists()) {
            return;
        }

        ProjectPodizvodjacImenik::query()->create([
            'project_id' => $project->id,
            'partner_id' => $partner->id,
            'kontakt_id' => $kontaktId,
        ]);
    }
}
