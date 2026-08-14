<?php

namespace App\Jobs;

use App\Models\AiDocument;
use App\Models\AiProcessingLog;
use App\Models\NormativDocument;
use App\Services\AI\Pipeline\DocumentIngestPipeline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessDocumentForAIJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(
        public readonly int $documentId,
        public readonly ?int $normativDocumentId = null,
    ) {
        if ($this->normativDocumentId !== null) {
            $this->timeout = (int) config('ai.normativi.job_timeout', 1800);
        }
    }

    public function handle(DocumentIngestPipeline $pipeline): void
    {
        $document = AiDocument::query()->findOrFail($this->documentId);

        if (! $document->needsAiIndexing()) {
            $this->markNormativIndexed();

            return;
        }

        if ($this->normativDocumentId !== null) {
            NormativDocument::query()->whereKey($this->normativDocumentId)->update([
                'status' => 'indexing',
                'error' => null,
            ]);
        }

        $started = now();
        $log = AiProcessingLog::query()->create([
            'document_id' => $document->id,
            'project_id' => $document->project_id,
            'status' => 'processing',
            'started_at' => $started,
        ]);

        try {
            $result = $pipeline->process($document);
            $finished = now();
            $log->update([
                'status' => 'completed',
                'finished_at' => $finished,
                'chunks' => $result['chunks'],
                'tokens' => $result['tokens'],
                'duration' => $started->diffInSeconds($finished),
                'error' => null,
            ]);
            $this->markNormativIndexed((int) $result['chunks']);
        } catch (Throwable $e) {
            $finished = now();
            $log->update([
                'status' => 'failed',
                'finished_at' => $finished,
                'duration' => $started->diffInSeconds($finished),
                'error' => $e->getMessage(),
            ]);
            if ($this->normativDocumentId !== null) {
                NormativDocument::query()->whereKey($this->normativDocumentId)->update([
                    'status' => 'index_failed',
                    'error' => $e->getMessage(),
                ]);
            }

            throw $e;
        }
    }

    private function markNormativIndexed(?int $chunks = null): void
    {
        if ($this->normativDocumentId === null) {
            return;
        }

        $values = [
            'status' => 'indexed',
            'error' => null,
            'processed_at' => now(),
        ];
        if ($chunks !== null) {
            $values['qdrant_chunks'] = $chunks;
        }

        NormativDocument::query()->whereKey($this->normativDocumentId)->update($values);
    }
}
