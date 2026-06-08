<?php

namespace App\Support;

use App\Models\User;

class CommunicationMatrixAccess
{
    /** Uloge koje uvek mogu da uređuju matricu komunikacije (pored svih „Rukovodilac*”). */
    private const MANAGE_ROLES = [
        'admin',
        'superadmin',
        'Koordinator projekta',
        'Rukovodilac radova na gradilištu AG',
        'Rukovodilac radova na gradilistu AG',
        'Menadžer gradilišne dokumentacije',
        'Menadzer gradilisne dokumentacije',
        'Rukovodilac službe nabavke',
        'Rukovodilac sluzbe nabavke',
        'Rukovodilac nabavke',
    ];

    public static function canManage(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if (TechnicalDirectorRoles::matches($user)) {
            return true;
        }

        if ($user->hasAnyRole(self::MANAGE_ROLES)) {
            return true;
        }

        foreach ($user->roles()->pluck('name') as $roleName) {
            if (str_starts_with((string) $roleName, 'Rukovodilac')) {
                return true;
            }
        }

        return false;
    }
}
