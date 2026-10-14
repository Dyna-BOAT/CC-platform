<?php

namespace App\Support;

use App\Models\CommunicationPlan;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;

class ProjectSiteAlbum
{
    /**
     * Rukovodioci radova na gradilištu AG sa matrice ovog projekta.
     *
     * @return Collection<int, User>
     */
    public static function leads(Project $project): Collection
    {
        $rows = CommunicationPlan::query()
            ->where('project_id', $project->id)
            ->where('inactive', false)
            ->whereNotNull('user_id')
            ->with(['user.roles'])
            ->get();

        $leads = collect();
        foreach ($rows as $row) {
            $user = $row->user;
            if (! $user || $user->is_active === false || $user->is_active === 0) {
                continue;
            }
            $label = mb_strtolower(trim((string) $row->contributor_role.' '.(string) $row->position));
            $onMatrix = str_contains($label, 'rukovodilac')
                && (str_contains($label, 'gradili') || str_contains($label, 'ag rad'));
            if (PodizvodjacKontaktDirectoryAccess::isAgSiteLead($user) || $onMatrix) {
                $leads->put((int) $user->id, $user);
            }
        }

        return $leads->values();
    }

    public static function isLead(User $user): bool
    {
        return PodizvodjacKontaktDirectoryAccess::isAgSiteLead($user);
    }

    /**
     * Čiji se album prikazuje. Rukovodilac vidi svoj. Ostali, na projektu, vide rukovodioca sa matrice.
     */
    public static function owner(User $viewer, ?Project $project): ?User
    {
        if (self::isLead($viewer)) {
            return $viewer;
        }
        if (! $project) {
            return $viewer;
        }

        return self::leads($project)->first();
    }
}
