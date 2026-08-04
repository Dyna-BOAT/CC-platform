<?php

namespace App\Jobs;

use App\Models\TenderDokumentacijaAnaliza;
use App\Services\Tender\TenderDokumentacijaContextAnalyzer;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Extract + Ollama analiza. Ne koristi ShouldQueue — pokreće se
 * via dispatch()->afterResponse() da radi i bez queue:work.
 */
class RunTenderDokumentacijaAnalizaJob
{
    use Dispatchable, SerializesModels;

    public function __construct(public int $analizaId) {}

    public function handle(?TenderDokumentacijaContextAnalyzer $analyzer = null): void
    {
        $analyzer ??= app(TenderDokumentacijaContextAnalyzer::class);

        $analiza = TenderDokumentacijaAnaliza::query()->with('tender.project')->find($this->analizaId);
        if (! $analiza) {
            return;
        }

        // Već u toku / gotovo — ne dupliraj
        if ($analiza->status === TenderDokumentacijaAnaliza::STATUS_PROCESSING) {
            return;
        }

        $analiza->update([
            'status' => TenderDokumentacijaAnaliza::STATUS_PROCESSING,
            'started_at' => now(),
            'error_message' => null,
        ]);

        try {
            @set_time_limit(900);
            $analyzer->analyze($analiza);

            $analiza->refresh();
            $analiza->update([
                'status' => TenderDokumentacijaAnaliza::STATUS_DONE,
                'finished_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Tender dokumentacija analiza failed', [
                'analiza_id' => $analiza->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            $analiza->update([
                'status' => TenderDokumentacijaAnaliza::STATUS_ERROR,
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
        }
    }
}
