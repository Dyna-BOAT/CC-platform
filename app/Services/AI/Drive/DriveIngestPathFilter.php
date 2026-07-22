<?php

namespace App\Services\AI\Drive;

class DriveIngestPathFilter
{
    /**
     * @param  list<string>  $excludeFragments
     */
    public function isExcludedPath(string $path, array $excludeFragments): bool
    {
        $normalized = str_replace('\\', '/', $path);
        foreach ($excludeFragments as $fragment) {
            $fragment = trim(str_replace('\\', '/', (string) $fragment), '/');
            if ($fragment === '') {
                continue;
            }
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }

    public function isAllowedExtension(string $filename, array $allowedExtensions): bool
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return $ext !== '' && in_array($ext, $allowedExtensions, true);
    }

    public function isAllowedGoogleMime(?string $mime, array $allowedMimes): bool
    {
        return $mime !== null && $mime !== '' && in_array($mime, $allowedMimes, true);
    }

    /**
     * Uploadovani PDF/Word/Excel često imaju mime u FileAttributes, a ne u extraMetadata.
     *
     * @param  list<string>  $allowedMimes
     */
    public function isAllowedUploadMime(?string $mime, array $allowedMimes): bool
    {
        if ($mime === null || $mime === '') {
            return false;
        }

        if (in_array($mime, $allowedMimes, true)) {
            return true;
        }

        return false;
    }

    /**
     * @param  list<string>  $allowedExtensions
     * @param  list<string>  $googleMimes
     * @param  list<string>  $uploadMimes
     */
    public function isIngestibleFile(string $filename, ?string $mime, array $allowedExtensions, array $googleMimes, array $uploadMimes): bool
    {
        return $this->isAllowedGoogleMime($mime, $googleMimes)
            || $this->isAllowedExtension($filename, $allowedExtensions)
            || $this->isAllowedUploadMime($mime, $uploadMimes);
    }

    public function maxBytes(): int
    {
        return max(1, (int) config('ai.drive_ingest.max_bytes', 209715200));
    }

    public function isWithinSizeLimit(?int $sizeBytes): bool
    {
        if ($sizeBytes === null || $sizeBytes <= 0) {
            return true;
        }

        return $sizeBytes <= $this->maxBytes();
    }
}
