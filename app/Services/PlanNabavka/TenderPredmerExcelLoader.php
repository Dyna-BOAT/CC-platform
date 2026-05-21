<?php

namespace App\Services\PlanNabavka;

use App\Http\Adapter\TenderStorage;
use App\Models\Project;
use App\Support\PredmerPositionKey;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ZipArchive;

class TenderPredmerExcelLoader
{
    public function __construct(
        private readonly TenderStorage $storage,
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

        $rawRows = [];
        $temps = [];
        try {
            foreach ($files as $file) {
                if ($file['extension'] === 'zip') {
                    $zipPath = $this->storage->downloadToTempFile($file['path']);
                    $temps[] = $zipPath;
                    $this->extractZipExcels($zipPath, $rawRows, $file['name']);
                    continue;
                }
                $local = $this->storage->downloadToTempFile($file['path']);
                $temps[] = $local;
                $this->readExcelFile($local, $file['name'], $rawRows);
            }
        } finally {
            foreach ($temps as $t) {
                @is_file($t) && @unlink($t);
            }
        }

        $rows = [];
        foreach ($rawRows as $cells) {
            $normalized = $this->normalizeRow($cells);
            if ($normalized !== null) {
                $rows[] = $normalized;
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
        $rawRows = [];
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
                $zipPath = $file->getRealPath();
                $this->extractZipExcels($zipPath, $rawRows, $file->getClientOriginalName());
                continue;
            }
            $this->readExcelFile($file->getRealPath(), $file->getClientOriginalName(), $rawRows);
        }

        if ($names === []) {
            throw new \RuntimeException('Nijedan validan Excel/ZIP fajl nije prosleđen.');
        }

        $rows = [];
        foreach ($rawRows as $cells) {
            $normalized = $this->normalizeRow($cells);
            if ($normalized !== null) {
                $rows[] = $normalized;
            }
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

    private function extractZipExcels(string $zipPath, array &$rawRows, string $label): void
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return;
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
            $this->readExcelFile($dest, $label . '::' . basename($name), $rawRows);
        }
        $zip->close();
        array_map('unlink', glob($tmpdir . '/*') ?: []);
        @rmdir($tmpdir);
    }

    private function readExcelFile(string $localPath, string $sourceLabel, array &$rawRows): void
    {
        $spreadsheet = IOFactory::load($localPath);
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $matrix = $sheet->toArray(null, true, true, false);
            if ($matrix === []) {
                continue;
            }
            $headerIdx = $this->detectHeaderRow($matrix);
            $headers = $this->normalizeHeaders($matrix[$headerIdx] ?? []);
            for ($r = $headerIdx + 1, $max = count($matrix); $r < $max; $r++) {
                $line = $matrix[$r] ?? [];
                if ($this->isEmptyLine($line)) {
                    continue;
                }
                $cells = ['_source_file' => $sourceLabel];
                foreach ($headers as $col => $key) {
                    if ($key !== null) {
                        $cells[$key] = $line[$col] ?? null;
                    }
                }
                $rawRows[] = $cells;
            }
        }
    }

    private function detectHeaderRow(array $matrix): int
    {
        $limit = min(20, count($matrix));
        for ($i = 0; $i < $limit; $i++) {
            $line = implode(' ', array_map(fn ($v) => (string) $v, $matrix[$i] ?? []));
            if (preg_match('/(predmer|sifra|šifra|rb|redni|br_predmera|opis|kolicin|jm|jedinica)/ui', $line)) {
                return $i;
            }
        }

        return 0;
    }

    /** @param list<mixed> $headerRow */
    private function normalizeHeaders(array $headerRow): array
    {
        $map = [];
        foreach ($headerRow as $i => $raw) {
            $map[$i] = $this->headerToKey((string) $raw);
        }

        return $map;
    }

    private function headerToKey(string $raw): ?string
    {
        $s = mb_strtolower(trim(preg_replace('/\s+/', ' ', $raw)));
        if ($s === '') {
            return null;
        }
        $aliases = [
            'redni_broj' => ['r.br', 'r br', 'rb', 'redni broj', 'red.br', 'red br'],
            'sifra' => ['šifra', 'sifra', 'oznaka', 'poz.', 'poz'],
            'opis' => ['opis', 'opis radova', 'opis aktivnosti', 'naziv', 'naziv materijala'],
            'jedinica_mere' => ['jm', 'j.m', 'jedinica mere', 'jedinica'],
            'kolicina' => ['količina', 'kolicina', 'kol'],
            'grupa_radova' => ['grupa', 'grupa radova'],
            'br_predmera' => ['br. predmera', 'br predmera', 'broj predmera'],
        ];
        foreach ($aliases as $key => $list) {
            foreach ($list as $a) {
                if ($s === $a || str_contains($s, $a)) {
                    return $key;
                }
            }
        }

        return preg_replace('/[^a-z0-9_]/u', '_', $s) ?: null;
    }

    private function isEmptyLine(array $line): bool
    {
        foreach ($line as $v) {
            if (trim((string) $v) !== '') {
                return false;
            }
        }

        return true;
    }

    private function normalizeRow(array $raw): ?array
    {
        $rb = $this->cell($raw, ['redni_broj', 'br_predmera', 'rb']);
        $sifra = PredmerPositionKey::normalizeSifra($this->cell($raw, ['sifra']));
        $opis = trim((string) ($this->cell($raw, ['opis']) ?? ''));
        $grupa = trim((string) ($this->cell($raw, ['grupa_radova']) ?? ''));
        $jm = trim((string) ($this->cell($raw, ['jedinica_mere']) ?? ''));
        $kolicina = $this->num($this->cell($raw, ['kolicina']));

        if ($rb === null && $sifra === null && $opis === '') {
            return null;
        }
        if (preg_match('/\b(UKUPNO|SUMA)\b/ui', $opis)) {
            return null;
        }
        if ($kolicina === null && $jm === '' && $opis === '' && $sifra !== null) {
            return null;
        }

        $rbStr = $rb !== null ? trim((string) $rb) : null;

        return [
            'redni_broj_pozicije' => $rbStr,
            'pozicija_predmera' => PredmerPositionKey::pozicijaPredmeraInt($rbStr ?? $sifra),
            'sifra' => $sifra,
            'opis_aktivnosti' => $opis,
            'grupa_radova' => $grupa !== '' ? $grupa : null,
            'jedinica_mere' => $jm !== '' ? $jm : null,
            'kolicina' => $kolicina,
            'kolicina_final' => $kolicina,
            'row_type' => ($kolicina === null && $jm === '') ? 'grupa' : 'stavka',
            '_source_file' => $raw['_source_file'] ?? null,
        ];
    }

    private function cell(array $row, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                return $row[$key];
            }
        }

        return null;
    }

    private function num(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return (float) $v;
        }
        $s = str_replace([' ', "\xc2\xa0"], '', (string) $v);
        $s = str_replace(',', '.', $s);
        $s = preg_replace('/[^0-9.\-]/', '', $s);

        return $s === '' ? null : (float) $s;
    }
}
