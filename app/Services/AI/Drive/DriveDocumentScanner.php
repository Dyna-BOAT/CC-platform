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
        $roots = $this->resolveRoots($disk);
        $exclude = (array) config('ai.drive_ingest.exclude_path_contains', []);
        $allowedExtensions = (array) config('ai.drive_ingest.allowed_extensions', []);
        $allowedGoogleMimes = (array) config('ai.drive_ingest.google_mimes', []);

        $files = [];
        foreach ($roots as $root) {
            $this->walk($disk, trim($root, '/'), $exclude, $allowedExtensions, $allowedGoogleMimes, $files);
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    private function resolveRoots(Filesystem $disk): array
    {
        $configured = array_values(array_unique(array_filter((array) config('ai.drive_ingest.roots', []))));
        if ($configured === []) {
            return [''];
        }

        $available = collect($disk->directories('', false) ?: []);
        $resolved = [];

        foreach ($configured as $rootName) {
            $rootName = trim($rootName, '/');
            $exact = $available->first(fn ($dir) => basename(str_replace('\\', '/', $dir)) === $rootName);
            if ($exact) {
                $resolved[] = str_replace('\\', '/', $exact);
                continue;
            }
            if ($disk->directoryExists($rootName)) {
                $resolved[] = $rootName;
            }
        }

        return array_values(array_unique($resolved));
    }

    /**
     * @param  list<string>  $exclude
     * @param  list<string>  $allowedExtensions
     * @param  list<string>  $allowedGoogleMimes
     * @param  list<array<string, mixed>>  $out
     */
    private function walk(
        Filesystem $disk,
        string $path,
        array $exclude,
        array $allowedExtensions,
        array $allowedGoogleMimes,
        array &$out,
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
                $this->walk($disk, $itemPath, $exclude, $allowedExtensions, $allowedGoogleMimes, $out);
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
            $mime = isset($meta['mimeType']) ? (string) $meta['mimeType'] : null;
            $googleFileId = isset($meta['id']) ? (string) $meta['id'] : null;

            $isGoogleNative = $this->filter->isAllowedGoogleMime($mime, $allowedGoogleMimes);
            $hasAllowedExt = $this->filter->isAllowedExtension($filename, $allowedExtensions);

            if (! $isGoogleNative && ! $hasAllowedExt) {
                continue;
            }

            $size = isset($meta['size']) ? (int) $meta['size'] : null;
            if (! $this->filter->isWithinSizeLimit($size)) {
                continue;
            }

            if (! $googleFileId) {
                continue;
            }

            $modified = null;
            if (method_exists($item, 'lastModified')) {
                $modified = $item->lastModified();
            }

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
}
