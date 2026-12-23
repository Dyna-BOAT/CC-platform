<?php

namespace App\Services\Ponude;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Offer files kept on the local disk when Google Drive is not configured.
 * Stored ids use the "local:" prefix so existing google_file_id columns still mark a file as present.
 */
class LocalPonudaFileStore
{
    public const PREFIX = 'local:';

    public static function isLocalId(?string $fileId): bool
    {
        return is_string($fileId) && str_starts_with($fileId, self::PREFIX);
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return list<array{file_id: string, name: string, folder_id: string, webViewLink: null}>
     */
    public function storeMany(array $files, string $directory): array
    {
        $stored = [];
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $stored[] = $this->store($file, $directory);
        }

        return $stored;
    }

    /**
     * @return array{file_id: string, name: string, folder_id: string, webViewLink: null}
     */
    public function store(UploadedFile $file, string $directory): array
    {
        $directory = trim(str_replace(['..', '\\'], '', $directory), '/');
        if ($directory === '') {
            $directory = 'ponuda-dokumenti';
        }

        $original = $file->getClientOriginalName() ?: 'dokument';
        $safe = Str::slug(pathinfo($original, PATHINFO_FILENAME));
        if ($safe === '') {
            $safe = 'dokument';
        }
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $basename = Str::uuid()->toString().'_'.$safe.($extension !== '' ? '.'.$extension : '');

        $relative = $directory.'/'.$basename;
        Storage::disk('local')->putFileAs($directory, $file, $basename);

        return [
            'file_id' => self::PREFIX.$relative,
            'name' => $original,
            'folder_id' => 'local',
            'webViewLink' => null,
        ];
    }

    public function absolutePath(string $fileId): string
    {
        if (! self::isLocalId($fileId)) {
            throw new RuntimeException('Nije lokalni fajl ponude.');
        }

        $relative = substr($fileId, strlen(self::PREFIX));
        $relative = ltrim(str_replace(['..', '\\'], '', $relative), '/');
        if ($relative === '' || ! Storage::disk('local')->exists($relative)) {
            throw new RuntimeException('Lokalni fajl ponude ne postoji.');
        }

        return Storage::disk('local')->path($relative);
    }
}
