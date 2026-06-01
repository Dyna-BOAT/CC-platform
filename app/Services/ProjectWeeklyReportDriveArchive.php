<?php

namespace App\Services;

use App\Http\Adapter\ProjectStorage;
use App\Models\Project;
use App\Models\ProjectWeeklyReport;
use Illuminate\Support\Str;

class ProjectWeeklyReportDriveArchive
{
    public function __construct(
        private ProjectStorage $projectStorage
    ) {}

    /**
     * @return array{path: string, ok: bool, error: ?string}
     */
    public function archive(Project $project, string $localDocxPath, ProjectWeeklyReport $report): array
    {
        if (! $project->google_refresh_token) {
            return ['path' => '', 'ok' => false, 'error' => 'Projekat nema Google Drive autorizaciju.'];
        }

        $base = trim(config('weekly-report.drive_archive_path', '4.0 Izvođenje/4.08 Izveštavanje/4.08.02 Nedeljni izveštaji'), '/');
        $safeName = Str::slug($project->name, '_');
        $week = $report->week_start?->format('Y-m-d') ?? now()->format('Y-m-d');
        $filename = "Nedeljni_izvestaj_{$safeName}_{$week}.docx";
        $drivePath = $base.'/'.$filename;

        try {
            $disk = $this->projectStorage->getDiskForProject($project);
            $disk->put($drivePath, file_get_contents($localDocxPath));

            return ['path' => $drivePath, 'ok' => true, 'error' => null];
        } catch (\Throwable $e) {
            return ['path' => '', 'ok' => false, 'error' => $e->getMessage()];
        }
    }
}
