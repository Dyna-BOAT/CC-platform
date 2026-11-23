<?php

namespace App\Support;

use App\Models\Tender;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class TenderListVisibility
{
    /** @var list<string> */
    private const VIEW_ALL_ROLES = [
        'admin',
        'superadmin',
        'Direktor',
        'direktor',
        'Izvrsni direktor',
        'izvrsni direktor',
        'Operativni direktor',
    ];

    public static function userSeesAll(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return TechnicalDirectorRoles::seesAllTendersAndProjects($user)
            || $user->hasAnyRole(self::VIEW_ALL_ROLES);
    }

    /**
     * @param  Builder<Tender>  $query
     */
    public static function applyToQuery(Builder $query, User $user): void
    {
        if (self::userSeesAll($user)) {
            return;
        }

        $query->where(function (Builder $q) use ($user) {
            $q->where('created_by', $user->id);
            $q->orWhere(function (Builder $sub) use ($user) {
                // Referent TP: samo tim za dokumentaciju — ne sektor rukovodioca TP.
                if (TenderTeamAccess::requiresDocumentationTeamForTenderAccess($user)) {
                    self::applyMatrixOnlyScope($sub, $user);
                } elseif (TenderSektori::userIsRspTp($user)) {
                    self::applyRspTpScope($sub, $user);
                } else {
                    self::applyMatrixOnlyScope($sub, $user);
                }
            });
        });
    }

    public static function userCanView(?User $user, Tender $tender): bool
    {
        if (! $user) {
            return false;
        }

        if (self::userSeesAll($user)) {
            return true;
        }

        if ((int) ($tender->created_by ?? 0) === (int) $user->id) {
            return true;
        }

        if (TenderTeamAccess::requiresDocumentationTeamForTenderAccess($user)) {
            return TenderTeamAccess::userInTenderTeam($user, $tender);
        }

        if (TenderSektori::userIsRspTp($user)) {
            if (TenderTeamAccess::userInTenderTeam($user, $tender)) {
                return true;
            }

            return TenderSektori::isConcreteUserSektor($user->sektor ?? null)
                && TenderSektori::tenderMatchesUserSektor($tender, $user->sektor ?? null);
        }

        return TenderTeamAccess::userInTenderTeam($user, $tender);
    }

    /**
     * @param  Builder<Tender>  $query
     */
    private static function applyRspTpScope(Builder $query, User $user): void
    {
        $query->where(function (Builder $q) use ($user) {
            $q->whereHas('teamMembers', function (Builder $tm) use ($user) {
                self::applyCommunicationMatrixConstraints($tm, $user);
            });
            if (TenderSektori::isConcreteUserSektor($user->sektor ?? null)) {
                $q->orWhere(function (Builder $q2) use ($user) {
                    TenderSektori::scopeTenderMatchesUserSektor($q2, $user->sektor);
                });
            }
        });
    }

    /**
     * @param  Builder<Tender>  $query
     */
    private static function applyMatrixOnlyScope(Builder $query, User $user): void
    {
        $query->whereHas('teamMembers', function (Builder $q) use ($user) {
            self::applyCommunicationMatrixConstraints($q, $user);
        });
    }

    /**
     * @param  Builder<\App\Models\CommunicationPlan>  $query
     */
    private static function applyCommunicationMatrixConstraints(Builder $query, User $user): void
    {
        $email = mb_strtolower(trim((string) $user->email));
        $query->where('inactive', false)
            ->where(function (Builder $q) use ($user, $email) {
                $q->where('user_id', $user->id);
                if ($email !== '') {
                    $q->orWhereRaw('LOWER(email) = ?', [$email]);
                }
            });
    }
}
