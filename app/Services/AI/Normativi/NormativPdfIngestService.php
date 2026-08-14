<?php

namespace App\Services\AI\Normativi;

use App\Models\AiDocument;
use App\Models\NormativDocument;
use App\Models\NormativDocumentPage;
use App\Services\AI\Ocr\PaddleOcrClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class NormativPdfIngestService
{
    public function __construct(
        private readonly PaddleOcrClient $ocr,
    ) {}

    /**
     * @return array{complete: bool, next_page: ?int, ai_document_id: ?int}
     */
    public function processNextBatch(NormativDocument $document): array
    {
        $document->refresh();
        $path = Storage::disk('local')->path($document->file_path);
        if (! is_readable($path)) {
            throw new \RuntimeException('PDF normativa nije dostupan: '.$document->file_path);
        }

        $startPage = $this->firstMissingPage($document);
        if ($startPage === null) {
            $aiDocument = $this->finalizeDocument($document);

            return [
                'complete' => true,
                'next_page' => null,
                'ai_document_id' => $aiDocument->id,
            ];
        }

        $batchSize = max(1, min(80, (int) config('ai.normativi.ocr_batch_pages', 80)));
        $endPage = $startPage + $batchSize - 1;

        $document->update([
            'status' => 'ocr_processing',
            'current_page' => $startPage,
            'error' => null,
        ]);

        $result = $this->ocr->ocrFile($path, $document->original_name, [
            'start_page' => $startPage,
            'end_page' => $endPage,
            'max_pages' => $batchSize,
            'dpi' => (int) config('ai.normativi.ocr_dpi', 150),
            'lang' => (string) config('ai.normativi.ocr_lang', 'latin'),
            'include_pages' => true,
        ]);

        $totalPages = (int) ($result['pages_total'] ?? 0);
        $pages = is_array($result['pages'] ?? null) ? $result['pages'] : [];
        if ($totalPages <= 0) {
            throw new \RuntimeException('OCR servis nije vratio ukupan broj strana PDF-a.');
        }
        if ($pages === []) {
            throw new \RuntimeException(
                'OCR servis nije vratio tekst po stranama. Ažurirajte PaddleOCR API na verziju sa start_page/end_page podrškom.'
            );
        }

        $firstReturned = (int) ($pages[0]['page'] ?? 0);
        if ($firstReturned !== $startPage) {
            throw new \RuntimeException(
                "OCR servis je vratio stranu {$firstReturned} umesto {$startPage}. Potrebna je start_page/end_page podrška."
            );
        }

        DB::transaction(function () use ($document, $pages, $totalPages, $startPage, $endPage): void {
            foreach ($pages as $page) {
                $pageNumber = (int) ($page['page'] ?? 0);
                if ($pageNumber < $startPage || $pageNumber > min($endPage, $totalPages)) {
                    throw new \RuntimeException("OCR je vratio neočekivanu stranu {$pageNumber}.");
                }

                $content = trim((string) ($page['text'] ?? ''));
                NormativDocumentPage::query()->updateOrCreate(
                    [
                        'normativ_document_id' => $document->id,
                        'page_number' => $pageNumber,
                    ],
                    [
                        'content' => $content,
                        'char_count' => mb_strlen($content),
                        'status' => 'completed',
                        'error' => null,
                    ]
                );
            }

            $stats = NormativDocumentPage::query()
                ->where('normativ_document_id', $document->id)
                ->where('status', 'completed')
                ->selectRaw('COUNT(*) AS pages_count, COALESCE(SUM(char_count), 0) AS chars_count')
                ->first();

            $document->update([
                'page_count' => $totalPages,
                'pages_processed' => (int) ($stats->pages_count ?? 0),
                'chars_extracted' => (int) ($stats->chars_count ?? 0),
                'current_page' => min($endPage, $totalPages),
            ]);
        });

        $document->refresh();
        $nextPage = $this->firstMissingPage($document);
        if ($nextPage !== null) {
            $document->update([
                'status' => 'ocr_queued',
                'current_page' => $nextPage,
            ]);

            return [
                'complete' => false,
                'next_page' => $nextPage,
                'ai_document_id' => null,
            ];
        }

        $aiDocument = $this->finalizeDocument($document);

        return [
            'complete' => true,
            'next_page' => null,
            'ai_document_id' => $aiDocument->id,
        ];
    }

    public function firstMissingPage(NormativDocument $document): ?int
    {
        $completed = NormativDocumentPage::query()
            ->where('normativ_document_id', $document->id)
            ->where('status', 'completed')
            ->pluck('page_number')
            ->mapWithKeys(fn ($page) => [(int) $page => true]);

        if (! $document->page_count) {
            return $completed->isEmpty() ? 1 : ((int) $completed->keys()->max() + 1);
        }

        for ($page = 1; $page <= $document->page_count; $page++) {
            if (! $completed->has($page)) {
                return $page;
            }
        }

        return null;
    }

    private function finalizeDocument(NormativDocument $document): AiDocument
    {
        $pages = NormativDocumentPage::query()
            ->where('normativ_document_id', $document->id)
            ->where('status', 'completed')
            ->orderBy('page_number')
            ->get(['page_number', 'content']);

        if ($pages->isEmpty()) {
            throw new \RuntimeException('Nema OCR stranica za indeksiranje normativa.');
        }

        $header = array_filter([
            'DOKUMENT: '.$document->title,
            $document->edition ? 'IZDANJE: '.$document->edition : null,
            $document->publication_year ? 'GODINA: '.$document->publication_year : null,
            $document->notes ? 'NAPOMENA: '.$document->notes : null,
        ]);
        $content = implode("\n", $header)."\n\n".$pages
            ->map(fn (NormativDocumentPage $page) => sprintf(
                "--- STRANA %d ---\n%s",
                $page->page_number,
                trim((string) $page->content)
            ))
            ->implode("\n\n");
        $content = trim($content);

        if (mb_strlen($content) < 20) {
            throw new \RuntimeException('OCR normativa nije proizveo dovoljno teksta za Qdrant.');
        }

        $aiDocument = AiDocument::query()->updateOrCreate(
            [
                'source' => 'normativ_pdf',
                'external_id' => 'normativ:'.$document->id,
            ],
            [
                'project_id' => null,
                'document_type' => 'normativ',
                'title' => $document->title,
                'content' => $content,
                'content_hash' => hash('sha256', $content),
                'mime_type' => $document->mime_type ?: 'application/pdf',
                'drive_path' => $document->file_path,
                'drive_size' => $document->file_size,
                'drive_modified_at' => now(),
                'uploaded_by' => $document->uploaded_by,
                'version' => 1,
                'status' => 'active',
                'collection_key' => 'normativi',
            ]
        );

        $document->update([
            'status' => 'index_queued',
            'current_page' => $document->page_count,
            'ai_document_id' => $aiDocument->id,
            'error' => null,
        ]);

        return $aiDocument;
    }
}
