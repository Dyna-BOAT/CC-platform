<?php

namespace App\Services\AI\Chat;

use App\Models\CommunicationPlan;
use App\Models\Project;
use Illuminate\Support\Collection;

/**
 * Deterministički odgovori o ulogama na projektu iz matrice komunikacije.
 */
class ProjectTeamRoleAnswer
{
    /**
     * @return array{key: string, label: string}|null
     */
    public function detectRole(string $question): ?array
    {
        $q = mb_strtolower(trim($question));
        if ($q === '') {
            return null;
        }

        if (preg_match('/\b(project\s*man\w*|\bpm\b|menad[zž]er\s+projekta|rukovodilac\s+projekta)\b/u', $q)
            || preg_match('/ko\s+(je|su)\s+.*(project\s*man\w*|\bpm\b)/u', $q)) {
            return ['key' => 'pm', 'label' => 'Project Manager'];
        }

        if (preg_match('/koordinator\s+projekta/u', $q)) {
            return ['key' => 'koordinator', 'label' => 'Koordinator projekta'];
        }

        if (preg_match('/\binvestitor/u', $q)) {
            return ['key' => 'investitor', 'label' => 'Investitor'];
        }

        if (preg_match('/\bprojektant/u', $q)) {
            return ['key' => 'projektant', 'label' => 'Projektant'];
        }

        if (preg_match('/\bnadz?or\b|\bnadyor\b/u', $q)) {
            return ['key' => 'nadzor', 'label' => 'Nadzor'];
        }

        if (preg_match('/izvo[dđ]a[cč]/u', $q) && ! preg_match('/podizvo/u', $q)) {
            return ['key' => 'izvodjac', 'label' => 'Izvođač'];
        }

        if (preg_match('/matric\w*\s+komunikacij|tim\s+(na\s+)?projekt|ko\s+(je|su)\s+na\s+projekt|pregled\s+tim|lista\s+tim/u', $q)) {
            return ['key' => 'tim', 'label' => 'Tim (matrica komunikacije)'];
        }

        return null;
    }

    public function isTeamRoleQuestion(string $question): bool
    {
        return $this->detectRole($question) !== null;
    }

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string}
     */
    public function answer(Project $project, string $question): array
    {
        $role = $this->detectRole($question);
        if ($role === null) {
            return [
                'answer' => 'Nisam prepoznao ulogu. Pitajte npr. „Ko je Project Manager?”, „Ko je investitor?”, „Ko je projektant?” ili „Prikaži matricu komunikacije”.',
                'sources' => [],
                'context_used' => false,
                'agent' => 'team',
            ];
        }

        $members = $this->activeMembers($project);

        if ($role['key'] === 'tim') {
            return $this->teamListResponse($project, $members);
        }

        $matched = $this->filterByRole($members, $role['key']);
        $answer = $this->formatRoleAnswer($project, $role, $matched);

        return [
            'answer' => $answer,
            'sources' => [[
                'id' => 'communication_plans:'.$project->id.':'.$role['key'],
                'text' => $answer,
                'score' => 1.0,
                'metadata' => [
                    'source' => 'communication_plans',
                    'document_type' => 'team_role',
                    'role' => $role['key'],
                    'role_label' => $role['label'],
                    'count' => $matched->count(),
                ],
            ]],
            'context_used' => $matched->isNotEmpty() || $this->hasProjectFallback($project, $role['key']),
            'agent' => 'team',
        ];
    }

    /**
     * @return Collection<int, CommunicationPlan>
     */
    private function activeMembers(Project $project): Collection
    {
        return CommunicationPlan::query()
            ->where('project_id', $project->id)
            ->where(function ($q) {
                $q->where('inactive', false)->orWhereNull('inactive');
            })
            ->orderBy('contributor_role')
            ->orderBy('position')
            ->orderBy('name')
            ->get(['id', 'name', 'company_name', 'contributor_role', 'position', 'email', 'phone']);
    }

    /**
     * @param  Collection<int, CommunicationPlan>  $members
     * @return Collection<int, CommunicationPlan>
     */
    private function filterByRole(Collection $members, string $roleKey): Collection
    {
        return $members->filter(function (CommunicationPlan $m) use ($roleKey) {
            $contributor = mb_strtolower(trim((string) ($m->contributor_role ?? '')));
            $position = mb_strtolower(trim((string) ($m->position ?? '')));

            return match ($roleKey) {
                'pm' => preg_match('/project\s*manager|\bpm\b|menad[zž]er\s+projekta|rukovodilac\s+projekta/u', $position) === 1
                    || preg_match('/project\s*manager|\bpm\b/u', $contributor) === 1,
                'koordinator' => preg_match('/koordinator\s+projekta/u', $position) === 1,
                'investitor' => str_contains($contributor, 'investitor'),
                'projektant' => str_contains($contributor, 'projektant'),
                'nadzor' => str_contains($contributor, 'nadzor'),
                'izvodjac' => preg_match('/izvodjac|izvođač|glavni\s+izvo/u', $contributor) === 1,
                default => false,
            };
        })->values();
    }

    /**
     * @param  array{key: string, label: string}  $role
     * @param  Collection<int, CommunicationPlan>  $matched
     */
    private function formatRoleAnswer(Project $project, array $role, Collection $matched): string
    {
        if ($matched->isNotEmpty()) {
            $lines = ["{$role['label']} na projektu \"{$project->name}\" (iz matrice komunikacije):", ''];
            foreach ($matched as $m) {
                $lines[] = '- '.$this->formatMemberLine($m);
            }

            return implode("\n", $lines);
        }

        $fallback = $this->projectFallback($project, $role['key']);
        if ($fallback !== null) {
            return "{$role['label']} na projektu \"{$project->name}\":\n- {$fallback}\n\n"
                .'(Nije pronađen aktivan unos u matrici komunikacije za ovu ulogu — prikazan je podatak sa kartice projekta.)';
        }

        return "U matrici komunikacije nema aktivnog unosa za ulogu „{$role['label']}” na projektu \"{$project->name}\". "
            .'Proverite matricu komunikacije projekta.';
    }

    /**
     * @param  Collection<int, CommunicationPlan>  $members
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string}
     */
    private function teamListResponse(Project $project, Collection $members): array
    {
        if ($members->isEmpty()) {
            $answer = "Matrica komunikacije za projekat \"{$project->name}\" je prazna (nema aktivnih članova).";

            return [
                'answer' => $answer,
                'sources' => [],
                'context_used' => false,
                'agent' => 'team',
            ];
        }

        $lines = ["Tim na projektu \"{$project->name}\" (matrica komunikacije, {$members->count()} aktivnih):", ''];
        foreach ($members as $m) {
            $lines[] = '- '.$this->formatMemberLine($m);
        }

        $answer = implode("\n", $lines);

        return [
            'answer' => $answer,
            'sources' => [[
                'id' => 'communication_plans:'.$project->id.':tim',
                'text' => mb_substr($answer, 0, 1200),
                'score' => 1.0,
                'metadata' => [
                    'source' => 'communication_plans',
                    'document_type' => 'team_matrix',
                    'count' => $members->count(),
                ],
            ]],
            'context_used' => true,
            'agent' => 'team',
        ];
    }

    private function formatMemberLine(CommunicationPlan $m): string
    {
        $name = trim((string) ($m->name ?? '')) ?: '—';
        $parts = [$name];

        $role = trim((string) ($m->contributor_role ?? ''));
        $position = trim((string) ($m->position ?? ''));
        if ($role !== '') {
            $parts[] = $role;
        }
        if ($position !== '' && mb_strtolower($position) !== mb_strtolower($role)) {
            $parts[] = $position;
        }

        $company = trim((string) ($m->company_name ?? ''));
        if ($company !== '') {
            $parts[] = $company;
        }

        $contacts = [];
        if (filled($m->email)) {
            $contacts[] = (string) $m->email;
        }
        if (filled($m->phone)) {
            $contacts[] = (string) $m->phone;
        }
        if ($contacts !== []) {
            $parts[] = implode(', ', $contacts);
        }

        return implode(' — ', $parts);
    }

    private function hasProjectFallback(Project $project, string $roleKey): bool
    {
        return $this->projectFallback($project, $roleKey) !== null;
    }

    private function projectFallback(Project $project, string $roleKey): ?string
    {
        return match ($roleKey) {
            'investitor' => filled($project->investitor) ? trim((string) $project->investitor) : null,
            'projektant' => filled($project->projektant) ? trim((string) $project->projektant) : null,
            default => null,
        };
    }
}
