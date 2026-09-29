<?php

namespace App\Support;

use App\Models\CommunicationPlan;
use App\Models\ListaPonuda;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UpitObradaAccess
{
    /** @var array<string, list<int>> */
    private static array $idsCache = [];

    public static function isAdmin(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'superadmin']);
    }

    public static function canAdjust(ListaPonuda $ponuda, ?User $user = null): bool
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return false;
        }
        if (self::isAdmin($user)) {
            return true;
        }

        return in_array((int) $user->id, self::ids($ponuda, 'tp'), true);
    }

    public static function canRecordInvestor(ListaPonuda $ponuda, ?User $user = null): bool
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return false;
        }
        if (self::isAdmin($user)) {
            return true;
        }

        return in_array((int) $user->id, self::ids($ponuda, 'investitor'), true);
    }

    /**
     * @return Collection<int, User>
     */
    public static function users(ListaPonuda $ponuda, string $kind): Collection
    {
        $ponuda->loadMissing(['project', 'tender']);
        $projectId = (int) ($ponuda->project_id ?? 0);
        $tenderId = (int) ($ponuda->tender_id ?? 0);
        if ($projectId <= 0 && $tenderId <= 0) {
            return collect();
        }

        $rows = CommunicationPlan::query()
            ->with('user')
            ->where('inactive', false)
            ->where(function ($query) use ($projectId, $tenderId) {
                if ($projectId > 0) {
                    $query->where('project_id', $projectId);
                }
                if ($tenderId > 0) {
                    $projectId > 0
                        ? $query->orWhere('tender_id', $tenderId)
                        : $query->where('tender_id', $tenderId);
                }
            })
            ->get();

        $userIds = [];
        $emails = [];
        foreach ($rows as $row) {
            if (! self::rowMatches($row, $kind)) {
                continue;
            }
            if ($row->user_id) {
                $userIds[] = (int) $row->user_id;
            }
            $email = mb_strtolower(trim((string) ($row->email ?: $row->user?->email)));
            if ($email !== '') {
                $emails[] = $email;
            }
        }

        if ($userIds === [] && $emails === []) {
            return collect();
        }

        return User::query()
            ->where(function ($query) use ($userIds, $emails) {
                if ($userIds !== []) {
                    $query->whereIn('id', $userIds);
                }
                if ($emails !== []) {
                    $userIds === []
                        ? $query->whereIn(DB::raw('LOWER(email)'), $emails)
                        : $query->orWhereIn(DB::raw('LOWER(email)'), $emails);
                }
            })
            ->when(
                Schema::hasColumn('users', 'is_active'),
                fn ($query) => $query->where('is_active', true)
            )
            ->get()
            ->unique('id')
            ->values();
    }

    /**
     * @return list<int>
     */
    private static function ids(ListaPonuda $ponuda, string $kind): array
    {
        $key = $kind.':'.(int) ($ponuda->project_id ?? 0).':'.(int) ($ponuda->tender_id ?? 0);
        if (! isset(self::$idsCache[$key])) {
            self::$idsCache[$key] = self::users($ponuda, $kind)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return self::$idsCache[$key];
    }

    private static function rowMatches(CommunicationPlan $row, string $kind): bool
    {
        $position = mb_strtolower(trim((string) $row->position));
        $role = mb_strtolower(trim((string) $row->contributor_role));

        if ($kind === 'investitor') {
            $matches = $role === 'investitor' || $position === 'investitor';

            return $matches || ($row->user && $row->user->hasAnyRole(['investitor']));
        }

        if ($kind === 'nabavka') {
            $matches = in_array($position, ['nabavka', 'referent nabavke'], true);

            return $matches || ($row->user && $row->user->hasAnyRole(['nabavka']));
        }

        $positions = array_map(
            fn (string $name) => mb_strtolower(trim($name)),
            UpitTenderDocumentationAccess::TP_REFERENT_POSITIONS
        );
        $matches = in_array($position, $positions, true);

        return $matches || ($row->user && $row->user->hasAnyRole(UpitTenderDocumentationAccess::TP_REFERENT_POSITIONS));
    }
}
