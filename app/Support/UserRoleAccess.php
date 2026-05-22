<?php

namespace App\Support;

use App\Models\User;

class UserRoleAccess
{
    /** @var list<string> */
    public const DIRECTOR_ROLES = [
        'Direktor',
        'direktor',
        'Direktor razvoja',
        'Izvršni direktor',
        'Izvrsni direktor',
        'izvrsni direktor',
        'izvrsni',
        'Tehnički direktor',
        'Tehnicki direktor',
        'tehnicki direktor',
        'tehnicki',
        'Zamenik direktora',
        'Operativni',
        'Operativni direktor',
    ];

    public static function canView(User $user): bool
    {
        return $user->hasRole('superadmin')
            || $user->hasAnyRole(self::DIRECTOR_ROLES);
    }

    public static function canManage(User $user): bool
    {
        return $user->hasRole('superadmin');
    }

    /** Panel /panel/folders — dozvole pristupa folderima. */
    public static function canManageFolderPermissions(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $user->hasRole(['superadmin', 'admin'])
            || $user->hasAnyRole(self::DIRECTOR_ROLES);
    }
}
