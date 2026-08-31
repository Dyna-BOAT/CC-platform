<?php

namespace Tests\Unit;

use App\Models\Project;
use App\Support\ProjectLicnaKartaGradjevinskaDozvola;
use Tests\TestCase;

class ProjectLicnaKartaGradjevinskaDozvolaTest extends TestCase
{
    public function test_folder_paths_use_administracija_dozvole(): void
    {
        $paths = ProjectLicnaKartaGradjevinskaDozvola::folderPaths();

        $this->assertSame([
            '1.0 Administracija/1.06 Dozvole/1.06.1 Građevinska dozvola',
            '1.0 Administracija/1.06 Dozvole',
        ], $paths);
    }

    public function test_resolve_is_empty_when_project_has_no_drive_token(): void
    {
        $project = new Project([
            'name' => 'Test',
            'google_refresh_token' => null,
            'google_folder_id' => null,
        ]);
        $project->id = 1;

        $resolved = ProjectLicnaKartaGradjevinskaDozvola::resolve($project);

        $this->assertSame([], $resolved['files']);
        $this->assertSame([], $resolved['folders']);
    }
}
