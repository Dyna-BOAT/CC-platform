<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;

class ProjectAccess
{
    public static function canAccess(?User $user, Project $project): bool
    {
        if (! $user) {
            return false;
        }

        if (TechnicalDirectorRoles::seesAllTendersAndProjects($user)) {
            return true;
        }

        $rolesWithFullAccess = array_values(array_unique(array_merge([
            'admin', 'superadmin',
            'izvrsni direktor', 'tehnicki direktor', 'direktor',
            'Direktor', 'Izvršni direktor', 'Izvrsni direktor',
            ...UserRoleAccess::RESEARCH_DIRECTOR_ROLES,
            'Istraživanje i razvoj', 'Istrazivanje i razvoj',
            'Rukovodilac projektnog biroa',
            'Rukovodilac službe nabavke',
            'Rukovodilac sluzbe nabavke',
            'Referent službe nabavke',
            'Referent sluzbe nabavke',
        ], TechnicalDirectorRoles::NAMES)));

        if ($user->hasAnyRole($rolesWithFullAccess)) {
            return true;
        }

        if (CommunicationMatrixAccess::canAccessProjectMatrix($user, $project)) {
            return true;
        }

        if ($project->relationLoaded('communicationPlan')) {
            return $project->communicationPlan->contains(function ($row) use ($user) {
                return (int) ($row->user_id ?? 0) === (int) $user->id
                    || (string) ($row->email ?? '') === (string) $user->email;
            });
        }

        return $project->communicationPlan()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('email', $user->email);
            })
            ->exists();
    }

    public static function authorize(?User $user, Project $project): void
    {
        abort_unless(
            self::canAccess($user, $project),
            403,
            'Nemate pristup ovom projektu.'
        );
    }
}
