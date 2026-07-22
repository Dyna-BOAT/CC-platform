<?php

namespace App\Jobs;

use App\Models\AiDocument;
use App\Models\AiProcessingLog;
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
    ) {}

    public function handle(DocumentIngestPipeline $pipeline): void
    {
        $document = AiDocument::query()->findOrFail($this->documentId);

        if (! $document->needsAiIndexing()) {
            return;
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
        } catch (Throwable $e) {
            $finished = now();
            $log->update([
                'status' => 'failed',
                'finished_at' => $finished,
                'duration' => $started->diffInSeconds($finished),
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
