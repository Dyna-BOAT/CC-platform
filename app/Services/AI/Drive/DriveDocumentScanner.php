<?php

namespace App\Services\AI\Drive;

use App\Http\Adapter\ProjectStorage;
use App\Models\Project;
use Illuminate\Contracts\Filesystem\Filesystem;

class DriveDocumentScanner
{
    public function __construct(
        private readonly ProjectStorage $projectStorage,
        private readonly DriveIngestPathFilter $filter,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function scan(Project $project): array
    {
        $disk = $this->projectStorage->getDiskForProject($project);
        $roots = $this->resolveConfiguredRoots($disk, (array) config('ai.drive_ingest.roots', []));
        if ($roots === []) {
            $roots = [''];
        }

        $exclude = (array) config('ai.drive_ingest.exclude_path_contains', []);
        $allowedExtensions = (array) config('ai.drive_ingest.allowed_extensions', []);
        $allowedGoogleMimes = (array) config('ai.drive_ingest.google_mimes', []);
        $allowedUploadMimes = (array) config('ai.drive_ingest.allowed_mimes', []);

        $files = [];
        $seenIds = [];
        foreach ($roots as $root) {
            $this->walk(
                $disk,
                trim($root, '/'),
                $exclude,
                $allowedExtensions,
                $allowedGoogleMimes,
                $allowedUploadMimes,
                $files,
                $seenIds
            );
        }

        return $files;
    }

    /**
     * @param  list<string>  $configured
     * @return list<string>
     */
    private function resolveConfiguredRoots(Filesystem $disk, array $configured): array
    {
        $configured = array_values(array_unique(array_filter(array_map(
            fn ($r) => trim(str_replace('\\', '/', (string) $r), '/'),
            $configured
        ))));
        if ($configured === []) {
            return [];
        }

        $available = collect($disk->directories('', false) ?: [])
            ->map(fn ($dir) => str_replace('\\', '/', (string) $dir));
        $resolved = [];

        foreach ($configured as $rootName) {
            if (str_contains($rootName, '/')) {
                if ($this->directoryExistsLoose($disk, $rootName)) {
                    $resolved[] = $rootName;
                }
                continue;
            }

            $exact = $available->first(fn ($dir) => basename($dir) === $rootName);
            if ($exact) {
                $resolved[] = $exact;
                continue;
            }
            if ($this->directoryExistsLoose($disk, $rootName)) {
                $resolved[] = $rootName;
            }
        }

        return array_values(array_unique($resolved));
    }

    private function directoryExistsLoose(Filesystem $disk, string $path): bool
    {
        try {
            return $disk->directoryExists($path);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  list<string>  $exclude
     * @param  list<string>  $allowedExtensions
     * @param  list<string>  $allowedGoogleMimes
     * @param  list<string>  $allowedUploadMimes
     * @param  list<array<string, mixed>>  $out
     * @param  array<string, true>  $seenIds
     */
    private function walk(
        Filesystem $disk,
        string $path,
        array $exclude,
        array $allowedExtensions,
        array $allowedGoogleMimes,
        array $allowedUploadMimes,
        array &$out,
        array &$seenIds,
    ): void {
        if ($this->filter->isExcludedPath($path, $exclude)) {
            return;
        }

        try {
            $contents = $disk->listContents($path, false) ?? [];
        } catch (\Throwable) {
            return;
        }

        foreach ($contents as $item) {
            $itemPath = str_replace('\\', '/', (string) $item->path());

            if ($item->type() === 'dir') {
                $this->walk(
                    $disk,
                    $itemPath,
                    $exclude,
                    $allowedExtensions,
                    $allowedGoogleMimes,
                    $allowedUploadMimes,
                    $out,
                    $seenIds
                );
                continue;
            }

            if ($item->type() !== 'file') {
                continue;
            }

            if ($this->filter->isExcludedPath($itemPath, $exclude)) {
                continue;
            }

            $filename = basename($itemPath);
            $meta = method_exists($item, 'extraMetadata') ? ($item->extraMetadata() ?? []) : [];
            // Masbug stavlja mime u FileAttributes::mimeType(), ne u extraMetadata['mimeType'].
            $mime = $this->resolveMime($item, $meta);
            $googleFileId = isset($meta['id']) ? (string) $meta['id'] : null;

            if (! $this->filter->isIngestibleFile(
                $filename,
                $mime,
                $allowedExtensions,
                $allowedGoogleMimes,
                $allowedUploadMimes
            )) {
                continue;
            }

            $size = null;
            if (method_exists($item, 'fileSize')) {
                try {
                    $size = $item->fileSize();
                } catch (\Throwable) {
                    $size = null;
                }
            }
            if ($size === null && isset($meta['size'])) {
                $size = (int) $meta['size'];
            }
            if (! $this->filter->isWithinSizeLimit($size)) {
                continue;
            }

            if (! $googleFileId || isset($seenIds[$googleFileId])) {
                continue;
            }

            $modified = null;
            if (method_exists($item, 'lastModified')) {
                $modified = $item->lastModified();
            }

            $seenIds[$googleFileId] = true;
            $out[] = [
                'google_file_id' => $googleFileId,
                'filename' => $filename,
                'path' => $itemPath,
                'mime' => $mime,
                'size' => $size,
                'modified' => is_int($modified) ? $modified : null,
            ];
        }
    }

    /**
     * @param  object  $item
     * @param  array<string, mixed>  $meta
     */
    private function resolveMime(object $item, array $meta): ?string
    {
        if (method_exists($item, 'mimeType')) {
            try {
                $mime = $item->mimeType();
                if (is_string($mime) && $mime !== '') {
                    return $mime;
                }
            } catch (\Throwable) {
                // fallback below
            }
        }

        if (isset($meta['mimeType']) && is_string($meta['mimeType']) && $meta['mimeType'] !== '') {
            return $meta['mimeType'];
        }

        return null;
    }
}
