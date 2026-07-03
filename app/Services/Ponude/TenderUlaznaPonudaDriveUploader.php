<?php

namespace App\Services\Ponude;

use App\Http\Adapter\TenderStorage;
use App\Models\ListaPonuda;
use App\Models\PonudaDokument;
use App\Models\Project;
use App\Models\Tender;
use App\Models\TenderDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class TenderUlaznaPonudaDriveUploader
{
    public function __construct(private readonly TenderStorage $storage) {}

    /**
     * @param  list<UploadedFile|null>  $files
     * @return list<array{file_id: string, name: string, folder_id: string, path: string, webViewLink: ?string}>
     */
    public function uploadForListaPonuda(
        Tender $tender,
        ?Project $project,
        array $files,
        ListaPonuda $lista,
        ?int $userId = null,
        ?int $partnerId = null,
        ?string $partnerName = null,
    ): array {
        $validFiles = array_values(array_filter($files, fn ($f) => $f instanceof UploadedFile && $f->isValid()));
        if ($validFiles === []) {
            return [];
        }

        $project = $project ?? $this->resolveProject($tender, $lista);
        $folderPath = $this->resolveFolderPath($tender, $project);
        $uploaded = $this->storage->uploadFilesToPonuda($validFiles, $folderPath);
        $userId = $userId ?? (int) auth()->id();

        foreach ($uploaded as $file) {
            PonudaDokument::create([
                'user_id' => $userId ?: null,
                'lista_ponuda_id' => $lista->id,
                'filename' => $file['name'],
                'google_file_id' => $file['file_id'],
                'path' => $folderPath,
                'poslovni_partner_name' => $partnerName ?? $lista->naziv_ponudjaca,
                'poslovni_partner_id' => $partnerId ?? $lista->poslovni_partner_id,
                'tender_id' => $tender->id,
            ]);

            TenderDocument::create([
                'tender_id' => $tender->id,
                'folder_id' => $file['folder_id'] ?? null,
                'file_id' => $file['file_id'],
                'name' => $file['name'],
                'path' => $folderPath,
                'link' => 'https://drive.google.com/file/d/'.$file['file_id'].'/view',
            ]);
        }

        return $uploaded;
    }

    public function resolveFolderPath(Tender $tender, ?Project $project = null): string
    {
        $tenderName = trim((string) ($tender->name ?? ''));
        if ($tenderName === '') {
            $tenderName = 'Tender'.$tender->id;
        }

        $base = 'Tenderi/'.$tenderName.'/Ulazne ponude';

        if ($project && trim((string) $project->name) !== '') {
            return $base.'/'.Str::slug($project->name);
        }

        return $base.'/Opste';
    }

    private function resolveProject(Tender $tender, ListaPonuda $lista): ?Project
    {
        if ($lista->project_id) {
            return Project::query()->find($lista->project_id);
        }

        return Project::query()
            ->where('tender_id', $tender->id)
            ->orderByRaw("CASE WHEN status = 'aktivan' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->first();
    }
}
