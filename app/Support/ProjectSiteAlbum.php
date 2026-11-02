<?php

namespace App\Support;

use App\Models\CommunicationPlan;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProjectSiteAlbum
{
    /**
     * Rukovodioci radova na gradilištu AG sa matrice ovog projekta
     * (povezani nalog ili isti e-mail kao na matrici).
     *
     * @return Collection<int, User>
     */
    public static function leads(Project $project): Collection
    {
        $rows = self::activeMatrixRows($project);
        $userIds = [];
        $emails = [];

        foreach ($rows as $row) {
            if (! self::rowIsAgLeadCandidate($row)) {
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

        $userIds = array_values(array_unique(array_filter($userIds)));
        $emails = array_values(array_unique(array_filter($emails)));
        if ($userIds === [] && $emails === []) {
            return collect();
        }

        $users = User::query()
            ->with('roles')
            ->where(function ($q) use ($userIds, $emails) {
                if ($userIds !== []) {
                    $q->whereIn('id', $userIds);
                }
                if ($emails !== []) {
                    if ($userIds === []) {
                        $q->whereIn(DB::raw('LOWER(email)'), $emails);
                    } else {
                        $q->orWhereIn(DB::raw('LOWER(email)'), $emails);
                    }
                }
            })
            ->get()
            ->keyBy('id');

        $leads = collect();
        foreach ($rows as $row) {
            if (! self::rowIsAgLeadCandidate($row)) {
                continue;
            }
            $user = self::resolveRowUser($row, $users);
            if ($user) {
                $leads->put((int) $user->id, $user);
            }
        }

        return $leads->values();
    }

    public static function isLead(User $user): bool
    {
        return PodizvodjacKontaktDirectoryAccess::isAgSiteLead($user);
    }

    /**
     * Da li ovaj nalog sme da puni album (svoj) za dati projekat.
     * Bez projekta: samo AG Spatie uloga. Sa projektom: Spatie ili red na matrici.
     */
    public static function canFillAlbum(User $viewer, ?Project $project): bool
    {
        if (self::isLead($viewer)) {
            return true;
        }
        if (! $project) {
            return false;
        }

        return self::isLeadOnProject($viewer, $project);
    }

    /**
     * Da li je korisnik rukovodilac AG na matrici ovog projekta.
     */
    public static function isLeadOnProject(User $viewer, Project $project): bool
    {
        if (self::leads($project)->contains(fn (User $u) => (int) $u->id === (int) $viewer->id)) {
            return true;
        }

        // Direktna provera matrice (i kad User nije prošao raniji filter / nije aktivan flag).
        $email = mb_strtolower(trim((string) $viewer->email));
        $rows = self::activeMatrixRows($project)
            ->filter(function (CommunicationPlan $row) use ($viewer, $email) {
                if ((int) $row->user_id === (int) $viewer->id) {
                    return true;
                }

                return $email !== '' && mb_strtolower(trim((string) $row->email)) === $email;
            });

        foreach ($rows as $row) {
            if (self::rowLooksLikeAgSiteLead($row) || self::isLead($viewer)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Čiji se album prikazuje.
     * - Ko sme da puni → uvek svoj album.
     * - Ostali na projektu → prvi rukovodilac sa matrice (pregled).
     */
    public static function owner(User $viewer, ?Project $project): ?User
    {
        if (self::canFillAlbum($viewer, $project)) {
            return $viewer;
        }
        if (! $project) {
            return $viewer;
        }

        return self::leads($project)->first();
    }

    /**
     * @return Collection<int, CommunicationPlan>
     */
    private static function activeMatrixRows(Project $project): Collection
    {
        return CommunicationPlan::query()
            ->where('project_id', $project->id)
            ->where(function ($q) {
                $q->whereNull('inactive')->orWhere('inactive', 0)->orWhere('inactive', false);
            })
            ->with(['user.roles'])
            ->get();
    }

    private static function rowIsAgLeadCandidate(CommunicationPlan $row): bool
    {
        return self::rowLooksLikeAgSiteLead($row) || ($row->user && self::isLead($row->user));
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private static function resolveRowUser(CommunicationPlan $row, Collection $users): ?User
    {
        if ($row->user_id && $users->has((int) $row->user_id)) {
            return $users->get((int) $row->user_id);
        }
        $email = mb_strtolower(trim((string) ($row->email ?: '')));
        if ($email === '') {
            return $row->user;
        }

        return $users->first(
            fn (User $u) => mb_strtolower(trim((string) $u->email)) === $email
        ) ?: $row->user;
    }

    private static function rowLooksLikeAgSiteLead(CommunicationPlan $row): bool
    {
        $label = self::normalize(
            trim((string) $row->position.' '.(string) $row->contributor_role)
        );

        if ($label === '') {
            return false;
        }

        foreach (PodizvodjacKontaktDirectoryAccess::AG_SITE_LEAD_ROLES as $role) {
            if (str_contains($label, self::normalize($role))) {
                return true;
            }
        }

        $hasRukovodilac = str_contains($label, 'rukovodilac');
        $hasGradiliste = str_contains($label, 'gradili') || str_contains($label, 'gradilist');
        $hasAg = preg_match('/(^|[^a-z])ag([^a-z]|$)/u', $label) === 1;
        $hasRadova = str_contains($label, 'radova') || str_contains($label, 'radove');

        if ($hasRukovodilac && $hasGradiliste) {
            return true;
        }
        if ($hasRukovodilac && $hasAg && $hasRadova) {
            return true;
        }

        return false;
    }

    private static function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = strtr($value, [
            'š' => 's', 'đ' => 'dj', 'č' => 'c', 'ć' => 'c', 'ž' => 'z',
        ]);

        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }
}
