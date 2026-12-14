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

    public const DOCUMENTATION_REVIEW_ROLES = [
        'Koordinator projekta',
        'Rukovodilac radova na gradilištu AG',
        'Rukovodilac radova na gradilistu AG',
        'Rukovodilac radova na gradilištu',
        'Rukovodilac radova na gradilistu',
    ];

    public const TECHNICAL_PREPARATION_REFERENT_ROLES = [
        'Referent tehnicke pripreme',
        'Referent tehničke pripreme',
    ];

    private const COMMERCIAL_ROLES = [
        'admin', 'superadmin',
        'Direktor', 'Izvrsni direktor', 'Tehnicki direktor', 'Operativni',
        'Rukovodilac službe tehnicke pripreme', 'Rukovodilac sluzbe tehnicke pripreme',
        'Referent tehnicke pripreme',
        'Rukovodilac službe nabavke', 'Rukovodilac sluzbe nabavke',
        'Rukovodilac nabavke', 'Menadžer službe nabavke',
        'Pravnik', 'Rukovodilac pravne službe', 'Rukovodilac pravne sluzbe',
    ];

    private const GLOBAL_TENDER_VIEW_ROLES = [
        'admin', 'superadmin',
        'Direktor', 'direktor',
        'Izvrsni direktor', 'Izvršni direktor',
        'Operativni direktor',
    ];

    public static function hasCommercialRole(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(array_merge(
            TechnicalDirectorRoles::NAMES,
            self::COMMERCIAL_ROLES,
        ));
    }

    public static function isTechnicalPreparationReferent(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(self::TECHNICAL_PREPARATION_REFERENT_ROLES);
    }

    /**
     * Referent TP vidi / radi samo tender na kome je u timu za dokumentaciju
     * (ili koji je sam kreirao) — ne ceo sektor i ne sve tendere.
     */
    public static function requiresDocumentationTeamForTenderAccess(?User $user): bool
    {
        if (! self::isTechnicalPreparationReferent($user)) {
            return false;
        }

        if (TenderSektori::userIsRspTp($user)
            || TechnicalDirectorRoles::matches($user)
            || $user->hasAnyRole(self::GLOBAL_TENDER_VIEW_ROLES)) {
            return false;
        }

        return true;
    }

    public static function canAccessAssignedTender(?User $user, Tender $tender): bool
    {
        if (! $user) {
            return false;
        }

        if ((int) ($tender->created_by ?? 0) === (int) $user->id) {
            return true;
        }

        return self::userInTenderTeam($user, $tender);
    }

    public static function isDocumentationRestrictedUser(?User $user): bool
    {
        return $user !== null
            && $user->hasAnyRole(self::DOCUMENTATION_REVIEW_ROLES)
            && ! self::hasCommercialRole($user)
            && ! TenderProcessAccess::canManageProcess($user);
    }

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

        if (self::requiresDocumentationTeamForTenderAccess($user)) {
            return self::canAccessAssignedTender($user, $tender);
        }

        if ($user->hasAnyRole([
            'admin', 'superadmin',
            'Direktor', 'Izvrsni direktor', 'Tehnicki direktor', 'Operativni',
            'Rukovodilac službe tehnicke pripreme', 'Rukovodilac sluzbe tehnicke pripreme',
            'Referent tehnicke pripreme',
            'Rukovodilac službe nabavke', 'Rukovodilac sluzbe nabavke',
            'Rukovodilac projektnog biroa', 'Rukovodilac sektora projektovanja', 'Rukovodilac pravne službe',
            'Koordinator projekta',
            'Pravnik',
        ])) {
            return true;
        }

        return self::userInTenderTeam($user, $tender);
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

        if (self::requiresDocumentationTeamForTenderAccess($user)) {
            return self::canAccessAssignedTender($user, $tender);
        }

        if (self::hasCommercialRole($user)) {
            return true;
        }

        return self::userInTenderTeam($user, $tender);
    }

    /** Ulazna tenderska dokumentacija i AI analiza, bez cena i ponuda. */
    public static function canReviewIncomingDocumentation(?User $user, Tender $tender): bool
    {
        if (self::canManageDocsAndOffersUi($user, $tender)) {
            return true;
        }

        if ($user === null || ! $user->hasAnyRole(self::DOCUMENTATION_REVIEW_ROLES)) {
            return false;
        }

        if (self::userInTenderTeam($user, $tender)) {
            return true;
        }

        $project = $tender->relationLoaded('project')
            ? $tender->project
            : $tender->project()->first();

        return $project !== null
            && CommunicationMatrixAccess::isOnProjectMatrix($user, $project);
    }

    /** Korisnik koji ima samo dokumentacioni, a ne komercijalni pristup tenderu. */
    public static function hasDocumentationOnlyAccess(?User $user, Tender $tender): bool
    {
        return self::canReviewIncomingDocumentation($user, $tender)
            && ! self::canManageDocsAndOffersUi($user, $tender);
    }

    /** Pregled originalnog predmera (bez izmene sadržaja / cena / objave). */
    public static function canUseTechnicalOfferAnalysis(?User $user, Tender $tender): bool
    {
        if (self::canManageDocsAndOffersUi($user, $tender)) {
            return true;
        }

        return $user !== null
            && $user->hasRole('Koordinator projekta')
            && self::canReviewIncomingDocumentation($user, $tender);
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

        if (self::requiresDocumentationTeamForTenderAccess($user)) {
            return self::canAccessAssignedTender($user, $tender);
        }

        if ($user->hasAnyRole([
            'admin', 'superadmin',
            'Direktor', 'Izvrsni direktor', 'Tehnicki direktor', 'Operativni',
            'Rukovodilac službe tehnicke pripreme', 'Rukovodilac sluzbe tehnicke pripreme',
            'Referent tehnicke pripreme',
            'Rukovodilac službe nabavke', 'Rukovodilac sluzbe nabavke',
            'Rukovodilac nabavke', 'Menadžer službe nabavke',
        ])) {
            return true;
        }

        return self::userInTenderTeam($user, $tender);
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
