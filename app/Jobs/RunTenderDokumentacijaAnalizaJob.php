<?php

namespace App\Jobs;

use App\Models\TenderDokumentacijaAnaliza;
use App\Services\Tender\TenderDokumentacijaContextAnalyzer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Extract tekst izabranih dokumenata/sheetova → pregled konteksta → Ollama (Sporno + ček-lista).
 */
class RunTenderDokumentacijaAnalizaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public function __construct(public int $analizaId) {}

    public function handle(TenderDokumentacijaContextAnalyzer $analyzer): void
    {
        $analiza = TenderDokumentacijaAnaliza::query()->with('tender')->find($this->analizaId);
        if (! $analiza) {
            return;
        }

        $analiza->update([
            'status' => TenderDokumentacijaAnaliza::STATUS_PROCESSING,
            'started_at' => now(),
            'error_message' => null,
        ]);

        try {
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
            ]);
            $analiza->update([
                'status' => TenderDokumentacijaAnaliza::STATUS_ERROR,
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
        }
    }
}
