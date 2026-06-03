<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Keš liste foldera na disku projekta (TTL ~120s u ProjectController).
 * bump() poništava sve postojeće unose odjednom (nova verzija u ključu).
 */
class ProjectFolderCache
{
    public const VERSION_KEY = 'project_folder_cache_version';

    public const TTL_SECONDS = 120;

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    public static function bump(): int
    {
        $next = self::version() + 1;
        Cache::forever(self::VERSION_KEY, $next);

        return $next;
    }

    public static function key(int $projectId, ?string $path = null): string
    {
        $normalized = trim((string) $path, '/');
        if ($normalized === '') {
            $normalized = 'root';
        }

        return 'project:' . $projectId . ':folder:v2:' . self::version() . ':' . $normalized;
    }

    public static function forget(int $projectId, ?string $path = null): void
    {
        Cache::forget(self::key($projectId, $path));
    }
}
