<?php

namespace App\Services\AI\Drive;

use App\Models\Project;
use App\Services\AI\Drive\Extractors\DocxTextExtractor;
use App\Services\AI\Drive\Extractors\PdfTextExtractor;
use App\Services\AI\Drive\Extractors\PlainTextExtractor;
use App\Services\AI\Drive\Extractors\SpreadsheetTextExtractor;

class DriveFileTextExtractor
{
    public function __construct(
        private readonly DocxTextExtractor $docx,
        private readonly SpreadsheetTextExtractor $spreadsheet,
        private readonly PdfTextExtractor $pdf,
        private readonly PlainTextExtractor $plain,
        private readonly GoogleDriveExportReader $googleExport,
        private readonly DriveIngestTextNormalizer $normalizer,
    ) {}

    /**
     * @param  array<string, mixed>  $file
     */
    public function extractFromDriveFile(Project $project, array $file, string $localPath): string
    {
        $mime = isset($file['mime']) ? (string) $file['mime'] : null;
        $filename = (string) ($file['filename'] ?? basename($localPath));
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $googleFileId = (string) ($file['google_file_id'] ?? '');

        if ($this->isGoogleNativeMime($mime)) {
            $text = $this->googleExport->exportText($project, $googleFileId, (string) $mime);
        } else {
            $text = $this->extractLocalFile($localPath, $extension);
        }

        return $this->normalizer->normalize($text);
    }

    private function extractLocalFile(string $path, string $extension): string
    {
        if ($this->docx->supports($extension)) {
            return $this->docx->extract($path);
        }
        if ($this->spreadsheet->supports($extension)) {
            return $this->spreadsheet->extract($path);
        }
        if ($this->pdf->supports($extension)) {
            return $this->pdf->extract($path);
        }
        if ($this->plain->supports($extension)) {
            return $this->plain->extract($path);
        }

        throw new \RuntimeException('Nepodržan tip fajla: .'.$extension);
    }

    private function isGoogleNativeMime(?string $mime): bool
    {
        if ($mime === null || $mime === '') {
            return false;
        }

        return in_array($mime, (array) config('ai.drive_ingest.google_mimes', []), true);
    }
}
