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
use Illuminate\Support\Facades\Cache;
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
    public function build(Project $project, array $opts = []): array
    {
        $drive = $this->buildDriveSection($project, $opts);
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
    private function buildDriveSection(Project $project, array $opts = []): array
    {
        $mode = (string) ($opts['mode'] ?? 'quick');
        if (! in_array($mode, ['quick', 'standard', 'deep'], true)) {
            $mode = 'quick';
        }
        $deep = $mode === 'deep';
        $withAudit = $mode === 'standard' || $deep;

        $maxSeconds = match ($mode) {
            'deep' => (float) ($opts['max_seconds'] ?? 22.0),
            'standard' => (float) ($opts['max_seconds'] ?? 12.0),
            default => (float) ($opts['max_seconds'] ?? 5.0),
        };
        $maxNodes = match ($mode) {
            'deep' => (int) ($opts['max_nodes'] ?? 15000),
            'standard' => (int) ($opts['max_nodes'] ?? 5000),
            default => (int) ($opts['max_nodes'] ?? 800),
        };
        $t0 = microtime(true);

        $expectedRootNames = [
            '1.0 Administracija',
            '2.0 Komunikacija',
            '3.0 Projektovanje',
            '4.0 Izvođenje',
            '5.0 BZNR',
            '6.0 Tehnički prijem',
            '7.0 Primopredaja radova',
            '8.0 Razno',
        ];

        $out = [
            'ok' => false,
            'error' => null,
            'warning' => null,
            'root_mode' => null,
            'mode' => $mode,
            'deep' => $deep,
            'truncated' => false,
            'nodes_scanned' => 0,
            'roots_count' => 0,
            'roots_sample' => [],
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

            $roots = collect($disk->directories('', false) ?: [])->sort()->values();
            $out['roots_count'] = $roots->count();
            $out['roots_sample'] = $roots->take(20)->values()->all();

            // If adapter root doesn't expose the expected 1.0–8.0 folders, try to locate them by name.
            // IMPORTANT: do NOT do full-tree search in shallow mode (can cause nginx 504). Only do it in deep mode,
            // and cache the result so shallow mode can reuse it cheaply later.
            $rootByName = [];
            $rootNameHits = 0;
            foreach ($roots as $r) {
                $bn = basename($r);
                if (in_array($bn, $expectedRootNames, true)) {
                    $rootByName[$bn] = $r;
                    $rootNameHits++;
                }
            }
            $cacheKey = 'docstats:rootByName:' . $project->id;
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                foreach ($cached as $nm => $pth) {
                    if (is_string($nm) && is_string($pth) && $pth !== '') $rootByName[$nm] = $pth;
                }
            } elseif ($deep && $rootNameHits < 4) {
                $found = $this->findFoldersByNamesBudget($disk, '', $expectedRootNames, $t0, $maxSeconds, $maxNodes, $out);
                foreach ($found as $name => $path) {
                    if ($path) $rootByName[$name] = $path;
                }
                // cache for later shallow calls (best-effort)
                Cache::put($cacheKey, $rootByName, 3600);
            }

            // Rebuild roots list in expected order if we found any.
            $resolvedRoots = [];
            foreach ($expectedRootNames as $nm) {
                if (!empty($rootByName[$nm])) $resolvedRoots[] = $rootByName[$nm];
            }
            if (count($resolvedRoots) >= 2) {
                $roots = collect($resolvedRoots)->values();
                $out['warning'] = ($out['warning'] ? ($out['warning'] . ' ') : '') .
                    'Root folderi su određeni po nazivu (1.0–8.0) i pronađeni pretragom stabla; adapter root možda nije na vrhu projekta.';
                $out['roots_count'] = $roots->count();
                $out['roots_sample'] = $roots->take(20)->values()->all();
            }

            foreach ($roots as $dir) {
                $name = basename($dir);
                $filesDirect = count($disk->files($dir, false) ?: []);
                $foldersDirect = count($disk->directories($dir, false) ?: []);
                $children = [];
                $emptyChildren = [];
                // In shallow mode, also enumerate immediate child folders with direct file counts
                try {
                    $childDirs = collect($disk->directories($dir, false) ?: [])->sort()->values();
                    foreach ($childDirs as $cd) {
                        $cdFiles = count($disk->files($cd, false) ?: []);
                        $cdDirs = count($disk->directories($cd, false) ?: []);
                        $children[] = [
                            'name' => basename($cd),
                            'path' => $cd,
                            'files_direct' => $cdFiles,
                            'folders_direct' => $cdDirs,
                        ];
                        if ($cdFiles === 0 && $cdDirs === 0) {
                            $emptyChildren[] = [
                                'name' => basename($cd),
                                'path' => $cd,
                            ];
                        }
                    }
                } catch (\Throwable $e) {
                    // best-effort
                }
                $out['top_level'][$name] = [
                    'path' => $dir,
                    'files_direct' => $filesDirect,
                    'folders_direct' => $foldersDirect,
                    'files_in_tree' => null,
                    'folders_in_tree' => null,
                    'children' => $children,
                    'empty_children' => $emptyChildren,
                    'non_empty_folders' => [],
                    'non_empty_truncated' => false,
                    'empty_folders' => [],
                    'empty_truncated' => false,
                    'files_direct_sum_scanned' => 0,
                ];
            }

            if ($withAudit) {
                $rootCount = max(1, count($roots));
                $perRootSeconds = max(2.0, $maxSeconds / $rootCount);
                foreach ($roots as $dir) {
                    if (! isset($out['top_level'][basename($dir)])) {
                        continue;
                    }
                    if ((microtime(true) - $t0) > $maxSeconds) {
                        $out['truncated'] = true;
                        break;
                    }
                    $rootStart = microtime(true);
                    $localTrunc = false;
                    $list = $this->collectNonEmptyFoldersBudget($disk, $dir, $rootStart, $perRootSeconds, $maxNodes, $out, $localTrunc);
                    $out['top_level'][basename($dir)]['non_empty_folders'] = $list;
                    $out['top_level'][basename($dir)]['non_empty_truncated'] = $localTrunc;

                    $rootStart2 = microtime(true);
                    $localTrunc2 = false;
                    $empties = $this->collectEmptyLeafFoldersBudget($disk, $dir, $rootStart2, $perRootSeconds, $maxNodes, $out, $localTrunc2);
                    $out['top_level'][basename($dir)]['empty_folders'] = $empties;
                    $out['top_level'][basename($dir)]['empty_truncated'] = $localTrunc2;

                    $sumFiles = 0;
                    foreach ($list as $f) {
                        $sumFiles += (int) ($f['files_direct'] ?? 0);
                    }
                    $out['top_level'][basename($dir)]['files_direct_sum_scanned'] = $sumFiles;
                }
            }

            if ($deep && ! $out['truncated']) {
                // Deep scan can be expensive; keep a hard time budget to avoid nginx 504.
                $filesTotal = 0;
                $foldersTotal = 0;
                foreach ($roots as $dir) {
                    if ((microtime(true) - $t0) > $maxSeconds) { $out['truncated'] = true; break; }
                    $name = basename($dir);
                    $filesInTree = $this->countFilesRecursiveBudget($disk, $dir, $t0, $maxSeconds, $out);
                    $foldersInTree = $this->countFoldersRecursiveBudget($disk, $dir, $t0, $maxSeconds, $out);
                    $out['top_level'][$name]['files_in_tree'] = $filesInTree;
                    $out['top_level'][$name]['folders_in_tree'] = $foldersInTree;
                    $filesTotal += $filesInTree;
                    $foldersTotal += $foldersInTree;
                    if ($out['truncated']) break;
                }
                $out['files_total'] = $filesTotal;
                $out['folders_total'] = $foldersTotal;
            } else {
                // Shallow totals: sum direct children only (fast).
                $out['files_total'] = array_sum(array_map(fn ($v) => (int) ($v['files_direct'] ?? 0), $out['top_level']));
                $out['folders_total'] = array_sum(array_map(fn ($v) => (int) ($v['folders_direct'] ?? 0), $out['top_level']));
                if ($mode === 'quick') {
                    $out['warning'] = ($out['warning'] ? ($out['warning'] . ' ') : '') .
                        'Brzi pregled (samo prvi nivo). Za listu svih foldera sa dokumentima koristi „Detaljna analiza”; za rekurzivne ukupne brojeve Shift+klik (deep).';
                } elseif ($mode === 'standard') {
                    $out['warning'] = ($out['warning'] ? ($out['warning'] . ' ') : '') .
                        'Detaljna analiza (ograničena pretraga stabla). Za puno rekurzivno brojanje uključi deep=1.';
                }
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

    private function countFilesRecursiveBudget(Filesystem $disk, string $path, float $t0, float $maxSeconds, array &$out): int
    {
        if ((microtime(true) - $t0) > $maxSeconds) { $out['truncated'] = true; return 0; }
        $n = count($disk->files($path, false) ?: []);
        foreach ($disk->directories($path, false) ?: [] as $sub) {
            if ((microtime(true) - $t0) > $maxSeconds) { $out['truncated'] = true; break; }
            $n += $this->countFilesRecursiveBudget($disk, $sub, $t0, $maxSeconds, $out);
            if ($out['truncated']) break;
        }
        return $n;
    }

    private function countFoldersRecursiveBudget(Filesystem $disk, string $path, float $t0, float $maxSeconds, array &$out): int
    {
        if ((microtime(true) - $t0) > $maxSeconds) { $out['truncated'] = true; return 0; }
        $dirs = $disk->directories($path, false) ?: [];
        $n = count($dirs);
        foreach ($dirs as $sub) {
            if ((microtime(true) - $t0) > $maxSeconds) { $out['truncated'] = true; break; }
            $n += $this->countFoldersRecursiveBudget($disk, $sub, $t0, $maxSeconds, $out);
            if ($out['truncated']) break;
        }
        return $n;
    }

    /**
     * Returns a flat list of folders under $rootPath (including the root itself)
     * that have either direct files or direct subfolders.
     *
     * @return array<int, array{name:string,path:string,depth:int,files_direct:int,folders_direct:int}>
     */
    private function collectNonEmptyFoldersBudget(Filesystem $disk, string $rootPath, float $t0, float $maxSeconds, int $maxNodes, array &$out, bool &$localTruncated): array
    {
        $result = [];
        $stack = [[ 'path' => $rootPath, 'depth' => 0 ]];

        while (!empty($stack)) {
            if ((microtime(true) - $t0) > $maxSeconds) { $localTruncated = true; break; }
            if ($out['nodes_scanned'] >= $maxNodes) { $out['truncated'] = true; $localTruncated = true; break; }

            $cur = array_pop($stack);
            $path = (string) ($cur['path'] ?? '');
            $depth = (int) ($cur['depth'] ?? 0);
            $out['nodes_scanned']++;

            $files = [];
            $dirs = [];
            try { $files = $disk->files($path, false) ?: []; } catch (\Throwable $e) { $files = []; }
            try { $dirs = $disk->directories($path, false) ?: []; } catch (\Throwable $e) { $dirs = []; }

            $filesDirect = count($files);
            $foldersDirect = count($dirs);

            if ($filesDirect > 0 || $foldersDirect > 0) {
                $result[] = [
                    'name' => basename($path),
                    'path' => $path,
                    'depth' => $depth,
                    'files_direct' => $filesDirect,
                    'folders_direct' => $foldersDirect,
                ];
            }

            // push children for traversal (sorted for stable output)
            if (!empty($dirs)) {
                sort($dirs);
                // reverse so first comes out first (LIFO)
                for ($i = count($dirs) - 1; $i >= 0; $i--) {
                    $stack[] = [ 'path' => $dirs[$i], 'depth' => $depth + 1 ];
                }
            }
        }

        return $result;
    }

    /**
     * Collect empty leaf folders (0 files and 0 subfolders) under $rootPath.
     *
     * @return array<int, array{name:string,path:string,depth:int}>
     */
    private function collectEmptyLeafFoldersBudget(Filesystem $disk, string $rootPath, float $t0, float $maxSeconds, int $maxNodes, array &$out, bool &$localTruncated): array
    {
        $result = [];
        $stack = [[ 'path' => $rootPath, 'depth' => 0 ]];

        while (!empty($stack)) {
            if ((microtime(true) - $t0) > $maxSeconds) { $localTruncated = true; break; }
            if ($out['nodes_scanned'] >= $maxNodes) { $out['truncated'] = true; $localTruncated = true; break; }

            $cur = array_pop($stack);
            $path = (string) ($cur['path'] ?? '');
            $depth = (int) ($cur['depth'] ?? 0);
            $out['nodes_scanned']++;

            $files = [];
            $dirs = [];
            try { $files = $disk->files($path, false) ?: []; } catch (\Throwable $e) { $files = []; }
            try { $dirs = $disk->directories($path, false) ?: []; } catch (\Throwable $e) { $dirs = []; }

            if (count($files) === 0 && count($dirs) === 0) {
                $result[] = [
                    'name' => basename($path),
                    'path' => $path,
                    'depth' => $depth,
                ];
                continue;
            }

            if (!empty($dirs)) {
                sort($dirs);
                for ($i = count($dirs) - 1; $i >= 0; $i--) {
                    $stack[] = [ 'path' => $dirs[$i], 'depth' => $depth + 1 ];
                }
            }
        }

        return $result;
    }

    /**
     * Search for folder paths by their basename under the current adapter root.
     *
     * @param array<int,string> $names
     * @return array<string, string|null> map name->path
     */
    private function findFoldersByNamesBudget(Filesystem $disk, string $startPath, array $names, float $t0, float $maxSeconds, int $maxNodes, array &$out): array
    {
        $want = array_fill_keys($names, true);
        $found = array_fill_keys($names, null);
        $remaining = count($want);

        $stack = [$startPath];
        while (!empty($stack)) {
            if ((microtime(true) - $t0) > $maxSeconds) { $out['truncated'] = true; break; }
            if ($out['nodes_scanned'] >= $maxNodes) { $out['truncated'] = true; break; }
            if ($remaining <= 0) break;

            $path = array_pop($stack);
            $out['nodes_scanned']++;

            $dirs = [];
            try { $dirs = $disk->directories($path, false) ?: []; } catch (\Throwable $e) { $dirs = []; }
            if (empty($dirs)) continue;

            // stable order
            sort($dirs);
            foreach ($dirs as $d) {
                if ((microtime(true) - $t0) > $maxSeconds) { $out['truncated'] = true; break 2; }
                $bn = basename($d);
                if (isset($want[$bn]) && $found[$bn] === null) {
                    $found[$bn] = $d;
                    $remaining--;
                    if ($remaining <= 0) break 2;
                }
                // continue traversal
                $stack[] = $d;
                if ($out['nodes_scanned'] >= $maxNodes) { $out['truncated'] = true; break 2; }
            }
        }

        return $found;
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
