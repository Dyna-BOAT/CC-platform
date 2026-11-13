<?php

namespace App\Support;

use App\Models\User;

class UserRoleAccess
{
    /**
     * Direktor istraživanja i razvoja vidi iste ekrane kao direktor, bez finansija.
     *
     * @var list<string>
     */
    public const RESEARCH_DIRECTOR_ROLES = [
        'Direktor razvoja',
        'Direktor istraživanje i razvoj',
        'Direktor istrazivanje i razvoj',
    ];

    /** @var list<string> */
    public const DIRECTOR_ROLES = [
        'Direktor',
        'direktor',
        ...self::RESEARCH_DIRECTOR_ROLES,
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
            ...self::RESEARCH_DIRECTOR_ROLES,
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

    /** Gantt / plan ugovaranja na pregledu i listi projekta. */
    public static function canOpenGantt(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if (self::hasRolePrefix($user, 'koordinator')) {
            return true;
        }

        return $user->hasAnyRole(array_merge(
            [
                'admin',
                'superadmin',
                'Direktor',
                'Izvršni direktor',
                'Izvrsni direktor',
                'Operativni direktor',
                'Operativni',
                ...self::RESEARCH_DIRECTOR_ROLES,
                'Rukovodilac radova na gradilištu AG',
                'Rukovodilac radova na gradilistu AG',
                'Menadžer gradilišne dokumentacije',
                'Menadzer gradilisne dokumentacije',
                'Pravnik',
                'Rukovodilac službe tehničke pripreme',
                'Rukovodilac sektora za MEP',
                'Referent tehnicke pripreme',
            ],
            TechnicalDirectorRoles::NAMES,
        ));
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

    /**
     * Uloge koje stavljaju faksimil na dokumente pri obradi ponuda.
     *
     * @return list<string>
     */
    public static function documentFaksimilRoles(): array
    {
        return array_values(array_unique(array_merge(
            [
                'admin',
                'superadmin',
                'Direktor',
                'direktor',
                'Operativni direktor',
                'Operativni',
                'Zamenik direktora',
                'Finansijski direktor',
            ],
            TechnicalDirectorRoles::NAMES,
        )));
    }

    /** Upload faksimila na nalogu i stavljanje na PDF/Excel pri obradi ponuda. */
    public static function canUseDocumentFaksimil(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $allowed = array_map(
            static fn (string $name) => mb_strtolower(trim($name)),
            self::documentFaksimilRoles()
        );

        return $user->getRoleNames()->contains(
            static fn ($name) => in_array(mb_strtolower(trim((string) $name)), $allowed, true)
        );
    }
}
