<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;

class CommunicationMatrixAccess
{
    /** Uloge koje uvek mogu da uređuju matricu komunikacije (pored svih „Rukovodilac*”). */
    private const MANAGE_ROLES = [
        'admin',
        'superadmin',
        'Koordinator projekta',
        'Rukovodilac radova na gradilištu AG',
        'Rukovodilac radova na gradilistu AG',
        'Rukovodilac gradilišta za AG radove',
        'Rukovodilac gradilista za AG radove',
        'Menadžer gradilišne dokumentacije',
        'Menadzer gradilisne dokumentacije',
        'Rukovodilac službe nabavke',
        'Rukovodilac sluzbe nabavke',
        'Rukovodilac nabavke',
        'Rukovodilac sektora za MEP',
        'Rukovodilac sektora MEP',
    ];

    /** Mapiranje uloge rukovodioca sektora na sektor tendera/projekta. */
    private const SECTOR_HEAD_ROLE_TO_SEKTOR = [
        'Rukovodilac sektora za MEP' => 'MEP',
        'Rukovodilac sektora MEP' => 'MEP',
    ];

    public static function canManage(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if (TechnicalDirectorRoles::matches($user)) {
            return true;
        }

        if (PodizvodjacKontaktDirectoryAccess::isAgSiteLead($user)) {
            return true;
        }

        if ($user->hasAnyRole(self::MANAGE_ROLES)) {
            return true;
        }

        foreach ($user->roles()->pluck('name') as $roleName) {
            if (str_starts_with(mb_strtolower((string) $roleName), 'rukovodilac')) {
                return true;
            }
        }

        return false;
    }

    /** Sektor koji korisnik vodi (npr. MEP) — za pristup projektima tog sektora. */
    public static function managedSector(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        foreach (self::SECTOR_HEAD_ROLE_TO_SEKTOR as $role => $sektor) {
            if ($user->hasRole($role)) {
                return $sektor;
            }
        }

        $userSektor = trim((string) ($user->sektor ?? ''));
        if ($userSektor !== '' && TenderSektori::isConcreteUserSektor($userSektor)) {
            foreach ($user->roles()->pluck('name') as $roleName) {
                if (str_starts_with(mb_strtolower((string) $roleName), 'rukovodilac sektora')) {
                    return $userSektor;
                }
            }
        }

        return null;
    }

    public static function canAccessProjectMatrix(?User $user, Project $project): bool
    {
        if (! $user) {
            return false;
        }

        $sector = self::managedSector($user);
        if ($sector === null || ! $project->tender_id) {
            return false;
        }

        $tender = $project->tender;
        if (! $tender) {
            return false;
        }

        return TenderSektori::tenderMatchesUserSektor($tender, $sector);
    }
}
