<?php

namespace App\Support;

use App\Models\User;

class TenderTep0Access
{
    /** @var list<string> Unos i izmena TEP 0 na tenderu (uklj. marža %) */
    public const EDIT_ROLES = [
        'admin',
        'superadmin',
        'Rukovodilac službe tehnicke pripreme',
        'Rukovodilac sluzbe tehnicke pripreme',
        'Rukovodilac službe tehničke pripreme',
        'Rukovodilac sluzbe tehničke pripreme',
    ];

    /**
     * Pregled TEP 0 (bez izmene na tenderu).
     * Tehnički direktor namerno nije u listi — ne vidi TEP 0 na tenderu ni u ličnoj karti.
     */
    public const VIEW_ROLES = [
        'Direktor',
        'direktor',
        'Izvršni direktor',
        'Izvrsni direktor',
        'izvrsni direktor',
        'izvrsni',
    ];

    /** @var list<string> */
    public const TEP0_FIELDS = [
        'tep0_osnovni_parametri',
        'tep0_ocekivani_prihod',
        'tep0_ocekivani_trosak',
        'tep0_planirani_pokazatelji',
        'tep0_opsti_trosak_gradilista',
        'tep0_marza_percent',
    ];

    public static function canEdit(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(self::EDIT_ROLES);
    }

    public static function canView(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(array_merge(self::EDIT_ROLES, self::VIEW_ROLES));
    }
}
