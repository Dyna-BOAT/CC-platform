<?php

namespace App\Support;

use App\Http\Controllers\ProjectController;
use App\Models\Project;
use App\Models\User;

/** Pristup folderima projekta (ista logika kao na stranici Dokumentacija). */
class ProjectFolderAccess
{
    public static function canAccess(?User $user, Project $project, string $folderPath = ''): bool
    {
        if (! $user) {
            return false;
        }

        return app(ProjectController::class)->userCanAccessFolder($user, $folderPath, $project);
    }

    public static function canCreate(?User $user, Project $project, string $folderPath = ''): bool
    {
        if (! $user) {
            return false;
        }

        return app(ProjectController::class)->userCanCreateFolder($user, $folderPath, $project);
    }

    public static function authorize(?User $user, Project $project, string $folderPath = ''): void
    {
        abort_unless(
            self::canAccess($user, $project, $folderPath),
            403,
            'Nemate pristup ovom folderu.'
        );
    }
}
