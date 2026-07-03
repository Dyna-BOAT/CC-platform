<?php

namespace App\Services\ProjectAssistant;

use App\Models\Project;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ProjectAssistantContextSessionStore
{
    public function create(Project $project): array
    {
        $token = (string) Str::uuid();
        $version = $this->currentVersion($project->id);
        $context = app(ProjectDeadlineContextBuilder::class)->buildFresh($project);
        $ttl = (int) config('assistant.session_ttl', 3600);

        $payload = [
            'context' => $context,
            'version' => $version,
            'created_at' => now()->toIso8601String(),
        ];

        Cache::put($this->sessionKey($project->id, $token), $payload, $ttl);

        return ['token' => $token, 'context' => $context, 'version' => $version];
    }

    public function get(Project $project, string $token): ?array
    {
        $payload = Cache::get($this->sessionKey($project->id, $token));
        if (! is_array($payload) || ! isset($payload['context'])) {
            return null;
        }

        if ((int) ($payload['version'] ?? 0) < $this->currentVersion($project->id)) {
            return null;
        }

        return $payload;
    }

    public function getOrRebuild(Project $project, string $token): ?array
    {
        $existing = $this->get($project, $token);
        if ($existing) {
            return $existing;
        }

        return null;
    }

    public function bumpVersion(int $projectId): void
    {
        $key = $this->versionKey($projectId);
        $current = (int) Cache::get($key, 0);
        Cache::forever($key, $current + 1);
        Cache::forget('project_deadline_context_'.$projectId);
    }

    public function invalidateProject(int $projectId): void
    {
        $this->bumpVersion($projectId);
        Cache::forget('assistant_drive_index_'.$projectId);
    }

    public function currentVersion(int $projectId): int
    {
        return (int) Cache::get($this->versionKey($projectId), 0);
    }

    private function sessionKey(int $projectId, string $token): string
    {
        return 'assistant_ctx:'.$projectId.':'.$token;
    }

    private function versionKey(int $projectId): string
    {
        return 'assistant_ctx_version:'.$projectId;
    }
}
