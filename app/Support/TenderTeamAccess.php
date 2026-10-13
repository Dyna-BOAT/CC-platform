<?php

namespace App\Support;

use App\Models\Tender;
use App\Models\User;

class TenderTeamAccess
{
    /** Uloge koje na tenderu (ako su u timu) dobijaju iste akcije kao koordinator projekta. */
    public const TEAM_FULL_ACCESS_ROLES = [
        'Koordinator radova za HVAC',
    ];

    public static function userInTenderTeam(?User $user, Tender $tender): bool
    {
        if (! $user) {
            return false;
        }

        $email = mb_strtolower(trim((string) $user->email));

        return $tender->teamMembers()
            ->where('inactive', false)
            ->where(function ($q) use ($user, $email) {
                $q->where('user_id', $user->id);
                if ($email !== '') {
                    $q->orWhereRaw('LOWER(email) = ?', [$email]);
                }
            })
            ->exists();
    }

    public static function hasTeamFullAccess(?User $user, Tender $tender): bool
    {
        if (! $user || ! $user->hasAnyRole(self::TEAM_FULL_ACCESS_ROLES)) {
            return false;
        }

        return self::userInTenderTeam($user, $tender);
    }

    /** Dugmad: tim, izmena tendera, dodavanje na listu projekata. */
    public static function canManageTenderUi(?User $user, Tender $tender): bool
    {
        if (! $user) {
            return false;
        }

        if (TenderProcessAccess::canManageProcess($user)) {
            return true;
        }

        if (self::hasTeamFullAccess($user, $tender)) {
            return true;
        }

        return $user->hasAnyRole([
            'admin', 'superadmin',
            'Direktor', 'Izvrsni direktor', 'Tehnicki direktor', 'Operativni',
            'Rukovodilac službe tehnicke pripreme', 'Rukovodilac sluzbe tehnicke pripreme',
            'Referent tehnicke pripreme',
            'Rukovodilac službe nabavke', 'Rukovodilac sluzbe nabavke',
            'Rukovodilac projektnog biroa', 'Rukovodilac sektora projektovanja', 'Rukovodilac pravne službe',
            'Koordinator projekta',
            'Pravnik',
        ]);
    }

    /** Tim za dokumentaciju: postojeća prava, plus rukovodilac ili direktor koji dodaje članove odeljenja. */
    public static function canEditTenderTeam(?User $user, Tender $tender): bool
    {
        return self::canManageTenderUi($user, $tender)
            || TenderDepartmentRoles::isDepartmentHead($user);
    }

    /** Tenderska dokumentacija i izlazne ponude. */
    public static function canManageDocsAndOffersUi(?User $user, Tender $tender): bool
    {
        if (! $user) {
            return false;
        }

        if (TenderProcessAccess::canManageProcess($user)) {
            return true;
        }

        if (self::hasTeamFullAccess($user, $tender)) {
            return true;
        }

        return $user->hasAnyRole(array_merge(
            TechnicalDirectorRoles::NAMES,
            [
                'admin', 'superadmin',
                'Direktor', 'Izvrsni direktor', 'Tehnicki direktor', 'Operativni',
                'Rukovodilac službe tehnicke pripreme', 'Rukovodilac sluzbe tehnicke pripreme',
                'Referent tehnicke pripreme',
                'Rukovodilac službe nabavke', 'Rukovodilac sluzbe nabavke',
                'Koordinator projekta',
                'Rukovodilac nabavke', 'Menadžer službe nabavke',
                'Pravnik', 'Rukovodilac pravne službe', 'Rukovodilac pravne sluzbe',
            ]
        ));
    }

    /** Pošalji upite i lista upita / ponuda. */
    public static function canManageUpitiUi(?User $user, Tender $tender): bool
    {
        if (! $user) {
            return false;
        }

        if (TenderProcessAccess::canManageProcess($user)) {
            return true;
        }

        if (self::hasTeamFullAccess($user, $tender)) {
            return true;
        }

        return $user->hasAnyRole([
            'admin', 'superadmin',
            'Direktor', 'Izvrsni direktor', 'Tehnicki direktor', 'Operativni',
            'Rukovodilac službe tehnicke pripreme', 'Rukovodilac sluzbe tehnicke pripreme',
            'Referent tehnicke pripreme',
            'Rukovodilac službe nabavke', 'Rukovodilac sluzbe nabavke',
            'Koordinator projekta',
            'Rukovodilac nabavke', 'Menadžer službe nabavke',
        ]);
    }

    /** Brisanje tendera — kreator ili admin. */
    public static function canDeleteTenderUi(?User $user, Tender $tender): bool
    {
        if (! $user || $tender->name === 'CONFIG') {
            return false;
        }

        if ($user->hasAnyRole(['admin', 'superadmin'])) {
            return true;
        }

        return (int) ($tender->created_by ?? 0) === (int) $user->id;
    }
}
