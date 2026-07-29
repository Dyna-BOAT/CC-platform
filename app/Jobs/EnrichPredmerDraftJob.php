<?php

namespace App\Jobs;

use App\Models\PredmerPrepareDraft;
use App\Services\Predmer\Contracts\PredmerAiEnrichmentAgent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class EnrichPredmerDraftJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly int $draftId,
    ) {}

    public function handle(PredmerAiEnrichmentAgent $agent): void
    {
        @set_time_limit(0);

        $draft = PredmerPrepareDraft::query()->find($this->draftId);
        if (! $draft) {
            return;
        }

        $payload = $draft->payload ?? [];
        $meta = $payload['meta'] ?? [];
        $meta['ai_enrichment_status'] = 'processing';
        $meta['ai_enrichment_started_at'] = now()->toIso8601String();
        $payload['meta'] = $meta;
        $draft->payload = $payload;
        $draft->save();

        try {
            $enriched = $agent->enrich($payload);
            $meta = $enriched['meta'] ?? [];
            $meta['ai_enrichment_status'] = 'done';
            $meta['ai_enrichment_finished_at'] = now()->toIso8601String();
            $enriched['meta'] = $meta;

            $draft->payload = $enriched;
            $draft->row_count = count($enriched['rows'] ?? []);
            $draft->save();
            $draft->syncNormalizedRowsFromPayload();
        } catch (\Throwable $e) {
            Log::error('Predmer draft AI enrichment failed', [
                'draft_id' => $this->draftId,
                'message' => $e->getMessage(),
            ]);

            $meta = $payload['meta'] ?? [];
            $meta['ai_enrichment_status'] = 'failed';
            $meta['ai_enrichment_error'] = mb_substr($e->getMessage(), 0, 500);
            $meta['ai_enrichment_finished_at'] = now()->toIso8601String();
            $payload['meta'] = $meta;
            $draft->payload = $payload;
            $draft->save();
            $draft->syncNormalizedRowsFromPayload();
        }
    }
}
