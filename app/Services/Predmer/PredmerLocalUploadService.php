<?php

namespace App\Services\Predmer;

use App\Models\Project;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Lokalni Excel/ZIP predmer upload kad projekat nema tender (nema Drive putanje).
 */
class PredmerLocalUploadService
{
    public function relativeDir(Project $project): string
    {
        return 'predmer_local/'.$project->id;
    }

    public function absoluteDir(Project $project): string
    {
        return Storage::disk('local')->path($this->relativeDir($project));
    }

    /**
     * @return array{folder_path: string, files: list<array{path: string, name: string, extension: string, source_label: string, local_path: string}>, error: null}
     */
    public function status(Project $project): array
    {
        return [
            'folder_path' => $this->relativeDir($project),
            'files' => $this->listFiles($project),
            'scan_sources' => [[
                'label' => 'lokalni_upload',
                'path' => $this->relativeDir($project),
            ]],
            'verzija_br' => null,
            'prihvacena_ponuda_verzija' => null,
            'error' => null,
            'source' => 'local',
        ];
    }

    /**
     * @return list<array{path: string, name: string, extension: string, source_label: string, local_path: string}>
     */
    public function listFiles(Project $project): array
    {
        $disk = Storage::disk('local');
        $dir = $this->relativeDir($project);
        if (! $disk->exists($dir)) {
            return [];
        }

        $out = [];
        foreach ($disk->files($dir) as $path) {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (! in_array($ext, ['xlsx', 'xls', 'csv', 'zip', 'pdf'], true)) {
                continue;
            }
            $name = basename($path);
            // strip uuid prefix if present: {uuid}__original.xlsx
            $display = preg_replace('/^[0-9a-f-]{36}__/i', '', $name) ?: $name;
            $out[] = [
                'path' => $path,
                'name' => $display,
                'extension' => $ext,
                'source_label' => 'lokalni_upload',
                'local_path' => $disk->path($path),
            ];
        }

        usort($out, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * @param  list<UploadedFile>  $uploadedFiles
     * @return array{folder_path: string, uploaded: int, names: list<string>, source: string}
     */
    public function upload(Project $project, array $uploadedFiles): array
    {
        $disk = Storage::disk('local');
        $dir = $this->relativeDir($project);
        $disk->makeDirectory($dir);

        $names = [];
        foreach ($uploadedFiles as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $ext = strtolower($file->getClientOriginalExtension());
            if (! in_array($ext, ['xlsx', 'xls', 'csv', 'zip', 'pdf'], true)) {
                continue;
            }
            $original = $file->getClientOriginalName();
            $safe = preg_replace('/[^A-Za-z0-9._\- ()čćžšđČĆŽŠĐ]+/u', '_', $original) ?: ('predmer.'.$ext);
            $storedName = (string) Str::uuid().'__'.$safe;
            $disk->putFileAs($dir, $file, $storedName);
            $names[] = $safe;
        }

        if ($names === []) {
            throw new \RuntimeException('Nijedan validan fajl (xlsx, xls, csv, zip, pdf) nije uploadovan.');
        }

        return [
            'folder_path' => $dir,
            'uploaded' => count($names),
            'names' => $names,
            'source' => 'local',
            'verzija_br' => null,
        ];
    }
}
