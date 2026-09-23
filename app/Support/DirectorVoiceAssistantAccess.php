<?php

namespace App\Support;

use App\Models\User;

class DirectorVoiceAssistantAccess
{
    public static function canOpen(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(array_merge(
            ['admin', 'superadmin'],
            UserRoleAccess::DIRECTOR_ROLES
        ));
    }
}
