<?php

namespace App\Support;

use App\Models\CommunicationPlan;
use App\Models\Project;
use App\Models\User;

class UpitTenderDocumentationAccess
{
    /** @var list<string> */
    public const TP_REFERENT_POSITIONS = [
        'Referent tehnicke pripreme',
        'Referent tehničke pripreme',
    ];

    /** @var list<string> Rukovodioci projekta na matrici komunikacije */
    public const PROJECT_LEAD_POSITIONS = [
        'Menadžer projekta',
        'Menadzer projekta',
        'Project Manager',
        'PM',
        'Koordinator projekta',
    ];

    /**
     * Pristup tenderskoj dokumentaciji pri slanju upita.
     * Koordinator radova nema pristup. Ostali ga imaju samo ako su u tenderskom timu, osim rukovodioca.
     */
    public static function grantsOnSend(bool $inTenderTeam, bool $isRukovodilac, bool $isKoordinatorRadova): bool
    {
        if ($isKoordinatorRadova) {
            return false;
        }

        return $inTenderTeam || $isRukovodilac;
    }

    /**
     * Članovi koji dobijaju pristup tenderskoj dokumentaciji pri slanju upita.
     *
     * @return list<array{name: string, email: string, position: string, user_id: int|null}>
     */
    public static function recipientsForProject(?Project $project): array
    {
        if (! $project) {
            return [];
        }

        $allowedPositions = array_map(
            fn ($p) => mb_strtolower(trim($p)),
            array_merge(self::TP_REFERENT_POSITIONS, self::PROJECT_LEAD_POSITIONS)
        );

        $tenderId = (int) ($project->tender_id ?? 0);
        $rows = CommunicationPlan::query()
            ->where('inactive', false)
            ->where(function ($query) use ($project, $tenderId) {
                $query->where('project_id', $project->id);
                if ($tenderId > 0) {
                    $query->orWhere('tender_id', $tenderId);
                }
            })
            ->with('user')
            ->get();

        $teamUserIds = [];
        $teamEmails = [];
        if ($tenderId > 0) {
            foreach ($rows as $teamRow) {
                if ((int) ($teamRow->tender_id ?? 0) !== $tenderId) {
                    continue;
                }
                if ($teamRow->user_id) {
                    $teamUserIds[(int) $teamRow->user_id] = true;
                }
                $teamEmail = mb_strtolower(trim((string) ($teamRow->email ?? '')));
                if ($teamEmail === '' && $teamRow->user) {
                    $teamEmail = mb_strtolower(trim((string) ($teamRow->user->email ?? '')));
                }
                if ($teamEmail !== '') {
                    $teamEmails[$teamEmail] = true;
                }
            }
        }

        $seen = [];
        $out = [];

        foreach ($rows as $row) {
            $position = mb_strtolower(trim((string) ($row->position ?? '')));
            $user = $row->user;

            $matchesPosition = in_array($position, $allowedPositions, true);
            $matchesUserRole = $user && (
                $user->hasAnyRole(self::TP_REFERENT_POSITIONS)
                || $user->hasAnyRole(self::PROJECT_LEAD_POSITIONS)
            );
            $isRukovodilac = self::personIsRukovodilac($user, (string) ($row->position ?? ''));
            if (! $matchesPosition && ! $matchesUserRole && ! $isRukovodilac) {
                continue;
            }

            $email = trim((string) ($row->email ?? ''));
            if ($email === '' && $user) {
                $email = trim((string) ($user->email ?? ''));
            }
            if ($email === '') {
                continue;
            }

            $emailKey = mb_strtolower($email);
            $inTenderTeam = ($user && isset($teamUserIds[(int) $user->id]))
                || isset($teamEmails[$emailKey]);
            if (! self::grantsOnSend(
                $inTenderTeam,
                $isRukovodilac,
                self::personIsKoordinatorRadova($user, (string) ($row->position ?? ''))
            )) {
                continue;
            }

            if (isset($seen[$emailKey])) {
                continue;
            }
            $seen[$emailKey] = true;

            $name = trim((string) ($row->name ?? ''));
            if ($name === '' && $user) {
                $name = trim((string) ($user->name ?? ''));
            }

            $out[] = [
                'name' => $name !== '' ? $name : $email,
                'email' => $email,
                'position' => (string) ($row->position ?? ''),
                'user_id' => $row->user_id ? (int) $row->user_id : null,
            ];
        }

        usort($out, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    private static function personIsKoordinatorRadova(?User $user, string $position): bool
    {
        if (self::textIsKoordinatorRadova($position)) {
            return true;
        }
        if (! $user) {
            return false;
        }
        foreach ($user->getRoleNames() as $name) {
            if (self::textIsKoordinatorRadova((string) $name)) {
                return true;
            }
        }

        return false;
    }

    private static function personIsRukovodilac(?User $user, string $position): bool
    {
        if (self::textIsRukovodilac($position)) {
            return true;
        }
        if (! $user) {
            return false;
        }
        foreach ($user->getRoleNames() as $name) {
            if (self::textIsRukovodilac((string) $name)) {
                return true;
            }
        }

        return false;
    }

    private static function textIsKoordinatorRadova(string $value): bool
    {
        return str_contains(TenderDepartmentRoles::normalize($value), 'koordinator radova');
    }

    private static function textIsRukovodilac(string $value): bool
    {
        return str_starts_with(TenderDepartmentRoles::normalize($value), 'rukovodilac');
    }

    /**
     * @return list<string>
     */
    public static function recipientEmailsForProject(?Project $project): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (array $r) => trim((string) ($r['email'] ?? '')),
            self::recipientsForProject($project)
        ))));
    }
}
