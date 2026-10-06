<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;

class ProjectFotodokumentacijaAccess
{
    public static function canReview(?User $user, Project $project): bool
    {
        if (! $user || ! ProjectAccess::canAccess($user, $project)) {
            return false;
        }

        return $user->hasAnyRole(array_merge(
            ['admin', 'superadmin', 'Koordinator projekta', 'Project Manager', 'PM'],
            UserRoleAccess::DIRECTOR_ROLES,
            PodizvodjacKontaktDirectoryAccess::AG_SITE_LEAD_ROLES
        ));
    }

    public static function canAdd(?User $user, Project $project): bool
    {
        if (! $user || ! ProjectAccess::canAccess($user, $project)) {
            return false;
        }
        if ($user->is_active === false || $user->is_active === 0) {
            return false;
        }
        if (filled($user->email_verified_at)) {
            return true;
        }

        return $user->getRoleNames()->isNotEmpty();
    }

    public static function canView(?User $user, Project $project): bool
    {
        return self::canReview($user, $project) || self::canAdd($user, $project);
    }
}
