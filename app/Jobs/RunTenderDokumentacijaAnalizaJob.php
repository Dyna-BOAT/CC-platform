<?php

namespace App\Jobs;

use App\Models\TenderDokumentacijaAnaliza;
use App\Models\TenderDokumentacijaAnalizaFinding;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Skeleton: kasnije extract + Qdrant + Ollama compare.
 * Za sada označi analizu kao done sa placeholder finding-om.
 */
class RunTenderDokumentacijaAnalizaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public function __construct(public int $analizaId) {}

    public function handle(): void
    {
        $analiza = TenderDokumentacijaAnaliza::query()->find($this->analizaId);
        if (! $analiza) {
            return;
        }

        $analiza->update([
            'status' => TenderDokumentacijaAnaliza::STATUS_PROCESSING,
            'started_at' => now(),
            'error_message' => null,
        ]);

        try {
            $sources = $analiza->selected_sources ?? [];
            $sourceNames = collect($sources)
                ->map(function ($s) {
                    $name = $s['name'] ?? basename((string) ($s['path'] ?? ''));
                    $sheets = $s['sheets'] ?? null;
                    if (is_array($sheets) && $sheets !== []) {
                        return $name.' ['.implode(', ', $sheets).']';
                    }

                    return $name;
                })
                ->filter()
                ->values()
                ->all();

            // Placeholder dok ne povežemo Ollama/Qdrant pipeline
            TenderDokumentacijaAnalizaFinding::query()->create([
                'analiza_id' => $analiza->id,
                'severity' => 'medium',
                'category' => 'sistem',
                'title' => 'Analiza pripremljena — AI poređenje sledi',
                'reason' => 'Izabrani dokumenti su sačuvani. Automatska AI analiza (predmer ↔ dokumentacija) biće povezana u sledećem koraku.',
                'source_quote' => $sourceNames !== [] ? implode('; ', $sourceNames) : null,
                'suggestion' => 'Pregledaj ček-listu i sačekaj puni AI izveštaj, ili ručno označi sporno iz dokumentacije.',
                'sort_order' => 1,
            ]);

            $analiza->update([
                'status' => TenderDokumentacijaAnaliza::STATUS_DONE,
                'finished_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Tender dokumentacija analiza failed', [
                'analiza_id' => $analiza->id,
                'error' => $e->getMessage(),
            ]);
            $analiza->update([
                'status' => TenderDokumentacijaAnaliza::STATUS_ERROR,
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
        }
    }
}
