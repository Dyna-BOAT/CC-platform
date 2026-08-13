<?php

namespace App\Services\Predmer;

use App\Http\Adapter\TenderStorage;
use App\Models\Project;
use App\Models\Tender;
use App\Models\TenderDocument;
use App\Models\TenderPonuda;
use Illuminate\Http\UploadedFile;

class PredmerDriveUploadService
{
    public function __construct(
        private readonly TenderStorage $storage,
        private readonly TenderLatestPonudaPathResolver $pathResolver,
        private readonly TenderPredmerFileCollector $fileCollector,
    ) {}

    /**
     * @return array{folder_path: string, verzija_br: int, ponuda_id: int|null, files: list<array>}
     */
    public function driveStatus(Tender $tender): array
    {
        try {
            $sources = $this->pathResolver->resolveSources($tender);
            $resolved = $this->pathResolver->resolve($tender);
            $files = $this->fileCollector->collectFromSources($sources['scan_paths']);

            return array_merge($resolved, [
                'files' => $files,
                'scan_sources' => $sources['scan_paths'],
                'prihvacena_ponuda_verzija' => $sources['prihvacena_ponuda']?->verzija_br,
                'error' => null,
            ]);
        } catch (\Throwable $e) {
            $verzija = $this->guessNextVerzija($tender);

            return [
                'folder_path' => $this->folderPath($tender, $verzija),
                'verzija_br' => $verzija,
                'ponuda_id' => TenderPonuda::where('tender_id', $tender->id)->where('verzija_br', $verzija)->value('id'),
                'source_label' => 'poslednja_ponuda',
                'prihvacena' => false,
                'files' => [],
                'scan_sources' => [],
                'prihvacena_ponuda_verzija' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param  list<UploadedFile>  $uploadedFiles
     * @return array{folder_path: string, verzija_br: int, uploaded: int, names: list<string>}
     */
    public function upload(Project $project, array $uploadedFiles): array
    {
        $tender = $project->tender;
        if (! $tender) {
            return app(PredmerProjectArchiveService::class)->upload($project, $uploadedFiles);
        }

        $status = $this->driveStatus($tender);
        $folderPath = $status['folder_path'];
        $verzija = (int) $status['verzija_br'];

        $ponuda = TenderPonuda::firstOrCreate(
            [
                'tender_id' => $tender->id,
                'verzija_br' => $verzija,
            ],
            [
                'user_id' => auth()->id(),
                'prihvacena' => 'ne',
                'valuta' => 'RSD',
            ]
        );

        $names = [];
        foreach ($uploadedFiles as $file) {
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                continue;
            }
            $ext = strtolower($file->getClientOriginalExtension());
            if (!in_array($ext, ['xlsx', 'xls', 'csv', 'zip', 'pdf'], true)) {
                continue;
            }

            $uploaded = $this->storage->uploadFile($folderPath, $file);
            $names[] = $uploaded['name'];

            TenderDocument::create([
                'tender_id' => $tender->id,
                'tender_ponuda_id' => $ponuda->id,
                'folder_id' => $uploaded['folder_id'],
                'file_id' => $uploaded['file_id'],
                'name' => $uploaded['name'],
                'path' => $folderPath,
                'link' => 'https://drive.google.com/file/d/' . $uploaded['file_id'] . '/view',
            ]);
        }

        if ($names === []) {
            throw new \RuntimeException('Nijedan validan fajl (xlsx, xls, csv, zip, pdf) nije uploadovan.');
        }

        return [
            'folder_path' => $folderPath,
            'verzija_br' => $verzija,
            'uploaded' => count($names),
            'names' => $names,
            'source' => 'tender_drive',
        ];
    }

    private function guessNextVerzija(Tender $tender): int
    {
        $fromDb = (int) (TenderPonuda::where('tender_id', $tender->id)->max('verzija_br') ?: 0);
        if ($fromDb > 0) {
            return $fromDb;
        }

        $base = 'Tenderi/' . $tender->name . '/Tenderske Ponude';
        $max = 0;
        try {
            foreach ($this->storage->listContents($base, false) as $item) {
                if (method_exists($item, 'type') && $item->type() === 'dir' && preg_match('/^Ponuda_(\d+)$/i', basename($item->path()), $m)) {
                    $max = max($max, (int) $m[1]);
                }
            }
        } catch (\Throwable) {
            // folder možda ne postoji — kreiramo Ponuda_1
        }

        return $max > 0 ? $max : 1;
    }

    private function folderPath(Tender $tender, int $verzija): string
    {
        return 'Tenderi/' . $tender->name . '/Tenderske Ponude/Ponuda_' . $verzija;
    }
}
