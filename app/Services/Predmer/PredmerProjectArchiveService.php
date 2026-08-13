<?php

namespace App\Services\Predmer;

use App\Http\Controllers\GoogleAuthController;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

/**
 * Arhiva predmera/predračuna na project Drive: "Predmeri i predračuni".
 * Lokalna kopija ostaje za AI pripremu; Drive služi za čuvanje i linkovanje.
 */
class PredmerProjectArchiveService
{
    public const FOLDER = 'Predmeri i predračuni';

    public function __construct(
        private readonly PredmerLocalUploadService $localUpload,
    ) {}

    public function folderPath(): string
    {
        return self::FOLDER;
    }

    public function projectDriveReady(Project $project): bool
    {
        return ! empty($project->google_refresh_token) && ! empty($project->google_folder_id);
    }

    /**
     * Lokalni upload + opciono arhiva na project Drive.
     *
     * @param  list<UploadedFile>  $uploadedFiles
     * @return array{
     *   folder_path: string,
     *   uploaded: int,
     *   names: list<string>,
     *   source: string,
     *   verzija_br: null,
     *   drive_folder: ?string,
     *   drive_uploaded: int,
     *   drive_error: ?string
     * }
     */
    public function upload(Project $project, array $uploadedFiles): array
    {
        $local = $this->localUpload->upload($project, $uploadedFiles);

        $driveUploaded = 0;
        $driveError = null;
        $driveFolder = null;

        if ($this->projectDriveReady($project)) {
            $driveFolder = self::FOLDER;
            try {
                $driveUploaded = $this->uploadCopiesToProjectDrive($project, $uploadedFiles);
            } catch (\Throwable $e) {
                $driveError = $e->getMessage();
                Log::warning('Predmer project Drive archive failed', [
                    'project_id' => $project->id,
                    'message' => $e->getMessage(),
                ]);
            }
        } else {
            $driveError = 'Project Drive nije autorizovan — fajlovi su sačuvani lokalno. Admin može autorizovati Drive na overview-u projekta.';
        }

        return array_merge($local, [
            'source' => $driveUploaded > 0 ? 'project_drive+local' : 'local',
            'drive_folder' => $driveFolder,
            'drive_uploaded' => $driveUploaded,
            'drive_error' => $driveError,
        ]);
    }

    /**
     * Status za prikaz na predmer-prepare (lokalni fajlovi + Drive info).
     *
     * @return array<string, mixed>
     */
    public function status(Project $project): array
    {
        $local = $this->localUpload->status($project);
        $driveReady = $this->projectDriveReady($project);

        return array_merge($local, [
            'folder_path' => $driveReady ? self::FOLDER : $local['folder_path'],
            'local_folder' => $local['folder_path'],
            'drive_folder' => self::FOLDER,
            'drive_ready' => $driveReady,
            'source' => $driveReady ? 'project_drive+local' : 'local',
            'scan_sources' => [[
                'label' => $driveReady ? 'projekat_drive_arhiva' : 'lokalni_upload',
                'path' => $driveReady ? self::FOLDER : $local['folder_path'],
            ]],
        ]);
    }

    /**
     * @param  list<UploadedFile>  $uploadedFiles
     */
    private function uploadCopiesToProjectDrive(Project $project, array $uploadedFiles): int
    {
        $count = 0;
        $controller = new GoogleAuthController;

        foreach ($uploadedFiles as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $ext = strtolower($file->getClientOriginalExtension());
            if (! in_array($ext, ['xlsx', 'xls', 'csv', 'zip', 'pdf'], true)) {
                continue;
            }

            $controller->upload(
                $project,
                new Request,
                $file,
                $file->getClientOriginalName(),
                null,
                self::FOLDER
            );
            $count++;
        }

        return $count;
    }
}
