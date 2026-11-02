<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;

class PodizvodjacKontaktDirectoryAccess
{
    /** Rukovodilac gradilišta za AG radove — ima imenik bez obzira na unos u matricu. */
    public const AG_SITE_LEAD_ROLES = [
        'Rukovodilac radova na gradilištu AG',
        'Rukovodilac radova na gradilistu AG',
        'Rukovodilac radova na gradilištu',
        'Rukovodilac radova na gradilistu',
        'Rukovodilac gradilista',
        'Rukovodilac gradilišta',
        'Rukovodilac gradilišta za AG radove',
        'Rukovodilac gradilista za AG radove',
    ];

    public static function isAgSiteLead(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(self::AG_SITE_LEAD_ROLES)) {
            return true;
        }

        foreach ($user->getRoleNames() as $name) {
            $normalized = mb_strtolower(trim((string) $name));
            $normalized = strtr($normalized, [
                'š' => 's', 'đ' => 'dj', 'č' => 'c', 'ć' => 'c', 'ž' => 'z',
            ]);
            if (str_contains($normalized, 'gradili') && str_contains($normalized, 'ag')) {
                return true;
            }
            if (str_contains($normalized, 'rukovodilac')
                && str_contains($normalized, 'radova')
                && (str_contains($normalized, 'gradili') || str_contains($normalized, 'ag'))) {
                return true;
            }
        }

        return false;
    }

    public static function canView(?User $user, Project $project): bool
    {
        if (! $user) {
            return false;
        }

        if (self::isAgSiteLead($user)) {
            return true;
        }

        return CommunicationMatrixAccess::canManage($user)
            || CommunicationMatrixAccess::canAccessProjectMatrix($user, $project);
    }

    public static function canManage(?User $user): bool
    {
        return CommunicationMatrixAccess::canManage($user) || self::isAgSiteLead($user);
    }

    public static function canAdd(?User $user, Project $project): bool
    {
        return self::canManage($user) || CommunicationMatrixAccess::isOnProjectMatrix($user, $project);
    }
}
