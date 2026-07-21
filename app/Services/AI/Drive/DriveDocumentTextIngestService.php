<?php

namespace App\Services\AI\Drive;

use App\Http\Adapter\ProjectStorage;
use App\Models\AiDocument;
use App\Models\Project;
use Illuminate\Support\Carbon;

class DriveDocumentTextIngestService
{
    public function __construct(
        private readonly DriveDocumentScanner $scanner,
        private readonly DriveFileTextExtractor $extractor,
        private readonly DriveDocumentClassifier $classifier,
        private readonly DriveIngestTextNormalizer $normalizer,
        private readonly ProjectStorage $projectStorage,
    ) {}

    /**
     * @return array{scanned: int, ingested: int, skipped: int, failed: int, errors: list<string>}
     */
    public function ingestProject(Project $project, ?int $limit = null): array
    {
        $stats = [
            'scanned' => 0,
            'ingested' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        $files = $this->scanner->scan($project);
        $stats['scanned'] = count($files);

        if ($limit !== null && $limit > 0) {
            $files = array_slice($files, 0, $limit);
        }

        foreach ($files as $file) {
            try {
                $result = $this->ingestFile($project, $file);
                if ($result === 'ingested') {
                    $stats['ingested']++;
                } else {
                    $stats['skipped']++;
                }
            } catch (\Throwable $e) {
                $stats['failed']++;
                $stats['errors'][] = ($file['path'] ?? '?').': '.$e->getMessage();
            }
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $file
     */
    public function ingestFile(Project $project, array $file): string
    {
        $googleFileId = (string) ($file['google_file_id'] ?? '');
        if ($googleFileId === '') {
            throw new \InvalidArgumentException('Nedostaje google_file_id.');
        }

        $externalId = 'drive:'.$googleFileId;
        $mime = isset($file['mime']) ? (string) $file['mime'] : null;
        $isGoogleNative = $mime !== null && in_array($mime, (array) config('ai.drive_ingest.google_mimes', []), true);

        $tempPath = null;
        try {
            if ($isGoogleNative) {
                $text = $this->extractor->extractFromDriveFile($project, $file, '');
            } else {
                $tempPath = $this->projectStorage->downloadToTempFile(
                    $project,
                    (string) $file['path'],
                    pathinfo((string) ($file['filename'] ?? 'file.bin'), PATHINFO_EXTENSION) ?: 'bin'
                );
                $text = $this->extractor->extractFromDriveFile($project, $file, $tempPath);
            }
            if ($text === '') {
                return 'skipped';
            }

            $hash = $this->normalizer->hash($text);
            $existing = AiDocument::query()
                ->where('source', 'drive')
                ->where('external_id', $externalId)
                ->first();

            if ($existing && $existing->content_hash === $hash) {
                return 'skipped';
            }

            $classification = $this->classifier->classify((string) ($file['path'] ?? ''));
            $modifiedAt = isset($file['modified']) && is_int($file['modified'])
                ? Carbon::createFromTimestamp($file['modified'])
                : null;

            AiDocument::query()->updateOrCreate(
                [
                    'source' => 'drive',
                    'external_id' => $externalId,
                ],
                [
                    'project_id' => $project->id,
                    'document_type' => $classification['document_type'],
                    'title' => (string) ($file['filename'] ?? $googleFileId),
                    'content' => $text,
                    'content_hash' => $hash,
                    'mime_type' => $mime,
                    'drive_path' => (string) ($file['path'] ?? null),
                    'drive_size' => isset($file['size']) ? (int) $file['size'] : null,
                    'drive_modified_at' => $modifiedAt,
                    'version' => ($existing?->version ?? 0) + 1,
                    'status' => 'active',
                    'collection_key' => $classification['collection_key'],
                ]
            );

            return 'ingested';
        } finally {
            if ($tempPath && is_file($tempPath)) {
                @unlink($tempPath);
            }
        }
    }
}
