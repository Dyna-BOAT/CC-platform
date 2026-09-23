<?php

namespace App\Services\DirectorVoice;

use App\Http\Adapter\TenderStorage;
use App\Models\PonudaDokument;
use Illuminate\Support\Facades\Storage;

class PonudaDocumentFileResolver
{
    public function __construct(
        private readonly TenderStorage $tenderStorage,
    ) {}

    /**
     * @return array{path: string, name: string, cleanup: bool}
     */
    public function resolveToLocalFile(PonudaDokument $document): array
    {
        $local = $this->firstExistingPath([
            (string) ($document->path ?? ''),
            (string) ($document->filename ?? ''),
        ]);

        if ($local !== null) {
            return [
                'path' => $local,
                'name' => (string) ($document->filename ?: basename($local)),
                'cleanup' => false,
            ];
        }

        $fileId = trim((string) ($document->google_file_id ?? ''));
        if ($fileId === '' || $this->looksLikeLocalPlaceholder($fileId)) {
            throw new \RuntimeException('Dokument nema lokalni fajl ni Google Drive ID.');
        }

        $downloaded = $this->tenderStorage->downloadGoogleFileIdToTemp($fileId, $this->extensionHint($document));

        return [
            'path' => $downloaded['path'],
            'name' => $downloaded['name'] ?: (string) ($document->filename ?: 'ponuda.pdf'),
            'cleanup' => true,
        ];
    }

    /**
     * @param  list<string>  $candidates
     */
    private function firstExistingPath(array $candidates): ?string
    {
        foreach ($candidates as $raw) {
            $raw = trim(str_replace('\\', '/', $raw));
            if ($raw === '' || $this->looksLikeDriveId($raw)) {
                continue;
            }

            $paths = [$raw];
            if (! str_starts_with($raw, '/') && ! preg_match('/^[A-Za-z]:\//', $raw)) {
                $paths[] = Storage::disk('public')->path($raw);
                $paths[] = storage_path('app/'.$raw);
                $paths[] = storage_path('app/public/'.$raw);
                $paths[] = public_path('storage/'.$raw);
            }

            foreach ($paths as $path) {
                if (is_file($path)) {
                    return $path;
                }
            }
        }

        return null;
    }

    private function looksLikeDriveId(string $value): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_-]{20,}$/', $value);
    }

    private function looksLikeLocalPlaceholder(string $value): bool
    {
        return in_array(mb_strtolower($value), ['local', 'x', 'path', 'n/a', '-'], true)
            || ! $this->looksLikeDriveId($value);
    }

    private function extensionHint(PonudaDokument $document): string
    {
        $ext = strtolower((string) pathinfo((string) $document->filename, PATHINFO_EXTENSION));

        return $ext !== '' ? $ext : 'pdf';
    }
}
