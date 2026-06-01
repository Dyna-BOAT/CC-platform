<?php

namespace App\Support;

/**
 * Nazivi Spatie uloge „Tehnički direktor” (uključujući legacy „tehnicki”).
 */
class TechnicalDirectorRoles
{
    /** @var list<string> */
    public const NAMES = [
        'Tehnički direktor',
        'Tehnicki direktor',
        'tehnicki direktor',
        'Tehnički Direktor',
        'tehnicki',
    ];

    public static function matches(?\App\Models\User $user): bool
    {
        return $user !== null && $user->hasAnyRole(self::NAMES);
    }

    /** Vidi sve tendere i sve projekte (bez tima / sektora / matrice). */
    public static function seesAllTendersAndProjects(?\App\Models\User $user): bool
    {
        return self::matches($user);
    }
}
