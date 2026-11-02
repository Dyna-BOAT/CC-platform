<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;

/**
 * Kalendar rokova na nivou projekta: članovi matrice + nabavka.
 * Direktor ima odvojen kompletan kalendar (Rokovi projekata) sa filterima.
 */
class ProjectDeadlinesAccess
{
    public const NABAVKA_ROLES = [
        'Rukovodilac službe nabavke',
        'Rukovodilac sluzbe nabavke',
        'Rukovodilac nabavke',
        'Menadžer službe nabavke',
        'Menadzer sluzbe nabavke',
        'Referent službe nabavke',
        'Referent sluzbe nabavke',
        'Referent nabavke',
    ];

    public static function canViewProjectCalendar(?User $user, Project $project): bool
    {
        if (! $user || ! ProjectAccess::canAccess($user, $project)) {
            return false;
        }

        if ($user->hasAnyRole(self::NABAVKA_ROLES)) {
            return true;
        }

        if (CommunicationMatrixAccess::isOnProjectMatrix($user, $project)) {
            return true;
        }

        if (CommunicationMatrixAccess::canManage($user)) {
            return true;
        }

        return false;
    }

    public static function canViewDirectorCalendar(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(['admin', 'superadmin'])
            || $user->hasAnyRole(UserRoleAccess::DIRECTOR_ROLES);
    }
}
