<?php

namespace App\Jobs;

use App\Models\NormativDocument;
use App\Services\AI\Normativi\NormativPdfIngestService;
use App\Services\AI\Ocr\PaddleOcrException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessNormativPdfBatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 60;

    public int $maxExceptions = 3;

    public int $timeout;

    public function __construct(
        public readonly int $normativDocumentId,
    ) {
        $this->timeout = (int) config('ai.normativi.job_timeout', 1800);
    }

    public function handle(NormativPdfIngestService $service): void
    {
        $document = NormativDocument::query()->findOrFail($this->normativDocumentId);

        try {
            $result = $service->processNextBatch($document);

            if (! $result['complete']) {
                self::dispatch($document->id);

                return;
            }

            ProcessDocumentForAIJob::dispatch(
                (int) $result['ai_document_id'],
                $document->id
            );
        } catch (PaddleOcrException $e) {
            if ($e->reason === 'busy') {
                $document->update([
                    'status' => 'ocr_queued',
                    'error' => null,
                ]);
                $this->release(30);

                return;
            }

            $document->update([
                'status' => 'ocr_failed',
                'error' => $e->getMessage(),
            ]);

            throw $e;
        } catch (Throwable $e) {
            $document->update([
                'status' => 'ocr_failed',
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
