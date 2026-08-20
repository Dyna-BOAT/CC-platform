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

        if ($user->hasAnyRole([
            'admin',
            'superadmin',
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
        ])) {
            return true;
        }

        return self::hasRolePrefix($user, 'koordinator');
    }

    public static function hasRolePrefix(?User $user, string $prefix): bool
    {
        if (! $user || $prefix === '') {
            return false;
        }

        $needle = mb_strtolower($prefix);

        return $user->getRoleNames()->contains(function ($name) use ($needle) {
            return str_starts_with(mb_strtolower(trim((string) $name)), $needle);
        });
    }

    /** Saglasnosti / analiza ponuda (lista i pregled projekta). */
    public static function canOpenAnalizaPonuda(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if (self::canPreparePredmer($user)) {
            return true;
        }

        return $user->hasAnyRole([
            'Direktor',
            'direktor',
            'Izvršni direktor',
            'Izvrsni direktor',
            'Operativni direktor',
            'Operativni',
            ...TechnicalDirectorRoles::NAMES,
            'Menadžer gradilišne dokumentacije',
            'Menadzer gradilisne dokumentacije',
            'Pravnik',
            'Rukovodilac službe tehničke pripreme',
            'Rukovodilac službe tehnicke pripreme',
            'Rukovodilac sektora za MEP',
            'Referent tehnicke pripreme',
            'Referent tehničke pripreme',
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
