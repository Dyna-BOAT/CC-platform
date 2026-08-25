<?php

namespace App\Services\AI\Chat;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OllamaChatService
{
    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array{format?: string|array, temperature?: float, num_predict?: int, max_context_chars?: int, num_gpu?: int, keep_alive?: int|string}  $options
     */
    public function chat(array $messages, ?string $model = null, ?int $timeout = null, array $options = []): string
    {
        $base = rtrim((string) config('ai.ollama.base_url'), '/');
        $model = $model
            ?: (string) config('ai.ollama.chat_model', env('OLLAMA_MODEL', 'llama3.1:8b'));
        $timeout = $timeout
            ?? (int) config('ai.ollama.chat_timeout', config('ai.ollama.timeout', 300));
        $connectTimeout = (int) config('ai.ollama.connect_timeout', 15);
        $temperature = (float) ($options['temperature'] ?? 0.2);
        $numPredict = (int) ($options['num_predict'] ?? config('ai.ollama.num_predict', 1024));
        $maxContext = (int) ($options['max_context_chars'] ?? config('ai.ollama.max_context_chars', 12000));
        $format = $options['format'] ?? null;

        // Skrati ekstremno dugačke poruke (VPN + 8B model = spor odgovor)
        $messages = $this->truncateMessages($messages, $maxContext);

        $nativeOptions = [
            'temperature' => $temperature,
            'num_predict' => $numPredict,
        ];
        if (array_key_exists('num_gpu', $options)) {
            $nativeOptions['num_gpu'] = (int) $options['num_gpu'];
        }

        $nativePayload = [
            'model' => $model,
            'messages' => $messages,
            'stream' => false,
            'options' => $nativeOptions,
        ];
        if ($format !== null) {
            $nativePayload['format'] = $format;
        }
        if (array_key_exists('keep_alive', $options)) {
            $nativePayload['keep_alive'] = $options['keep_alive'];
        }

        try {
            // Native /api/chat često bolje radi od /v1 preko Tailscale
            $response = Http::timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->acceptJson()
                ->asJson()
                ->post($base.'/api/chat', $nativePayload);

            if (! $response->successful()) {
                // /v1 ne poštuje options.num_gpu — na 4GB VRAM bi učitao model na CUDA i ubio Whisper.
                if (array_key_exists('num_gpu', $options) && (int) $options['num_gpu'] === 0) {
                    throw new RuntimeException(sprintf(
                        'Ollama /api/chat failed [%d] (CPU-only zapisnik, bez /v1 fallback): %s',
                        $response->status(),
                        mb_substr($response->body(), 0, 400)
                    ));
                }
                $openAiPayload = [
                    'model' => $model,
                    'messages' => $messages,
                    'temperature' => $temperature,
                    'max_tokens' => $numPredict,
                ];
                if ($format === 'json') {
                    $openAiPayload['response_format'] = ['type' => 'json_object'];
                }
                $response = Http::timeout($timeout)
                    ->connectTimeout($connectTimeout)
                    ->acceptJson()
                    ->asJson()
                    ->post($base.'/v1/chat/completions', $openAiPayload);
            }
        } catch (ConnectionException $e) {
            throw new RuntimeException(
                "Ollama ne odgovara na {$base} (timeout {$timeout}s). "
                .'Proveri: 1) da li Ollama radi na tom PC-u 2) Tailscale/VPN 3) ollama list / model '
                .$model.' 4) OLLAMA_TIMEOUT u .env (npr. 300). '
                .'Detalj: '.$e->getMessage(),
                0,
                $e
            );
        }

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Ollama chat failed [%d]: %s',
                $response->status(),
                $response->body()
            ));
        }

        $json = $response->json();
        $content = $json['message']['content']
            ?? $json['choices'][0]['message']['content']
            ?? null;

        if (! is_string($content) || trim($content) === '') {
            throw new RuntimeException('Ollama chat response empty.');
        }

        return trim($content);
    }

    /**
     * Skini učitane Ollama modele sa GPU-a da Whisper CUDA ne ostane bez VRAM-a.
     */
    public function unloadLoadedModels(): void
    {
        $base = rtrim((string) config('ai.ollama.base_url'), '/');
        if ($base === '') {
            return;
        }

        try {
            $ps = Http::timeout(8)->connectTimeout(5)->acceptJson()->get($base.'/api/ps');
            $models = $ps->successful() ? ($ps->json('models') ?? []) : [];
            if (! is_array($models) || $models === []) {
                return;
            }
            foreach ($models as $row) {
                $name = trim((string) (is_array($row) ? ($row['name'] ?? $row['model'] ?? '') : ''));
                if ($name === '') {
                    continue;
                }
                Http::timeout(20)->connectTimeout(5)->acceptJson()->asJson()->post($base.'/api/generate', [
                    'model' => $name,
                    'prompt' => '',
                    'keep_alive' => 0,
                ]);
            }
        } catch (\Throwable) {
            // Whisper opstanak je važniji od ovog cleanup-a.
        }
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @return list<array{role: string, content: string}>
     */
    private function truncateMessages(array $messages, int $maxChars): array
    {
        if ($maxChars < 2000) {
            $maxChars = 2000;
        }

        $total = 0;
        foreach ($messages as $m) {
            $total += mb_strlen((string) ($m['content'] ?? ''));
        }
        if ($total <= $maxChars) {
            return $messages;
        }

        // Zadrži system; skraćuj najduži user content
        foreach ($messages as $i => $m) {
            if (($m['role'] ?? '') !== 'user') {
                continue;
            }
            $content = (string) ($m['content'] ?? '');
            $keep = max(1500, $maxChars - 500);
            if (mb_strlen($content) > $keep) {
                $messages[$i]['content'] = mb_substr($content, 0, $keep)
                    ."\n\n[…kontekst skraćen zbog timeout-a / veličine…]";
            }
        }

        return $messages;
    }
}
