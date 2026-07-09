<?php

namespace App\Support;

use App\Models\User;

/**
 * Ko vidi sve projekte na listi, a ko samo dodele iz matrice komunikacije.
 */
class ProjectListAccess
{
    /** Uloge koje na listi vide isključivo projekte gde su u matrici komunikacije. */
    public const MATRIX_ONLY_ROLES = [
        'Project Manager',
        'PM',
        'Menadžer gradilišne dokumentacije',
        'Menadzer gradilisne dokumentacije',
        'Menadzer projekta',
    ];

    /**
     * @return list<string>
     */
    public static function allProjectsRoleNames(): array
    {
        return array_values(array_unique(array_merge(
            ['admin', 'superadmin'],
            UserRoleAccess::DIRECTOR_ROLES,
            [
                'Rukovodilac službe tehnicke pripreme',
                'Rukovodilac sluzbe tehnicke pripreme',
                'Rukovodilac službe tehničke pripreme',
                'Rukovodilac sluzbe tehničke pripreme',
                'Referent tehnicke pripreme',
                'Referent tehničke pripreme',
                'Rukovodilac službe nabavke',
                'Rukovodilac sluzbe nabavke',
                'Menadžer službe nabavke',
                'Menadzer sluzbe nabavke',
                'Menadzer sluzbe nabavke',
                'Referent službe nabavke',
                'Referent sluzbe nabavke',
                'Rukovodilac nabavke',
                'Rukovodilac pravne službe',
                'Rukovodilac pravne sluzbe',
                'Pravnik',
                'Rukovodilac projektnog biroa',
                'Rukovodilac sektora projektovanja',
                'Rukovodilac sektora za MEP',
                'Rukovodilac sektora MEP',
                'Koordinator projekta',
                'Plan i analiza',
                'Plan i anlaiza',
                'Istraživanje i razvoj',
                'Istrazivanje i razvoj',
                'Rukovodilac radova na gradilištu AG',
                'Rukovodilac radova na gradilistu AG',
                'Koordinator radova na gradilištu opremanje',
                'Koordinator radova na gradilistu opremanje',
                'Rukovodilac sektora opremanja',
                'Koordinator radova za HVAC',
                'Koordinator radova za ViK',
            ],
            TechnicalDirectorRoles::NAMES,
        )));
    }

    public static function seesAllProjectsOnList(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if (TechnicalDirectorRoles::seesAllTendersAndProjects($user)) {
            return true;
        }

        if ($user->hasAnyRole(['admin', 'superadmin'])) {
            return true;
        }

        if ($user->hasAnyRole(self::allProjectsRoleNames())) {
            return true;
        }

        return false;
    }

    public static function mustFilterByCommunicationMatrix(?User $user): bool
    {
        if (! $user) {
            return true;
        }

        if (self::seesAllProjectsOnList($user)) {
            return false;
        }

        return $user->hasAnyRole(self::MATRIX_ONLY_ROLES);
    }
}
