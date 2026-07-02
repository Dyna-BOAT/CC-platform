<?php

namespace App\Support;

use App\Models\User;

class UpitPonudaAccess
{
    /** @var list<string> */
    public const ADMIN_ROLES = [
        'admin',
        'superadmin',
    ];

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
        'Operativni direktor',
        'Operativni',
    ];

    /** @var list<string> Referenti tehničke pripreme i službe nabavke */
    public const REFERENT_ROLES = [
        'Referent tehnicke pripreme',
        'Referent tehničke pripreme',
        'Referent službe nabavke',
        'Referent sluzbe nabavke',
    ];

    /** @var list<string> Globalna forma /posalji-upit-ponudu — direktori i admini */
    public const GLOBAL_UPIT_ROLES = [
        ...self::ADMIN_ROLES,
        ...self::DIRECTOR_ROLES,
    ];

    public static function canSendGlobal(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(self::GLOBAL_UPIT_ROLES);
    }

    public static function authorizeGlobal(?User $user): void
    {
        abort_unless(
            self::canSendGlobal($user),
            403,
            'Nemate dozvolu za slanje upita za ponudu.'
        );
    }
}
