<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;

class PlanNabavkaAccess
{
    private const EDIT_ROLES = [
        'admin',
        'superadmin',
        'Koordinator projekta',
        'Menadžer gradilišne dokumentacije',
        'Menadzer gradilisne dokumentacije',
        'Rukovodilac službe nabavke',
        'Rukovodilac sluzbe nabavke',
        'Referent službe nabavke',
        'Referent sluzbe nabavke',
    ];

    private const IMPORT_ROLES = [
        ...self::EDIT_ROLES,
        'Rukovodilac radova na gradilištu AG',
        'Rukovodilac radova na gradilistu AG',
    ];

    public static function canView(?User $user, Project $project): bool
    {
        return $user !== null && ProjectAccess::canAccess($user, $project);
    }

    public static function canEdit(?User $user, Project $project): bool
    {
        return self::canView($user, $project)
            && $user->hasAnyRole(self::EDIT_ROLES);
    }

    public static function canImport(?User $user, Project $project): bool
    {
        return self::canView($user, $project)
            && $user->hasAnyRole(self::IMPORT_ROLES);
    }

    public static function canDelete(?User $user, Project $project): bool
    {
        return self::canView($user, $project)
            && $user->hasAnyRole(['admin', 'superadmin', 'Koordinator projekta']);
    }

    public static function canManageOtpremnice(?User $user, Project $project): bool
    {
        return self::canEdit($user, $project);
    }
}
