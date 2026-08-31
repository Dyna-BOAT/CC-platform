<?php

namespace App\Support;

use App\Http\Adapter\ProjectStorage;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\StructureFolder;
use Google\Service\Drive as GoogleServiceDrive;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ProjectLicnaKartaGradjevinskaDozvola
{
    /**
     * Standardni folderi u šemi dokumentacije gde se čuva građevinska dozvola.
     *
     * @return list<string>
     */
    public static function folderPaths(): array
    {
        return [
            '800 Opšta dokumentacija/Građevinska dozvola',
            '000 Administracija/060 Dozvole/Građevinska dozvola',
        ];
    }

    /**
     * @return array{
     *     folders: list<array{path: string, id: string, app_url: string, drive_url: string}>,
     *     files: list<array{id: string, name: string, view_url: string, drive_url: string, folder_path: string}>
     * }
     */
    public static function resolve(Project $project): array
    {
        $empty = ['folders' => [], 'files' => []];

        if (trim((string) ($project->google_refresh_token ?? '')) === '') {
            return $empty;
        }

        $cacheKey = ProjectFolderCache::key($project->id, 'licna-karta-gradjevinska-dozvola');

        try {
            return Cache::remember($cacheKey, ProjectFolderCache::TTL_SECONDS, function () use ($project, $empty) {
                return self::resolveUncached($project) ?: $empty;
            });
        } catch (\Throwable $e) {
            Log::warning('Lična karta: nije moguće učitati građevinsku dozvolu sa Drive-a', [
                'project_id' => $project->id,
                'error' => $e->getMessage(),
            ]);

            return $empty;
        }
    }

    /**
     * @return array{folders: list<array<string, string>>, files: list<array<string, string>>}
     */
    private static function resolveUncached(Project $project): array
    {
        $drive = null;
        $folders = [];
        $files = [];
        $seenFolderIds = [];
        $seenFileIds = [];

        foreach (self::folderPaths() as $path) {
            $folderId = self::folderIdFromMapping($project, $path);
            if ($folderId === null) {
                $drive ??= self::driveService($project);
                if ($drive && trim((string) ($project->google_folder_id ?? '')) !== '') {
                    $folderId = self::folderIdByWalking($drive, (string) $project->google_folder_id, $path);
                }
            }
            if ($folderId === null || isset($seenFolderIds[$folderId])) {
                continue;
            }
            $seenFolderIds[$folderId] = true;

            $folders[] = [
                'path' => $path,
                'id' => $folderId,
                'app_url' => route('projects.folder', ['project' => $project, 'path' => $path]),
                'drive_url' => 'https://drive.google.com/drive/folders/'.$folderId,
            ];

            $drive ??= self::driveService($project);
            if (! $drive) {
                continue;
            }

            foreach (self::listFilesInFolder($drive, $folderId) as $file) {
                $fileId = (string) ($file['id'] ?? '');
                if ($fileId === '' || isset($seenFileIds[$fileId])) {
                    continue;
                }
                $seenFileIds[$fileId] = true;
                $files[] = [
                    'id' => $fileId,
                    'name' => (string) ($file['name'] ?? 'Građevinska dozvola'),
                    'view_url' => route('projects.file.view', ['project' => $project->id, 'fileId' => $fileId]),
                    'drive_url' => 'https://drive.google.com/file/d/'.$fileId.'/view',
                    'folder_path' => $path,
                ];
            }
        }

        return [
            'folders' => $folders,
            'files' => $files,
        ];
    }

    private static function folderIdFromMapping(Project $project, string $path): ?string
    {
        $structure = StructureFolder::query()->where('path', $path)->first();
        if (! $structure) {
            $id = ProjectFolder::query()
                ->where('project_id', $project->id)
                ->where('folder_name', basename($path))
                ->whereNotNull('google_folder_id')
                ->where('google_folder_id', '!=', '')
                ->value('google_folder_id');

            $id = trim((string) $id);

            return $id !== '' ? $id : null;
        }

        $id = ProjectFolder::query()
            ->where('project_id', $project->id)
            ->where('structure_folder_id', $structure->id)
            ->value('google_folder_id');

        $id = trim((string) $id);

        return $id !== '' ? $id : null;
    }

    private static function folderIdByWalking(GoogleServiceDrive $drive, string $rootId, string $path): ?string
    {
        $parentId = $rootId;
        foreach (explode('/', $path) as $seg) {
            $seg = trim($seg);
            if ($seg === '') {
                continue;
            }
            $q = sprintf(
                "name = '%s' and mimeType = 'application/vnd.google-apps.folder' and '%s' in parents and trashed = false",
                str_replace("'", "\\'", $seg),
                $parentId
            );
            $resp = $drive->files->listFiles([
                'q' => $q,
                'fields' => 'files(id, name)',
                'supportsAllDrives' => true,
                'includeItemsFromAllDrives' => true,
                'pageSize' => 1,
            ]);
            $file = $resp->getFiles()[0] ?? null;
            if (! $file) {
                return null;
            }
            $parentId = $file->getId();
        }

        return $parentId;
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private static function listFilesInFolder(GoogleServiceDrive $drive, string $folderId): array
    {
        $q = sprintf(
            "'%s' in parents and trashed = false and mimeType != 'application/vnd.google-apps.folder'",
            $folderId
        );
        $resp = $drive->files->listFiles([
            'q' => $q,
            'fields' => 'files(id, name)',
            'supportsAllDrives' => true,
            'includeItemsFromAllDrives' => true,
            'orderBy' => 'name',
            'pageSize' => 50,
        ]);

        $out = [];
        foreach ($resp->getFiles() ?? [] as $file) {
            $id = trim((string) $file->getId());
            if ($id === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'name' => (string) ($file->getName() ?: 'Dokument'),
            ];
        }

        return $out;
    }

    private static function driveService(Project $project): ?GoogleServiceDrive
    {
        try {
            return (new ProjectStorage())->getDriveServiceForProject($project);
        } catch (\Throwable $e) {
            Log::warning('Lična karta: Drive servis nije dostupan', [
                'project_id' => $project->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
