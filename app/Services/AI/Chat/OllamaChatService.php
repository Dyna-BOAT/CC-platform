<?php

namespace App\Services\AI\Chat;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OllamaChatService
{
    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    public function chat(array $messages, ?string $model = null): string
    {
        $base = rtrim((string) config('ai.ollama.base_url'), '/');
        $model = $model
            ?: (string) config('ai.ollama.chat_model', env('OLLAMA_MODEL', 'llama3.1:8b'));
        $timeout = (int) config('ai.ollama.timeout', 120);

        // OpenAI-compatible
        $response = Http::timeout($timeout)
            ->acceptJson()
            ->asJson()
            ->post($base.'/v1/chat/completions', [
                'model' => $model,
                'messages' => $messages,
                'temperature' => 0.2,
            ]);

        if (! $response->successful()) {
            // Native Ollama chat
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->asJson()
                ->post($base.'/api/chat', [
                    'model' => $model,
                    'messages' => $messages,
                    'stream' => false,
                    'options' => ['temperature' => 0.2],
                ]);
        }

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Ollama chat failed [%d]: %s',
                $response->status(),
                $response->body()
            ));
        }

        $json = $response->json();
        $content = $json['choices'][0]['message']['content']
            ?? $json['message']['content']
            ?? null;

        if (! is_string($content) || trim($content) === '') {
            throw new RuntimeException('Ollama chat response empty.');
        }

        return trim($content);
    }
}
