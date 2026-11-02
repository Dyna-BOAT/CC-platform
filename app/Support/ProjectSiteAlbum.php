<?php

namespace App\Support;

use App\Models\CommunicationPlan;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
        $rows = CommunicationPlan::query()
            ->where('project_id', $project->id)
            ->where(function ($q) {
                $q->whereNull('inactive')->orWhere('inactive', 0)->orWhere('inactive', false);
            })
            ->with(['user.roles'])
            ->get();

        $userIds = [];
        $emails = [];

        foreach ($rows as $row) {
            $userIsLead = $row->user && self::isLead($row->user);
            $rowIsLead = self::rowLooksLikeAgSiteLead($row);
            if (! $userIsLead && ! $rowIsLead) {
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

        $query = User::query()->with('roles');
        if (Schema::hasColumn('users', 'is_active')) {
            $query->where(function ($q) {
                $q->where('is_active', true)->orWhereNull('is_active');
            });
        }

        $query->where(function ($q) use ($userIds, $emails) {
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
        });

        $users = $query->get()->keyBy('id');
        $leads = collect();

        foreach ($rows as $row) {
            $userIsLead = $row->user && self::isLead($row->user);
            $rowIsLead = self::rowLooksLikeAgSiteLead($row);
            if (! $userIsLead && ! $rowIsLead) {
                continue;
            }

            $user = null;
            if ($row->user_id && $users->has((int) $row->user_id)) {
                $user = $users->get((int) $row->user_id);
            } else {
                $email = mb_strtolower(trim((string) ($row->email ?: '')));
                if ($email !== '') {
                    $user = $users->first(
                        fn (User $u) => mb_strtolower(trim((string) $u->email)) === $email
                    );
                }
            }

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
     * Da li je korisnik rukovodilac AG na matrici ovog projekta.
     */
    public static function isLeadOnProject(User $viewer, Project $project): bool
    {
        return self::leads($project)->contains(
            fn (User $u) => (int) $u->id === (int) $viewer->id
        );
    }

    /**
     * Čiji se album prikazuje.
     * - Rukovodilac AG (Spatie ili na matrici projekta) uvek vidi/puní svoj album.
     * - Ostali na projektu vide albume rukovodioca sa matrice.
     */
    public static function owner(User $viewer, ?Project $project): ?User
    {
        if (! $project) {
            return $viewer;
        }

        if (self::isLeadOnProject($viewer, $project) || self::isLead($viewer)) {
            return $viewer;
        }

        return self::leads($project)->first();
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

        if ($hasRukovodilac && $hasGradiliste && ($hasAg || $hasRadova)) {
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
