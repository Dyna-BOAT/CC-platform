<?php

namespace App\Services\Ponude;

use App\Http\Adapter\TenderStorage;
use App\Http\Adapter\ProjectStorage;
use App\Models\ListaPonuda;
use App\Models\Project;
use App\Models\Tender;
use App\Models\TenderDocument;
use Google\Service\Drive\DriveFile;
use Illuminate\Http\UploadedFile;

class ListaPonudaDocumentUploader
{
    public const PROJECT_ULAZNE_PONUDE_PATH = '1.0 Administracija/1.10 Ponude/1.10.2 Ulazne ponude/Podizvođači';

    public function __construct(
        private readonly TenderStorage $tenderStorage,
        private readonly ProjectStorage $projectStorage,
    ) {}

    /**
     * @param  list<UploadedFile>  $files
     * @return list<array{file_id: string, name: string, folder_id: string, webViewLink?: string|null, drive_path?: string}>
     */
    public function upload(array $files, ListaPonuda $lista, ?Project $project = null): array
    {
        $files = array_values(array_filter($files, fn ($f) => $f instanceof UploadedFile && $f->isValid()));
        if ($files === []) {
            return [];
        }

        $project = $this->resolveProject($lista, $project);
        $folderPath = $this->resolveFolderPath($lista, $project);

        if ($this->usesProjectDrive($project)) {
            $uploaded = $this->uploadToProjectDrive($project, $files, $folderPath);
        } elseif ($this->tenderStorage->isConfigured() && $this->usesTenderDriveForProject($project, $lista)) {
            $uploaded = $this->tenderStorage->uploadFilesToPonuda($files, $folderPath);
            $tenderId = (int) ($project?->tender_id ?? $lista->tender_id);
            $tender = Tender::query()->findOrFail($tenderId);
            $this->registerTenderDocuments($tender, $folderPath, $uploaded);
        } else {
            $uploaded = app(LocalPonudaFileStore::class)->storeMany(
                $files,
                'ponuda-dokumenti/'.((int) ($lista->tender_id ?: 0)).'/'.((int) $lista->id)
            );
        }

        foreach ($uploaded as &$row) {
            $row['drive_path'] = $folderPath;
            $row['link'] = LocalPonudaFileStore::isLocalId($row['file_id'] ?? null)
                ? null
                : (! empty($row['file_id'])
                    ? 'https://drive.google.com/file/d/'.$row['file_id'].'/view'
                    : ($row['webViewLink'] ?? null));
        }
        unset($row);

        return $uploaded;
    }

    public function usesTenderDriveForProject(?Project $project, ?ListaPonuda $lista = null): bool
    {
        if ($project === null) {
            return ! empty($lista?->tender_id);
        }

        $hasTender = ! empty($project->tender_id) || ! empty($lista?->tender_id);
        if (! $hasTender) {
            return false;
        }

        // Neaktivan projekat uvek koristi tender Drive
        if ((string) ($project->status ?? '') === 'neaktivan') {
            return true;
        }

        // Aktivan projekat bez svog Drive foldera → tender (npr. upload sa liste upita)
        return trim((string) ($project->google_folder_id ?? '')) === '';
    }

    public function resolveFolderPath(ListaPonuda $lista, ?Project $project = null): string
    {
        $project = $this->resolveProject($lista, $project);

        if ($this->usesProjectDrive($project)) {
            return self::PROJECT_ULAZNE_PONUDE_PATH;
        }

        if ($this->usesTenderDriveForProject($project, $lista)) {
            $tenderId = (int) ($project?->tender_id ?? $lista->tender_id);
            $tender = Tender::query()->findOrFail($tenderId);

            return $this->tenderUlaznePonudeFolderPath($tender);
        }

        return 'Ponude';
    }

    private function usesProjectDrive(?Project $project): bool
    {
        if ($project === null) {
            return false;
        }

        if ((string) ($project->status ?? '') === 'neaktivan') {
            return false;
        }

        return trim((string) ($project->google_folder_id ?? '')) !== '';
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return list<array{file_id:string,name:string,folder_id:string,webViewLink:?string}>
     */
    private function uploadToProjectDrive(Project $project, array $files, string $folderPath): array
    {
        $rootId = trim((string) ($project->google_folder_id ?? ''));
        if ($rootId === '') {
            throw new \RuntimeException(
                'Aktivan projekat nema povezan Google Drive folder. '
                .'Poveži Drive na projektu, ili uploaduj preko tenderske liste upita (tender Drive).'
            );
        }

        $service = $this->projectStorage->getDriveServiceForProject($project);
        $folderId = $this->getOrCreateProjectFolder($service, $folderPath, $rootId);
        $uploaded = [];

        foreach ($files as $file) {
            if (! $file->isValid()) {
                continue;
            }

            $content = file_get_contents($file->getRealPath());
            if ($content === false) {
                throw new \RuntimeException('Nije moguće pročitati fajl „'.$file->getClientOriginalName().'”.');
            }

            $created = $service->files->create(new DriveFile([
                'name' => $file->getClientOriginalName(),
                'parents' => [$folderId],
            ]), [
                'data' => $content,
                'mimeType' => $file->getMimeType() ?: 'application/octet-stream',
                'uploadType' => 'multipart',
                'supportsAllDrives' => true,
                'fields' => 'id,name,webViewLink',
            ]);

            $uploaded[] = [
                'file_id' => (string) $created->getId(),
                'name' => (string) ($created->getName() ?: $file->getClientOriginalName()),
                'folder_id' => $folderId,
                'webViewLink' => $created->getWebViewLink(),
            ];
        }

        return $uploaded;
    }

    private function getOrCreateProjectFolder($service, string $path, string $rootId): string
    {
        $parentId = $rootId;
        foreach (array_filter(explode('/', trim($path, '/'))) as $folderName) {
            $escapedName = str_replace(["\\", "'"], ["\\\\", "\\'"], trim($folderName));
            $escapedParent = str_replace(["\\", "'"], ["\\\\", "\\'"], $parentId);
            $found = $service->files->listFiles([
                'q' => "mimeType='application/vnd.google-apps.folder' and name='{$escapedName}' and '{$escapedParent}' in parents and trashed=false",
                'spaces' => 'drive',
                'supportsAllDrives' => true,
                'includeItemsFromAllDrives' => true,
                'fields' => 'files(id,name)',
                'pageSize' => 1,
            ]);

            if (! empty($found->getFiles())) {
                $parentId = (string) $found->getFiles()[0]->getId();
                continue;
            }

            $folder = $service->files->create(new DriveFile([
                'name' => trim($folderName),
                'mimeType' => 'application/vnd.google-apps.folder',
                'parents' => [$parentId],
            ]), [
                'supportsAllDrives' => true,
                'fields' => 'id',
            ]);
            $parentId = (string) $folder->getId();
        }

        return $parentId;
    }

    /**
     * Standardna putanja na tender Drive-u (kao tenderska dokumentacija + Ulazne ponude).
     */
    public function tenderUlaznePonudeFolderPath(Tender $tender): string
    {
        $tenderName = trim((string) ($tender->name ?? ''));
        if ($tenderName === '') {
            $tenderName = 'Tender'.$tender->id;
        }

        return 'Tenderi/'.$tenderName.'/Ulazne ponude';
    }

    private function resolveProject(ListaPonuda $lista, ?Project $project = null): ?Project
    {
        if ($project) {
            return $project;
        }

        if ($lista->relationLoaded('project') && $lista->project) {
            return $lista->project;
        }

        if (! empty($lista->project_id)) {
            return Project::query()->find($lista->project_id);
        }

        if (! empty($lista->tender_id)) {
            return Project::query()
                ->where('tender_id', $lista->tender_id)
                ->orderByRaw("CASE WHEN status = 'neaktivan' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->first();
        }

        return null;
    }

    /**
     * @param  list<array{file_id: string, name: string, folder_id: string}>  $uploaded
     */
    private function registerTenderDocuments(Tender $tender, string $folderPath, array $uploaded): void
    {
        foreach ($uploaded as $file) {
            if (empty($file['file_id'])) {
                continue;
            }

            TenderDocument::query()->create([
                'tender_id' => $tender->id,
                'folder_id' => $file['folder_id'] ?? null,
                'file_id' => $file['file_id'],
                'name' => $file['name'] ?? 'Dokument ponude',
                'path' => $folderPath,
                'link' => 'https://drive.google.com/file/d/'.$file['file_id'].'/view',
            ]);
        }
    }
}
