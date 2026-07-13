<?php

namespace App\Services\AI\Chat;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OllamaChatService
{
    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    public function chat(array $messages, ?string $model = null, ?int $timeout = null): string
    {
        $base = rtrim((string) config('ai.ollama.base_url'), '/');
        $model = $model
            ?: (string) config('ai.ollama.chat_model', env('OLLAMA_MODEL', 'llama3.1:8b'));
        $timeout = $timeout
            ?? (int) config('ai.ollama.chat_timeout', config('ai.ollama.timeout', 300));
        $connectTimeout = (int) config('ai.ollama.connect_timeout', 15);

        // Skrati ekstremno dugačke poruke (VPN + 8B model = spor odgovor)
        $messages = $this->truncateMessages($messages, (int) config('ai.ollama.max_context_chars', 12000));

        try {
            // Native /api/chat često bolje radi od /v1 preko Tailscale
            $response = Http::timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->acceptJson()
                ->asJson()
                ->post($base.'/api/chat', [
                    'model' => $model,
                    'messages' => $messages,
                    'stream' => false,
                    'options' => [
                        'temperature' => 0.2,
                        'num_predict' => (int) config('ai.ollama.num_predict', 1024),
                    ],
                ]);

            if (! $response->successful()) {
                $response = Http::timeout($timeout)
                    ->connectTimeout($connectTimeout)
                    ->acceptJson()
                    ->asJson()
                    ->post($base.'/v1/chat/completions', [
                        'model' => $model,
                        'messages' => $messages,
                        'temperature' => 0.2,
                        'max_tokens' => (int) config('ai.ollama.num_predict', 1024),
                    ]);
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
