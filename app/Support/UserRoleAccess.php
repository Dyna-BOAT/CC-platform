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
        'Zamenik direktora',
        'Operativni',
        'Operativni direktor',
        ...TechnicalDirectorRoles::NAMES,
    ];

    /** @return list<string> */
    public static function technicalDirectorRoleNames(): array
    {
        return TechnicalDirectorRoles::NAMES;
    }

    public static function canView(User $user): bool
    {
        return $user->hasRole('superadmin')
            || $user->hasAnyRole(self::DIRECTOR_ROLES);
    }

    public static function canManage(User $user): bool
    {
        return $user->hasRole('superadmin');
    }

    /** Kartica „Administracija” na projektu (izmena, Google, pristup). */
    public static function canManageProjectAdministration(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $user->hasAnyRole(['admin', 'superadmin']);
    }

    /** Priprema predmera (pregled, upload, predlog dinamike). */
    public static function canPreparePredmer(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $user->hasAnyRole([
            'admin',
            'superadmin',
            'Koordinator projekta',
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
        ]);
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
