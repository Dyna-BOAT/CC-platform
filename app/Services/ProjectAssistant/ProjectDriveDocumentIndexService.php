<?php

namespace App\Services\ProjectAssistant;

use App\Http\Adapter\ProjectStorage;
use App\Models\Project;
use App\Support\ProjectAssistantAccess;
use Illuminate\Support\Facades\Cache;

class ProjectDriveDocumentIndexService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function getIndex(Project $project, bool $refresh = false): array
    {
        $key = $this->cacheKey($project->id);
        $ttl = (int) config('assistant.drive_index_ttl', 900);

        if ($refresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, $ttl, fn () => $this->scan($project));
    }

    /**
     * @return array<string, mixed>
     */
    public function status(Project $project): array
    {
        $key = $this->cacheKey($project->id);
        return [
            'cached' => Cache::has($key),
            'ttl' => (int) config('assistant.drive_index_ttl', 900),
            'admin_scope' => ProjectAssistantAccess::useAdminScope(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function scan(Project $project): array
    {
        $storage = new ProjectStorage();
        $disk = $storage->getDiskForProject($project);

        $adminScope = ProjectAssistantAccess::useAdminScope();
        $roots = $adminScope
            ? ['']
            : array_values(array_unique(array_filter((array) config('assistant.report_drive_paths', []))));

        if ($roots === []) {
            $roots = [''];
        }

        $budget = max(1, (int) config('assistant.drive_scan_max_seconds', 6));
        $deadline = microtime(true) + $budget;
        $index = [];
        $visited = [];

        foreach ($roots as $root) {
            $stack = [trim((string) $root, '/')];
            while ($stack !== []) {
                if (microtime(true) >= $deadline) {
                    break 2;
                }

                $path = array_pop($stack);
                if (isset($visited[$path])) {
                    continue;
                }
                $visited[$path] = true;

                try {
                    $contents = $disk->listContents($path ?: '', false) ?? [];
                } catch (\Throwable) {
                    continue;
                }

                foreach ($contents as $item) {
                    $itemPath = (string) $item->path();
                    if ($item->type() === 'dir') {
                        $stack[] = $itemPath;
                        continue;
                    }
                    if ($item->type() !== 'file') {
                        continue;
                    }

                    $index[] = [
                        'name' => basename($itemPath),
                        'path' => $itemPath,
                        'modified' => method_exists($item, 'lastModified') ? $item->lastModified() : null,
                    ];
                }
            }
        }

        return $index;
    }

    private function cacheKey(int $projectId): string
    {
        return "assistant_drive_index:{$projectId}";
    }
}
