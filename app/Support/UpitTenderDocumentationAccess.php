<?php

namespace App\Support;

use App\Models\CommunicationPlan;
use App\Models\Project;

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
     * Članovi tima na projektu koji dobijaju pristup tenderskoj dokumentaciji pri slanju upita.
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

        $rows = CommunicationPlan::query()
            ->where('project_id', $project->id)
            ->where('inactive', false)
            ->with('user')
            ->get();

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

            if (! $matchesPosition && ! $matchesUserRole) {
                continue;
            }

            $email = trim((string) ($row->email ?? ''));
            if ($email === '' && $user) {
                $email = trim((string) ($user->email ?? ''));
            }
            if ($email === '') {
                continue;
            }

            $key = mb_strtolower($email);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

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
