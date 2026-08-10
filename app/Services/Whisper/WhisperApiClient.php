<?php

namespace App\Services\Whisper;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class WhisperApiClient
{
    public function enabled(): bool
    {
        return (bool) config('whisper.enabled', true)
            && filled(config('whisper.base_url'));
    }

    public function health(): array
    {
        $base = rtrim((string) config('whisper.base_url'), '/');
        if ($base === '') {
            return ['status' => 'error', 'error' => 'WHISPER_BASE_URL nije setovan'];
        }

        // /health prvo (JSON). / može biti HTML panel na starijim whisper verzijama.
        $paths = ['/health', '/'];
        $lastError = null;

        foreach ($paths as $path) {
            try {
                $response = Http::timeout(30)
                    ->connectTimeout(20)
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'User-Agent' => 'Collision-WhisperClient/1.0',
                    ])
                    ->get($base.$path);

                if (! $response->successful()) {
                    $lastError = 'HTTP '.$response->status().' na '.$path;
                    continue;
                }

                $body = trim((string) $response->body());
                $json = json_decode($body, true);

                if (is_array($json) && strtoupper((string) ($json['status'] ?? '')) === 'OK') {
                    return $json;
                }

                // HTML panel (stari root) — tunnel živi
                if (
                    str_starts_with($body, '<!')
                    || str_contains($body, 'eSastanakZapisnik')
                    || str_contains($body, 'Whisper panel')
                ) {
                    if ($path === '/health') {
                        $lastError = '/health nije JSON';
                        continue;
                    }

                    return ['status' => 'OK', 'service' => 'Whisper panel (HTML)', 'via' => $path];
                }

                $lastError = 'Neočekivan odgovor na '.$path.': '.mb_substr($body, 0, 120);
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                Log::warning('Whisper health check failed', [
                    'url' => $base.$path,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'status' => 'error',
            'error' => $lastError ?: 'Whisper nedostupan',
            'base_url' => $base,
        ];
    }

    /**
     * @return array{job_id: string, status: string, queue_position?: int|null, duration_sec?: float|null}
     */
    public function submit(string $absolutePath, string $filename, ?string $language = null, ?int $beamSize = null): array
    {
        if (! $this->enabled()) {
            throw new RuntimeException('Whisper API nije uključen (WHISPER_ENABLED / WHISPER_BASE_URL).');
        }
        if (! is_readable($absolutePath)) {
            throw new RuntimeException('Audio fajl nije čitljiv.');
        }

        $base = rtrim((string) config('whisper.base_url'), '/');
        $language = $language ?: (string) config('whisper.language', 'sr');
        $beamSize = $beamSize ?: (int) config('whisper.beam_size', 5);

        try {
            $response = Http::timeout((int) config('whisper.timeout', 120))
                ->connectTimeout((int) config('whisper.connect_timeout', 15))
                ->attach('file', file_get_contents($absolutePath), $filename)
                ->post($base.'/transcribe', [
                    'language' => $language,
                    'beam_size' => $beamSize,
                ]);
        } catch (ConnectionException $e) {
            Log::warning('Whisper API nedostupan', ['base' => $base, 'error' => $e->getMessage()]);
            throw new RuntimeException(
                "Whisper ne odgovara na {$base}. Pokreni whisper-api. ".$e->getMessage(),
                0,
                $e
            );
        }

        if (! $response->successful()) {
            $body = (string) $response->body();
            $json = json_decode($body, true);
            $detail = is_array($json)
                ? (string) ($json['detail'] ?? $json['message'] ?? $json['error'] ?? '')
                : '';

            if ($response->status() === 503) {
                throw new RuntimeException(
                    'Whisper servis je zauzet (red je pun). '
                    .'Pokušaj ponovo za nekoliko minuta.'
                    .($detail !== '' ? ' ('.$detail.')' : '')
                );
            }

            throw new RuntimeException(sprintf(
                'Whisper submit failed [%d]: %s',
                $response->status(),
                mb_substr($detail !== '' ? $detail : $body, 0, 400)
            ));
        }

        $json = $response->json() ?? [];
        $jobId = (string) ($json['job_id'] ?? '');
        if ($jobId === '') {
            throw new RuntimeException('Whisper nije vratio job_id.');
        }

        return [
            'job_id' => $jobId,
            'status' => (string) ($json['status'] ?? 'queued'),
            'queue_position' => $json['queue_position'] ?? null,
            'duration_sec' => $json['duration_sec'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function job(string $jobId): array
    {
        $base = rtrim((string) config('whisper.base_url'), '/');

        try {
            $response = Http::timeout((int) config('whisper.poll_timeout', 30))
                ->connectTimeout((int) config('whisper.connect_timeout', 15))
                ->get($base.'/jobs/'.$jobId);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Whisper poll failed: '.$e->getMessage(), 0, $e);
        }

        if ($response->status() === 404) {
            throw new RuntimeException('Whisper job nije pronađen.');
        }

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Whisper job failed [%d]: %s',
                $response->status(),
                mb_substr($response->body(), 0, 400)
            ));
        }

        return (array) $response->json();
    }

    /**
     * AI zapisnik preko Whisper servisa (Ollama lokalno na Whisper PC-u).
     * Izbegava Tailscale timeout sa Collision servera ka Ollami.
     *
     * @return array{transcript_clean?: string, participants?: string, agenda?: string, conclusions?: string, action_items?: string, summary?: string}
     */
    public function aiFormatZapisnik(
        string $transcript,
        string $title = '',
        string $project = '',
        string $meetingDate = '',
    ): array {
        if (! $this->enabled()) {
            throw new RuntimeException('Whisper API nije uključen (WHISPER_BASE_URL).');
        }

        $base = rtrim((string) config('whisper.base_url'), '/');
        // AI obrada može dugo (Ollama) — duži timeout od običnog chat-a
        $timeout = max(600, (int) config('whisper.timeout', 120) * 2);

        try {
            $response = Http::timeout($timeout)
                ->connectTimeout(30)
                ->asForm()
                ->post($base.'/zapisnik/ai-format', [
                    'transcript' => $transcript,
                    'title' => $title,
                    'project' => $project,
                    'meeting_date' => $meetingDate,
                ]);
        } catch (ConnectionException $e) {
            throw new RuntimeException(
                "Whisper AI nije dostupan na {$base}/zapisnik/ai-format. "
                .'Pokreni Whisper + Cloudflare tunnel + Ollama na PC-u. '.$e->getMessage(),
                0,
                $e
            );
        }

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Whisper AI format failed [%d]: %s',
                $response->status(),
                mb_substr($response->body(), 0, 500)
            ));
        }

        $json = $response->json() ?? [];
        if (! is_array($json)) {
            throw new RuntimeException('Whisper AI nije vratio JSON.');
        }

        return $json;
    }
}
