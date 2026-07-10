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

    /**
     * Brisanje: autor ugovora, ili admin/superadmin.
     * Stari zapisi bez created_by — svi sa pristupom ugovoru investitora.
     */
    public static function canDelete(?User $user, $ugovor): bool
    {
        if ($user === null) {
            return false;
        }

        // Admin uvek može da obriše (i tuđi ugovor).
        if ($user->hasAnyRole(['admin', 'superadmin'])) {
            return true;
        }

        if (! self::canAccess($user)) {
            return false;
        }

        $createdBy = (int) ($ugovor->created_by ?? 0);
        if ($createdBy <= 0) {
            return true;
        }

        return $createdBy === (int) $user->id;
    }
}
