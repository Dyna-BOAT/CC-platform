<?php

namespace App\Support;

use App\Models\TenderPonuda;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * Cene predmera: direktori, koordinator projekta, tehnička priprema, admin i superadmin.
 * Član tima za obradu vidi predmer konačno odobrene izlazne ponude bez cena.
 */
class PredmerCommercialAccess
{
    /** @return list<string> */
    public static function priceViewerRoles(): array
    {
        return array_values(array_unique(array_merge(
            [
                'admin',
                'superadmin',
                'Koordinator projekta',
                'Rukovodilac službe tehničke pripreme',
                'Rukovodilac službe tehnicke pripreme',
                'Rukovodilac sluzbe tehničke pripreme',
                'Rukovodilac sluzbe tehnicke pripreme',
                'Referent tehničke pripreme',
                'Referent tehnicke pripreme',
            ],
            UserRoleAccess::DIRECTOR_ROLES,
        )));
    }

    public static function canSeePrices(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(self::priceViewerRoles());
    }

    public static function isExecutionSector(?User $user): bool
    {
        return $user !== null
            && TenderSektori::canonical($user->sektor ?? null) === 'Izvođenje';
    }

    public static function isDirector(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(UserRoleAccess::DIRECTOR_ROLES);
    }

    /** Tehnička dokumentacija: odobrena izlazna ponuda bez cena. Sektor Izvođenje, bez direktora. */
    public static function seesApprovedOfferWithoutOutgoingPrices(?User $user): bool
    {
        return self::isExecutionSector($user) && ! self::isDirector($user);
    }

    /**
     * Cene na pripremi predmera: koordinator projekta, plan i analiza, tehnička priprema, direktori, admin i superadmin.
     *
     * @return list<string>
     */
    public static function preparePriceRoles(): array
    {
        return array_values(array_unique(array_merge(
            [
                'admin',
                'superadmin',
                'Koordinator projekta',
                'Plan i analiza',
                'Plan i anlaiza',
                'Rukovodilac službe tehničke pripreme',
                'Rukovodilac službe tehnicke pripreme',
                'Rukovodilac sluzbe tehničke pripreme',
                'Rukovodilac sluzbe tehnicke pripreme',
                'Referent tehničke pripreme',
                'Referent tehnicke pripreme',
            ],
            UserRoleAccess::DIRECTOR_ROLES,
        )));
    }

    public static function canSeePreparePrices(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(self::preparePriceRoles());
    }

    public static function tenderHasApprovedOutgoingOffer(?int $tenderId): bool
    {
        if (! $tenderId || ! Schema::hasTable('tender_ponudas')) {
            return false;
        }

        return TenderPonuda::query()
            ->where('tender_id', $tenderId)
            ->where('prihvacena', 'da')
            ->exists();
    }

    /** Predmer na konačno odobrenoj izlaznoj ponudi, za korisnika koji ne vidi cene. */
    public static function hidePricesOnApprovedOffer(?User $user, ?int $tenderId): bool
    {
        return self::tenderHasApprovedOutgoingOffer($tenderId)
            && ! self::canSeePrices($user);
    }
}
