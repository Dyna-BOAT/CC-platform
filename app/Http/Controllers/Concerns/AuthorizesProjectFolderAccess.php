<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Project;
use App\Support\ProjectFolderAccess;

trait AuthorizesProjectFolderAccess
{
    protected function authorizeProjectFolderAccess(Project $project, string $folderPath = ''): void
    {
        ProjectFolderAccess::authorize(auth()->user(), $project, $folderPath);
    }
}
