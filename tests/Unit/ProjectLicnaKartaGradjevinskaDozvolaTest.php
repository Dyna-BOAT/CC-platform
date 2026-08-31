<?php

namespace Tests\Unit;

use App\Models\Project;
use App\Support\ProjectLicnaKartaGradjevinskaDozvola;
use Tests\TestCase;

class ProjectLicnaKartaGradjevinskaDozvolaTest extends TestCase
{
    public function test_folder_paths_include_opsta_dokumentacija_and_administracija(): void
    {
        $paths = ProjectLicnaKartaGradjevinskaDozvola::folderPaths();

        $this->assertContains('800 Opšta dokumentacija/Građevinska dozvola', $paths);
        $this->assertContains('000 Administracija/060 Dozvole/Građevinska dozvola', $paths);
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
