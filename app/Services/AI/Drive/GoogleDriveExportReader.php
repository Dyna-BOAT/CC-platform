<?php

namespace App\Services\AI\Drive;

use App\Http\Adapter\ProjectStorage;
use App\Models\Project;

class GoogleDriveExportReader
{
    public function __construct(
        private readonly ProjectStorage $projectStorage,
    ) {}

    public function exportText(Project $project, string $fileId, string $mimeType): string
    {
        $service = $this->projectStorage->getDriveServiceForProject($project);
        $exportMime = $this->exportMimeFor($mimeType);

        $response = $service->files->export($fileId, $exportMime, [
            'alt' => 'media',
        ]);

        if ($response instanceof \Psr\Http\Message\ResponseInterface) {
            return trim((string) $response->getBody());
        }

        return trim((string) $response);
    }

    public function fileMetadata(Project $project, string $fileId): ?array
    {
        $service = $this->projectStorage->getDriveServiceForProject($project);

        try {
            $file = $service->files->get($fileId, [
                'fields' => 'id,name,mimeType,size,modifiedTime',
                'supportsAllDrives' => true,
            ]);
        } catch (\Throwable) {
            return null;
        }

        return [
            'id' => (string) $file->getId(),
            'name' => (string) $file->getName(),
            'mimeType' => (string) $file->getMimeType(),
            'size' => $file->getSize() !== null ? (int) $file->getSize() : null,
            'modifiedTime' => $file->getModifiedTime() ?: null,
        ];
    }

    private function exportMimeFor(string $mimeType): string
    {
        return match ($mimeType) {
            'application/vnd.google-apps.document' => 'text/plain',
            'application/vnd.google-apps.spreadsheet' => 'text/csv',
            default => 'text/plain',
        };
    }
}
