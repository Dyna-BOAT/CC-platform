<?php

namespace App\Support;

use App\Models\CommunicationPlan;
use App\Models\ListaPonuda;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Primaoci obaveštenja o životnom ciklusu upita:
 * Rukovodilac radova na gradilištu AG, koordinator projekta i admin.
 */
class ListaUpitStakeholderRecipients
{
    /**
     * @return Collection<int, User>
     */
    public static function forLista(ListaPonuda $lista): Collection
    {
        $lista->loadMissing(['project', 'tender.project']);

        $projectId = (int) ($lista->project_id
            ?: $lista->project?->id
            ?: $lista->tender?->project?->id
            ?: 0);
        $tenderId = (int) ($lista->tender_id ?? 0);

        $users = collect()
            ->concat(self::fromMatrix($projectId, $tenderId))
            ->concat(self::usersWithRoles(PodizvodjacKontaktDirectoryAccess::AG_SITE_LEAD_ROLES))
            ->concat(self::usersWithRoles(['Koordinator projekta']))
            ->concat(self::usersWithRoles(['admin', 'superadmin']));

        $query = User::query()->whereIn('id', $users->pluck('id')->unique()->filter()->all());
        if (Schema::hasColumn('users', 'is_active')) {
            $query->where('is_active', true);
        }

        return $query->get()->unique('id')->values();
    }

    /**
     * @return Collection<int, User>
     */
    private static function fromMatrix(int $projectId, int $tenderId): Collection
    {
        if ($projectId <= 0 && $tenderId <= 0) {
            return collect();
        }

        $siteRoles = PodizvodjacKontaktDirectoryAccess::AG_SITE_LEAD_ROLES;

        $rows = CommunicationPlan::query()
            ->with('user.roles')
            ->where(function ($q) {
                $q->whereNull('inactive')->orWhere('inactive', 0)->orWhere('inactive', false);
            })
            ->where(function ($q) use ($projectId, $tenderId) {
                if ($projectId > 0) {
                    $q->where('project_id', $projectId);
                }
                if ($tenderId > 0) {
                    $projectId > 0
                        ? $q->orWhere('tender_id', $tenderId)
                        : $q->where('tender_id', $tenderId);
                }
            })
            ->get();

        $userIds = [];
        $emails = [];
        foreach ($rows as $row) {
            if (! self::rowIsStakeholder($row, $siteRoles)) {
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
            ->get()
            ->unique('id')
            ->values();
    }

    /**
     * @param  list<string>  $siteRoles
     */
    private static function rowIsStakeholder(CommunicationPlan $row, array $siteRoles): bool
    {
        $label = mb_strtolower(trim((string) $row->position.' '.$row->contributor_role));

        if (str_contains($label, 'koordinator projekta')) {
            return true;
        }
        if (str_contains($label, 'rukovodilac radova') || (str_contains($label, 'gradili') && str_contains($label, 'ag'))) {
            return true;
        }

        $user = $row->user;
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['Koordinator projekta'])) {
            return true;
        }

        return $user->hasAnyRole($siteRoles) || PodizvodjacKontaktDirectoryAccess::isAgSiteLead($user);
    }

    /**
     * @param  list<string>  $roles
     * @return Collection<int, User>
     */
    private static function usersWithRoles(array $roles): Collection
    {
        $existing = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $roles)
            ->pluck('name')
            ->map(fn ($n) => (string) $n)
            ->all();

        if ($existing === []) {
            return collect();
        }

        return User::role($existing)->get();
    }
}
