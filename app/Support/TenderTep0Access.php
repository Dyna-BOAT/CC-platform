<?php

namespace App\Support;

use App\Models\User;

class TenderTep0Access
{
    /** @var list<string> */
    public const EDIT_ROLES = [
        'admin',
        'superadmin',
        'Rukovodilac službe tehnicke pripreme',
        'Rukovodilac sluzbe tehnicke pripreme',
        'Rukovodilac službe tehničke pripreme',
        'Rukovodilac sluzbe tehničke pripreme',
    ];

    /** @var list<string> */
    public const TEP0_FIELDS = [
        'tep0_osnovni_parametri',
        'tep0_ocekivani_prihod',
        'tep0_ocekivani_trosak',
        'tep0_planirani_pokazatelji',
        'tep0_opsti_trosak_gradilista',
    ];

    public static function canEdit(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(self::EDIT_ROLES);
    }
}
