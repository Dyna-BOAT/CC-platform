<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;

class ProjectAssistantAccess
{
    public static function canOpen(?User $user, ?Project $project = null): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(array_merge(
            ['admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Izvrsni direktor'],
            UserRoleAccess::RESEARCH_DIRECTOR_ROLES
        ))) {
            return true;
        }

        // Project members / assigned roles — fallback: any authenticated user with project access pattern used elsewhere
        if ($project && method_exists($user, 'can') && $user->can('view', $project)) {
            return true;
        }

        return $user->hasAnyRole([
            'Koordinator projekta',
            'Project Manager',
            'PM',
            'Plan i analiza',
            'Pravnik',
            'Rukovodilac službe tehnicke pripreme',
            'Rukovodilac sluzbe tehnicke pripreme',
        ]);
    }
}
