<?php

namespace App\Services\PlanNabavka;

use App\Http\Adapter\TenderStorage;
use App\Models\Project;
use App\Services\Predmer\PredmerExcelReader;
use App\Services\Predmer\PredmerRowNormalizer;
use App\Support\PredmerPositionKey;
use Illuminate\Http\UploadedFile;
use ZipArchive;

class TenderPredmerExcelLoader
{
    public function __construct(
        private readonly TenderStorage $storage,
        private readonly PredmerExcelReader $excelReader,
        private readonly PredmerRowNormalizer $rowNormalizer,
    ) {}

    /**
     * @return array{meta: array, rows: list<array>}
     */
    public function loadFromLatestPonuda(Project $project): array
    {
        $tender = $project->tender;
        if (!$tender) {
            throw new \RuntimeException('Projekat nema tender.');
        }

        $base = 'Tenderi/' . $tender->name . '/Tenderske Ponude';
        $resolved = $this->resolveLatestPonudaFolder($base);
        $files = $this->collectExcelFiles($resolved['folder_path']);
        if ($files === []) {
            throw new \RuntimeException('Nema Excel/ZIP predmera u: ' . $resolved['folder_path']);
        }

        $rows = [];
        $temps = [];
        try {
            foreach ($files as $file) {
                if ($file['extension'] === 'zip') {
                    $zipPath = $this->storage->downloadToTempFile($file['path']);
                    $temps[] = $zipPath;
                    $rows = array_merge($rows, $this->parseZipFile($zipPath, $file['name']));
                    continue;
                }
                $local = $this->storage->downloadToTempFile($file['path']);
                $temps[] = $local;
                $rows = array_merge($rows, $this->parseExcelPath($local, $file['name']));
            }
        } finally {
            foreach ($temps as $t) {
                @is_file($t) && @unlink($t);
            }
        }

        if ($rows === []) {
            throw new \RuntimeException('Nijedan red predmera nije prepoznat u fajlovima ponude.');
        }

        return [
            'meta' => array_merge($resolved, [
                'project_id' => $project->id,
                'tender_id' => $tender->id,
                'files_scanned' => count($files),
                'row_count' => count($rows),
                'source' => 'drive',
            ]),
            'rows' => $rows,
        ];
    }

    /**
     * @param  list<UploadedFile>  $uploadedFiles
     * @return array{meta: array, rows: list<array>}
     */
    public function loadFromUploadedFiles(array $uploadedFiles, Project $project): array
    {
        $rows = [];
        $names = [];
        foreach ($uploadedFiles as $file) {
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                continue;
            }
            $ext = strtolower($file->getClientOriginalExtension());
            if (!in_array($ext, ['xlsx', 'xls', 'csv', 'zip'], true)) {
                continue;
            }
            $names[] = $file->getClientOriginalName();
            if ($ext === 'zip') {
                $rows = array_merge($rows, $this->parseZipFile($file->getRealPath(), $file->getClientOriginalName()));
                continue;
            }
            $rows = array_merge($rows, $this->parseExcelPath($file->getRealPath(), $file->getClientOriginalName()));
        }

        if ($names === []) {
            throw new \RuntimeException('Nijedan validan Excel/ZIP fajl nije prosleđen.');
        }

        if ($rows === []) {
            throw new \RuntimeException('Nijedan red predmera nije prepoznat u uploadovanim fajlovima.');
        }

        return [
            'meta' => [
                'project_id' => $project->id,
                'tender_id' => $project->tender_id,
                'files_scanned' => count($names),
                'row_count' => count($rows),
                'source' => 'upload',
                'file_names' => $names,
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Predmer sa Drive-a (ako ima tender) ili iz uploadovanih fajlova; inače null.
     *
     * @param  list<UploadedFile>|null  $uploadedFiles
     */
    public function loadOptionalForProject(Project $project, ?array $uploadedFiles = null): ?array
    {
        if (!empty($uploadedFiles)) {
            return $this->loadFromUploadedFiles($uploadedFiles, $project);
        }

        $project->loadMissing('tender');
        if (!$project->tender) {
            return null;
        }

        try {
            return $this->loadFromLatestPonuda($project);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return list<array> */
    private function parseExcelPath(string $localPath, string $sourceLabel): array
    {
        $rows = [];
        foreach ($this->excelReader->readFile($localPath) as $item) {
            $mapped = $this->normalizeCells($item['cells'] ?? [], $sourceLabel, $item['sheet'] ?? null);
            if ($mapped !== null) {
                $rows[] = $mapped;
            }
        }

        return $rows;
    }

    /** @return list<array> */
    private function parseZipFile(string $zipPath, string $label): array
    {
        $rows = [];
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return $rows;
        }
        $tmpdir = sys_get_temp_dir() . '/predmer_zip_' . uniqid('', true);
        @mkdir($tmpdir, 0777, true);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!preg_match('/\.(xlsx|xls|csv)$/i', $name)) {
                continue;
            }
            $dest = $tmpdir . '/' . basename($name);
            copy('zip://' . $zipPath . '#' . $name, $dest);
            $rows = array_merge($rows, $this->parseExcelPath($dest, $label . '::' . basename($name)));
        }
        $zip->close();
        array_map('unlink', glob($tmpdir . '/*') ?: []);
        @rmdir($tmpdir);

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $cells
     * @return array<string, mixed>|null
     */
    private function normalizeCells(array $cells, string $sourceLabel, ?string $sheetName): ?array
    {
        if (isset($cells['poz']) && !isset($cells['sifra'])) {
            $cells['sifra'] = $cells['poz'];
            $cells['redni_broj'] = $cells['poz'];
        }

        $norm = $this->rowNormalizer->normalize($cells, [
            'source_file' => $sheetName ? ($sourceLabel . '::' . $sheetName) : $sourceLabel,
            'source_sheet' => $sheetName,
        ]);
        if ($norm === null || ($norm['row_type'] ?? '') === 'grupa') {
            return null;
        }

        $sifra = PredmerPositionKey::normalizeSifra($norm['sifra'] ?? $norm['redni_broj_pozicije'] ?? null);
        $rb = $norm['redni_broj_pozicije'] ?? $sifra;
        $kolicina = $norm['kolicina'] ?? $norm['kolicina_predmer'] ?? null;

        return [
            'redni_broj_pozicije' => $rb,
            'pozicija_predmera' => PredmerPositionKey::pozicijaPredmeraInt($rb ?? $sifra),
            'sifra' => $sifra,
            'opis_aktivnosti' => $norm['opis_aktivnosti'] ?? '',
            'grupa_radova' => $norm['grupa_radova'] ?? $sheetName,
            'jedinica_mere' => $norm['jedinica_mere'] ?? null,
            'kolicina' => $kolicina,
            'kolicina_final' => $kolicina,
            'row_type' => 'stavka',
            '_source_file' => $norm['source_file'] ?? $sourceLabel,
        ];
    }

    private function resolveLatestPonudaFolder(string $basePath): array
    {
        $disk = $this->storage->getDiskForTenders();
        $basePath = trim($basePath, '/');
        if (!$disk->directoryExists($basePath)) {
            throw new \RuntimeException('Folder ponuda ne postoji: ' . $basePath);
        }

        $max = 0;
        $chosen = null;
        foreach ($disk->listContents($basePath, false) as $item) {
            if (($item['type'] ?? '') !== 'dir') {
                continue;
            }
            $name = $item['basename'] ?? basename($item['path'] ?? '');
            if (preg_match('/^Ponuda_(\d+)$/i', $name, $m)) {
                $n = (int) $m[1];
                if ($n >= $max) {
                    $max = $n;
                    $chosen = $name;
                }
            }
        }

        if ($chosen === null) {
            throw new \RuntimeException('Nema foldera Ponuda_N u: ' . $basePath);
        }

        return [
            'folder_path' => $basePath . '/' . $chosen,
            'verzija_br' => $max,
        ];
    }

    /** @return list<array{path: string, name: string, extension: string}> */
    private function collectExcelFiles(string $folderPath): array
    {
        $disk = $this->storage->getDiskForTenders();
        $folderPath = trim($folderPath, '/');
        $out = [];
        foreach ($disk->listContents($folderPath, true) as $item) {
            if (($item['type'] ?? '') !== 'file') {
                continue;
            }
            $path = $item['path'] ?? '';
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (!in_array($ext, ['xlsx', 'xls', 'csv', 'zip'], true)) {
                continue;
            }
            $out[] = [
                'path' => $path,
                'name' => $item['basename'] ?? basename($path),
                'extension' => $ext,
            ];
        }

        return $out;
    }
}
