<?php

namespace App\Services;

use App\Http\Adapter\ProjectStorage;
use App\Models\Alarm;
use App\Models\CommunicationPlan;
use App\Models\DinamikaIzvodjenja;
use App\Models\File;
use App\Models\IfcModel;
use App\Models\Nalog;
use App\Models\PlanNabavka;
use App\Models\PlanUgovaranja;
use App\Models\Project;
use App\Models\ProjectFolder;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProjectDocumentationStatsService
{
    public function __construct(
        private ProjectStorage $projectStorage
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Project $project): array
    {
        $drive = $this->buildDriveSection($project);
        $database = $this->buildDatabaseSection($project);

        return [
            'generated_at' => now()->toIso8601String(),
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'google_folder_id' => $project->google_folder_id,
            ],
            'drive' => $drive,
            'database' => $database,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDriveSection(Project $project): array
    {
        $out = [
            'ok' => false,
            'error' => null,
            'warning' => null,
            'root_mode' => null,
            'files_total' => 0,
            'folders_total' => 0,
            'top_level' => [],
        ];

        try {
            $disk = $this->projectStorage->getDiskForProject($project);
            if (! $project->google_folder_id) {
                // In this codebase, listing can still work even if google_folder_id is empty (adapter root).
                // We keep it explicit so we don't confuse "project root" with "Drive root".
                $out['warning'] = 'Projekat nema podešen google_folder_id; Drive brojevi su izračunati od root-a koji ProjectStorage/adapter trenutno koristi.';
                $out['root_mode'] = 'adapter_root';
            } else {
                $out['root_mode'] = 'project_google_folder_id';
            }
            $out['ok'] = true;
            $out['files_total'] = $this->countFilesRecursive($disk, '');
            $out['folders_total'] = $this->countFoldersRecursive($disk, '');

            $roots = collect($disk->directories('', false) ?: [])->sort()->values();
            foreach ($roots as $dir) {
                $name = basename($dir);
                $out['top_level'][$name] = [
                    'path' => $dir,
                    'files_in_tree' => $this->countFilesRecursive($disk, $dir),
                    'folders_in_tree' => $this->countFoldersRecursive($disk, $dir),
                ];
            }

            // Heuristic: if google_folder_id is missing but the expected folder naming exists, it's likely scoped.
            if (! $project->google_folder_id) {
                $keys = array_keys($out['top_level']);
                $expected = ['1.0 Administracija', '2.0 Komunikacija', '3.0 Projektovanje', '4.0 Izvođenje'];
                $hits = 0;
                foreach ($expected as $e) {
                    if (in_array($e, $keys, true)) $hits++;
                }
                if ($hits >= 2) {
                    $out['warning'] = ($out['warning'] ? ($out['warning'] . ' ') : '') . 'Detektovana je očekivana struktura root foldera (heuristika), pa je verovatno da je adapter već “scoped” na projekat.';
                }
            }
        } catch (\Throwable $e) {
            $out['error'] = $e->getMessage();
        }

        return $out;
    }

    private function countFilesRecursive(Filesystem $disk, string $path): int
    {
        $n = count($disk->files($path, false) ?: []);
        foreach ($disk->directories($path, false) ?: [] as $sub) {
            $n += $this->countFilesRecursive($disk, $sub);
        }

        return $n;
    }

    private function countFoldersRecursive(Filesystem $disk, string $path): int
    {
        $dirs = collect($disk->directories($path, false) ?: []);
        $n = $dirs->count();
        foreach ($dirs as $sub) {
            $n += $this->countFoldersRecursive($disk, $sub);
        }

        return $n;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDatabaseSection(Project $project): array
    {
        $pid = $project->id;
        $structureIds = ProjectFolder::where('project_id', $pid)->pluck('structure_folder_id')->filter()->values();

        $dbFilesCount = null;
        if (Schema::hasTable('files')) {
            $fileCols = Schema::getColumnListing('files');

            // Preferred: structure_folder_id exists
            if ($structureIds->isNotEmpty() && in_array('structure_folder_id', $fileCols, true)) {
                $dbFilesCount = File::whereIn('structure_folder_id', $structureIds)->count();
            } else {
                // Fallbacks: some DBs store project folder id with a typo or different naming
                $pfIds = ProjectFolder::where('project_id', $pid)->pluck('id')->filter()->values();
                if ($pfIds->isNotEmpty()) {
                    if (in_array('project_folder_id', $fileCols, true)) {
                        $dbFilesCount = (int) DB::table('files')->whereIn('project_folder_id', $pfIds)->count();
                    } elseif (in_array('project_fodler_id', $fileCols, true)) {
                        $dbFilesCount = (int) DB::table('files')->whereIn('project_fodler_id', $pfIds)->count();
                    }
                }
            }
        }

        $folderRoles = 0;
        if (Schema::hasTable('folder_roles')) {
            $cols = Schema::getColumnListing('folder_roles');
            if (in_array('project_folder_id', $cols, true)) {
                $pfIds = ProjectFolder::where('project_id', $pid)->pluck('id');
                if ($pfIds->isNotEmpty()) {
                    $folderRoles = DB::table('folder_roles')
                        ->whereIn('project_folder_id', $pfIds)
                        ->count();
                }
            } elseif (in_array('project_id', $cols, true)) {
                $folderRoles = DB::table('folder_roles')->where('project_id', $pid)->count();
            }
        }

        return [
            'project_folders' => ProjectFolder::where('project_id', $pid)->count(),
            'files_linked_to_project_folders' => $dbFilesCount,
            'alarms' => Schema::hasTable('alarms') ? Alarm::where('project_id', $pid)->count() : null,
            'communication_plan_rows' => Schema::hasTable('communication_plans')
                ? CommunicationPlan::whereIn('project_id', [$pid, (string) $pid])->count()
                : null,
            'dinamika_izvodjenja_rows' => Schema::hasTable('dinamika_izvodjenjas')
                ? DinamikaIzvodjenja::where('project_id', $pid)->count()
                : null,
            'plan_nabavka_rows' => Schema::hasTable('plan_nabavkas')
                ? PlanNabavka::where('project_id', $pid)->count()
                : null,
            'plan_ugovaranja_rows' => Schema::hasTable('plan_ugovaranjas')
                ? PlanUgovaranja::where('project_id', $pid)->count()
                : null,
            'ifc_models' => Schema::hasTable('ifc_models')
                ? IfcModel::where('project_id', $pid)->count()
                : null,
            'nalogs' => Schema::hasTable('nalogs')
                ? Nalog::where('project_id', $pid)->count()
                : null,
            'folder_role_assignments' => $folderRoles,
        ];
    }
}
