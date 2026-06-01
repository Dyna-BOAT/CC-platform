<?php

namespace App\Support;

use App\Models\User;

class UgovorInvestitorAccess
{
    /** @var list<string> */
    public const ROLES = [
        'Pravnik',
        'admin',
        'superadmin',
        'Direktor',
        'direktor',
        'Izvršni direktor',
        'Izvrsni direktor',
        'izvrsni direktor',
        'izvrsni',
    ];

    public static function canAccess(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(self::ROLES);
    }
}
