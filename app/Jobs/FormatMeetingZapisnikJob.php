<?php

namespace App\Jobs;

use App\Models\MeetingZapisnik;
use App\Services\AI\Chat\OllamaChatService;
use App\Services\Meeting\MeetingZapisnikAiFormatter;
use Illuminate\Foundation\Bus\Dispatchable;
use Throwable;

/**
 * Radi posle HTTP odgovora (dispatchAfterResponse) — sprečava nginx/Cloudflare 504
 * dok Qwen/Ollama obrađuju dugačak transkript.
 */
class FormatMeetingZapisnikJob
{
    use Dispatchable;

    public function __construct(
        public readonly int $zapisnikId,
    ) {}

    public function handle(MeetingZapisnikAiFormatter $formatter, OllamaChatService $ollama): void
    {
        @set_time_limit(900);

        $zapisnik = MeetingZapisnik::query()->with(['project:id,name', 'grupaRadova:id,sifra,naziv'])->find($this->zapisnikId);
        if (! $zapisnik) {
            return;
        }

        $transcript = trim((string) ($zapisnik->transcript_raw ?: $zapisnik->transcript));
        if ($transcript === '') {
            $zapisnik->update([
                'ai_status' => 'error',
                'ai_error' => 'Nema transkripta za AI obradu.',
                'status' => 'transcribed',
            ]);

            return;
        }

        $zapisnik->update([
            'ai_status' => 'processing',
            'ai_error' => null,
        ]);

        try {
            $norm = $formatter->format($zapisnik, $transcript);
            $zapisnik->update([
                'transcript' => $norm['transcript_clean'],
                'participants' => $norm['participants'] !== '' ? $norm['participants'] : $zapisnik->participants,
                'agenda' => $norm['agenda'] !== '' ? $norm['agenda'] : $zapisnik->agenda,
                'conclusions' => $norm['conclusions'],
                'action_items' => $norm['action_items'],
                'ai_status' => 'done',
                'ai_error' => null,
                'status' => 'ready',
            ]);
        } catch (Throwable $e) {
            $zapisnik->update([
                'ai_status' => 'error',
                'ai_error' => mb_substr($e->getMessage(), 0, 2000),
                'status' => trim((string) $zapisnik->transcript_raw) !== '' ? 'transcribed' : $zapisnik->status,
            ]);
        } finally {
            $ollama->unloadLoadedModels();
        }
    }
}
