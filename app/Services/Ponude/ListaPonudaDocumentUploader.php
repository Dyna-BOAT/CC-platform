<?php

namespace App\Services\Ponude;

use App\Http\Adapter\TenderStorage;
use App\Models\ListaPonuda;
use App\Models\Project;
use App\Models\Tender;
use App\Models\TenderDocument;
use Illuminate\Http\UploadedFile;

class ListaPonudaDocumentUploader
{
    public function __construct(
        private readonly TenderStorage $tenderStorage,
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

        $uploaded = $this->tenderStorage->uploadFilesToPonuda($files, $folderPath);

        if ($this->usesTenderDriveForProject($project, $lista)) {
            $tenderId = (int) ($project->tender_id ?? $lista->tender_id);
            $tender = Tender::query()->findOrFail($tenderId);
            $this->registerTenderDocuments($tender, $folderPath, $uploaded);
        }

        foreach ($uploaded as &$row) {
            $row['drive_path'] = $folderPath;
            $row['link'] = ! empty($row['file_id'])
                ? 'https://drive.google.com/file/d/'.$row['file_id'].'/view'
                : ($row['webViewLink'] ?? null);
        }
        unset($row);

        return $uploaded;
    }

    public function usesTenderDriveForProject(?Project $project, ?ListaPonuda $lista = null): bool
    {
        if ($project === null || (string) ($project->status ?? '') !== 'neaktivan') {
            return false;
        }

        return ! empty($project->tender_id) || ! empty($lista?->tender_id);
    }

    public function resolveFolderPath(ListaPonuda $lista, ?Project $project = null): string
    {
        $project = $this->resolveProject($lista, $project);

        if ($this->usesTenderDriveForProject($project, $lista)) {
            $tenderId = (int) ($project->tender_id ?? $lista->tender_id);
            $tender = Tender::query()->findOrFail($tenderId);

            return $this->tenderUlaznePonudeFolderPath($tender);
        }

        return 'Ponude';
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
