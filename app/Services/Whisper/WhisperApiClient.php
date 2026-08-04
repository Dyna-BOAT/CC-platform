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

        try {
            $response = Http::timeout(10)
                ->connectTimeout((int) config('whisper.connect_timeout', 15))
                ->get($base.'/');

            return $response->successful()
                ? (array) $response->json()
                : ['status' => 'error', 'http' => $response->status()];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'error' => $e->getMessage()];
        }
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
            throw new RuntimeException(sprintf(
                'Whisper submit failed [%d]: %s',
                $response->status(),
                mb_substr($response->body(), 0, 400)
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
}
