<?php

namespace App\Support;

use App\Models\User;

class PaidMaterialsAccess
{
    public const ROLES = [
        'admin',
        'superadmin',
        'Direktor',
        'direktor',
        'Koordinator projekta',
        'Rukovodilac službe nabavke',
        'Rukovodilac sluzbe nabavke',
        'Referent službe nabavke',
        'Referent sluzbe nabavke',
        'Menadžer gradilišne dokumentacije',
        'Menadzer gradilisne dokumentacije',
    ];

    public static function canAccess(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(self::ROLES);
    }
}
