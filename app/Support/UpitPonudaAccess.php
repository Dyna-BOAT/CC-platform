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
        ...UserRoleAccess::RESEARCH_DIRECTOR_ROLES,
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

    /** @var list<string> */
    public const GLOBAL_OPERATIONAL_ROLES = [
        'Istraživanje i razvoj',
        'Istrazivanje i razvoj',
        'Koordinator projekta',
        'Project Manager',
        'PM',
        'Koordinator radova na gradilištu opremanje',
        'Koordinator radova na gradilistu opremanje',
        'Koordinator radova za HVAC',
        'Koordinator radova za ViK',
        'Koordinator za BZnR',
        'Kordinator za IMS',
        'Menadžer gradilišne dokumentacije',
        'Menadzer gradilisne dokumentacije',
        'Menadžer za upravljanje otpadom i zaštitu životne sredine',
        'Menadzer za upravljanje otpadom i zastitu zivotne sredine',
        'Rukovodilac elektro instalacija na gradilištu',
        'Rukovodilac elektro instalacija na gradilistu',
        'Koordinator radova za elektro',
        'Rukovodilac projektnog biroa',
        'Rukovodilac radova na gradilištu AG',
        'Rukovodilac radova na gradilistu AG',
        'Rukovodilac sektora za MEP',
        'Rukovodilac sektora MEP',
        'Rukovodilac službe nabavke',
        'Rukovodilac sluzbe nabavke',
        'Rukovodilac nabavke',
        'Rukovodilac službe tehnicke pripreme',
        'Rukovodilac sluzbe tehnicke pripreme',
        'Rukovodilac službe tehničke pripreme',
        'Rukovodilac sluzbe tehničke pripreme',
    ];

    /** @var list<string> Globalna forma /posalji-upit-ponudu */
    public const GLOBAL_UPIT_ROLES = [
        ...self::ADMIN_ROLES,
        ...self::DIRECTOR_ROLES,
        ...self::REFERENT_ROLES,
        ...self::GLOBAL_OPERATIONAL_ROLES,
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
