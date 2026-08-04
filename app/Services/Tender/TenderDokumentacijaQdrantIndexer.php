<?php

namespace App\Services\Tender;

use App\Models\AiDocument;
use App\Models\AiProcessingLog;
use App\Models\Tender;
use App\Models\TenderDokumentacijaAnaliza;
use App\Services\AI\Pipeline\DocumentIngestPipeline;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Upis extractovanog teksta tender dokumentacije u ai_documents + Qdrant (scp_tenders).
 */
class TenderDokumentacijaQdrantIndexer
{
    public const SOURCE = 'tender_analiza';

    public const COLLECTION_KEY = 'tenders';

    public function __construct(
        private readonly DocumentIngestPipeline $pipeline,
    ) {}

    /**
     * @param  list<string>|null  $sheets
     * @return array{ok: bool, document_id?: int, chunks?: int, error?: string}
     */
    public function indexExtractedSource(
        TenderDokumentacijaAnaliza $analiza,
        Tender $tender,
        string $path,
        string $name,
        string $fullText,
        ?array $sheets = null,
        ?string $extension = null,
    ): array {
        $text = trim($fullText);
        if ($text === '') {
            return ['ok' => false, 'error' => 'Prazan tekst — ništa za Qdrant.'];
        }

        $sheetKey = $sheets ? implode('|', $sheets) : '';
        $externalId = 'tender_analiza:'.$analiza->id.':'.substr(hash('sha256', $path.'#'.$sheetKey), 0, 24);

        $title = $name;
        if ($sheets) {
            $title .= ' ['.implode(', ', $sheets).']';
        }

        $docType = $this->guessDocumentType($name, $extension);

        $existing = AiDocument::query()->where('external_id', $externalId)->first();
        $version = $existing ? ((int) $existing->version + 1) : 1;

        try {
            $document = AiDocument::query()->updateOrCreate(
                ['external_id' => $externalId],
                [
                    'project_id' => optional($tender->project)->id,
                    'tender_id' => $tender->id,
                    'analiza_id' => $analiza->id,
                    'document_type' => $docType,
                    'source' => self::SOURCE,
                    'title' => Str::limit($title, 250, ''),
                    'content' => $text,
                    'content_hash' => hash('sha256', $text),
                    'mime_type' => $this->mimeForExtension($extension),
                    'drive_path' => $path,
                    'uploaded_by' => $analiza->created_by,
                    'version' => $version,
                    'status' => 'active',
                    'collection_key' => self::COLLECTION_KEY,
                ]
            );

            // Force reindex when content changed
            $document->touch();

            $started = now();
            $log = AiProcessingLog::query()->create([
                'document_id' => $document->id,
                'project_id' => $document->project_id,
                'status' => 'processing',
                'started_at' => $started,
            ]);

            $result = $this->pipeline->process($document);

            $finished = now();
            $log->update([
                'status' => 'completed',
                'finished_at' => $finished,
                'chunks' => $result['chunks'],
                'tokens' => $result['tokens'],
                'duration' => $started->diffInSeconds($finished),
                'error' => null,
            ]);

            return [
                'ok' => true,
                'document_id' => (int) $document->id,
                'chunks' => (int) $result['chunks'],
                'collection' => (string) ($result['collection'] ?? ''),
            ];
        } catch (\Throwable $e) {
            Log::error('Tender Qdrant index failed', [
                'analiza_id' => $analiza->id,
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    private function guessDocumentType(string $name, ?string $extension): string
    {
        $n = mb_strtolower($name);
        if (str_contains($n, 'predmer') || str_contains($n, 'predračun') || str_contains($n, 'predracun') || str_contains($n, 'ponuda')) {
            return 'tender_predmer';
        }
        if (str_contains($n, 'tehnič') || str_contains($n, 'tehnick') || str_contains($n, 'opis')) {
            return 'tender_tehnicki_opis';
        }
        if (str_contains($n, 'crtež') || str_contains($n, 'crtez') || str_contains($n, 'drawing') || str_contains($n, 'nacrt')) {
            return 'tender_drawing';
        }
        if (($extension ?? '') === 'pdf') {
            return 'tender_pdf';
        }

        return 'tender_dokumentacija';
    }

    private function mimeForExtension(?string $extension): ?string
    {
        return match (strtolower((string) $extension)) {
            'pdf' => 'application/pdf',
            'xlsx', 'xls' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'docx', 'doc' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'txt' => 'text/plain',
            default => null,
        };
    }
}
