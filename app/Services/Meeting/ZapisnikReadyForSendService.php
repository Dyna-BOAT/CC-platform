<?php

namespace App\Services\Meeting;

use App\Http\Adapter\ProjectStorage;
use App\Models\MeetingZapisnik;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\User;
use Google\Service\Drive\DriveFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ZapisnikReadyForSendService
{
    public const DRIVE_FOLDER_MOM = '2.0 Komunikacija/2.03 Protokol sa sastanka ( MoM )';

    public const DRIVE_FOLDER_INVESTITORI = '2.0 Komunikacija/2.03 Protokol sa sastanka ( MoM )/2.03.1 Sastanak-Investitora';

    public function __construct(
        private readonly ZapisnikDocxExporter $exporter,
        private readonly ProjectStorage $projectStorage,
    ) {}

    public function driveFolderPath(MeetingZapisnik $zapisnik): string
    {
        return MeetingZapisnik::normalizeMeetingType($zapisnik->meeting_type) === 'investitori'
            ? self::DRIVE_FOLDER_INVESTITORI
            : self::DRIVE_FOLDER_MOM;
    }

    /**
     * @return array{drive: bool, webViewLink: ?string, message: string}
     */
    public function markReady(MeetingZapisnik $zapisnik, User $user, ?UploadedFile $upload = null): array
    {
        $sourcePath = $this->resolveSourceDocx($zapisnik, $upload);
        $originalName = $this->docxFileName($zapisnik, $upload);

        $stored = $this->storeLocalSnapshot($zapisnik, $sourcePath, $originalName);
        if ($sourcePath !== $stored && is_file($sourcePath) && str_starts_with(basename($sourcePath), 'zapisnik_')) {
            @unlink($sourcePath);
        }

        $zapisnik->ready_docx_path = $stored;
        $zapisnik->ready_docx_original_name = $originalName;
        $zapisnik->ready_for_send_at = now();
        $zapisnik->ready_for_send_by = $user->id;
        $zapisnik->status = 'ready';

        $drive = false;
        $webViewLink = $zapisnik->drive_web_view_link;
        $driveNote = '';

        $project = $zapisnik->project_id
            ? Project::query()->find($zapisnik->project_id)
            : null;

        if ($project) {
            $rootId = $this->resolveProjectDriveRootId($project);
            if ($rootId) {
                try {
                    $uploaded = $this->uploadToDrive(
                        $project,
                        $rootId,
                        $this->driveFolderPath($zapisnik),
                        Storage::disk('local')->path($stored),
                        $originalName
                    );
                    $zapisnik->drive_file_id = $uploaded['id'];
                    $zapisnik->drive_file_name = $uploaded['name'];
                    $zapisnik->drive_web_view_link = $uploaded['webViewLink'];
                    $webViewLink = $uploaded['webViewLink'];
                    $drive = true;
                    if (($zapisnik->storage_location ?: 'Server') === 'Server') {
                        $zapisnik->storage_location = $this->driveFolderPath($zapisnik);
                    }
                } catch (Throwable $e) {
                    report($e);
                    $driveNote = ' Word nije sačuvan na Drive: '.$e->getMessage();
                }
            } else {
                $driveNote = ' Projekat nema povezan Drive folder — Word ostaje u aplikaciji.';
            }
        } else {
            $driveNote = ' Zapisnik nije vezan za projekat — Word ostaje u aplikaciji.';
        }

        $zapisnik->save();

        $message = $drive
            ? 'Zapisnik je označen spremnim i sačuvan na Drive projekta (folder protokola sa sastanka).'
            : 'Zapisnik je označen spremnim za slanje.'.$driveNote;

        return [
            'drive' => $drive,
            'webViewLink' => $webViewLink,
            'message' => $message,
        ];
    }

    public function clearReady(MeetingZapisnik $zapisnik): void
    {
        if (! $zapisnik->isReadyForSend() && ! $zapisnik->ready_docx_path) {
            return;
        }

        if ($zapisnik->ready_docx_path && Storage::disk('local')->exists($zapisnik->ready_docx_path)) {
            Storage::disk('local')->delete($zapisnik->ready_docx_path);
        }

        $status = (string) $zapisnik->status;
        if ($status === 'ready') {
            $status = filled($zapisnik->manual_docx_path) ? 'uploaded' : 'draft';
        }

        $zapisnik->forceFill([
            'ready_for_send_at' => null,
            'ready_for_send_by' => null,
            'ready_docx_path' => null,
            'ready_docx_original_name' => null,
            'status' => $status,
        ])->save();
    }

    private function resolveSourceDocx(MeetingZapisnik $zapisnik, ?UploadedFile $upload): string
    {
        if ($upload) {
            return $upload->getRealPath();
        }

        if ($zapisnik->manual_docx_path && Storage::disk('local')->exists($zapisnik->manual_docx_path)) {
            return Storage::disk('local')->path($zapisnik->manual_docx_path);
        }

        if (! filled($zapisnik->transcript) && ! filled($zapisnik->conclusions) && ! filled($zapisnik->agenda)) {
            throw new RuntimeException(
                'Nema sadržaja zapisnika. Sačuvajte format, ili otpremite gotov Word dokument.'
            );
        }

        return $this->exporter->exportToTempFile($zapisnik);
    }

    private function storeLocalSnapshot(MeetingZapisnik $zapisnik, string $sourcePath, string $originalName): string
    {
        if (! is_readable($sourcePath)) {
            throw new RuntimeException('Word fajl nije čitljiv.');
        }

        $dir = 'meeting-zapisnici/'.$zapisnik->id;
        Storage::disk('local')->makeDirectory($dir);
        $stored = $dir.'/ready.docx';

        if ($zapisnik->ready_docx_path && $zapisnik->ready_docx_path !== $stored
            && Storage::disk('local')->exists($zapisnik->ready_docx_path)) {
            Storage::disk('local')->delete($zapisnik->ready_docx_path);
        }

        Storage::disk('local')->put($stored, file_get_contents($sourcePath));

        return $stored;
    }

    private function docxFileName(MeetingZapisnik $zapisnik, ?UploadedFile $upload): string
    {
        if ($upload) {
            $name = mb_substr(basename(str_replace('\\', '/', $upload->getClientOriginalName())), 0, 180);
            if ($name !== '' && str_ends_with(mb_strtolower($name), '.docx')) {
                return $name;
            }
        }

        if ($zapisnik->manual_docx_original_name) {
            return $zapisnik->manual_docx_original_name;
        }

        $slug = Str::slug($zapisnik->title ?: 'sastanak') ?: 'sastanak';

        return 'Zapisnik_'.$slug.'_'.now()->format('Ymd_His').'.docx';
    }

    /**
     * @return array{id: string, name: string, webViewLink: ?string}
     */
    private function uploadToDrive(
        Project $project,
        string $rootId,
        string $folderPath,
        string $absolutePath,
        string $fileName
    ): array {
        $service = $this->projectStorage->getDriveServiceForProject($project);
        $folderId = $this->getOrCreateFolderId($service, $folderPath, $rootId);
        if (! $folderId) {
            throw new RuntimeException('Ne mogu da napravim Drive folder: '.$folderPath);
        }

        $fileMetadata = new DriveFile([
            'name' => $fileName,
            'parents' => [$folderId],
        ]);

        $created = $service->files->create($fileMetadata, [
            'data' => file_get_contents($absolutePath),
            'mimeType' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'uploadType' => 'multipart',
            'fields' => 'id, webViewLink, name',
        ]);

        try {
            $permission = new \Google\Service\Drive\Permission([
                'type' => 'anyone',
                'role' => 'reader',
            ]);
            $service->permissions->create($created->id, $permission, [
                'supportsAllDrives' => true,
                'sendNotificationEmail' => false,
            ]);
        } catch (Throwable $e) {
            Log::warning('Drive permission set failed for zapisnik', [
                'file_id' => $created->id,
                'error' => $e->getMessage(),
            ]);
        }

        return [
            'id' => (string) $created->id,
            'name' => (string) $created->name,
            'webViewLink' => $created->webViewLink ? (string) $created->webViewLink : null,
        ];
    }

    private function resolveProjectDriveRootId(Project $project): ?string
    {
        $rootId = trim((string) ($project->google_folder_id ?? ''));
        if ($rootId !== '') {
            return $rootId;
        }

        $mappedRoot = ProjectFolder::query()
            ->where('project_id', $project->id)
            ->whereNotNull('google_folder_id')
            ->whereHas('structureFolder', function ($q) {
                $q->where('path', '');
            })
            ->value('google_folder_id');

        if (! empty($mappedRoot)) {
            return (string) $mappedRoot;
        }

        $anyMapped = ProjectFolder::query()
            ->where('project_id', $project->id)
            ->whereNotNull('google_folder_id')
            ->value('google_folder_id');

        return $anyMapped ? (string) $anyMapped : null;
    }

    private function getOrCreateFolderId($service, string $path, string $parentId): ?string
    {
        $parts = array_filter(explode('/', trim($path, '/')), fn ($s) => strlen(trim($s)) > 0);
        $currentParent = $parentId ?: 'root';

        foreach ($parts as $part) {
            $query = sprintf(
                "mimeType='application/vnd.google-apps.folder' and name='%s' and '%s' in parents and trashed=false",
                addslashes($part),
                $currentParent
            );
            $folders = $service->files->listFiles([
                'q' => $query,
                'spaces' => 'drive',
                'fields' => 'files(id, name)',
                'pageSize' => 1,
            ]);

            if (count($folders->files) > 0) {
                $currentParent = $folders->files[0]->id;
            } else {
                $folder = $service->files->create(new DriveFile([
                    'name' => $part,
                    'mimeType' => 'application/vnd.google-apps.folder',
                    'parents' => [$currentParent],
                ]), ['fields' => 'id']);
                $currentParent = $folder->id;
            }
        }

        return $currentParent;
    }
}
