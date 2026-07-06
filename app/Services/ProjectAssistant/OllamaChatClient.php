<?php

namespace App\Services\ProjectAssistant;

use App\Services\ProjectAssistant\Contracts\LlmChatClient;
use Illuminate\Support\Facades\Http;

class OllamaChatClient implements LlmChatClient
{
    public function chat(array $messages): string
    {
        $cfg = config('assistant.ollama', []);
        $url = rtrim((string) ($cfg['base_url'] ?? ''), '/').'/chat/completions';
        $timeout = (int) ($cfg['timeout'] ?? 120);

        try {
            $response = Http::timeout($timeout)
                ->post($url, [
                    'model' => (string) ($cfg['model'] ?? 'llama3.1:8b'),
                    'messages' => $messages,
                    'stream' => false,
                ]);
            $response->throw();
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new \RuntimeException(
                'Nema konekcije ka Ollama serveru ('.$url.'). '
                .'Proverite da li je pokrenut `ollama serve` i da OLLAMA_BASE_URL iz Docker-a vidi host (npr. host.docker.internal:11434).'
            );
        } catch (\Illuminate\Http\Client\RequestException $e) {
            $body = $e->response?->body();
            throw new \RuntimeException(
                'Ollama je vratio grešku: '.($body ? mb_substr($body, 0, 300) : $e->getMessage())
            );
        }

        $content = $response->json('choices.0.message.content');

        return is_string($content) ? trim($content) : '';
    }
}
