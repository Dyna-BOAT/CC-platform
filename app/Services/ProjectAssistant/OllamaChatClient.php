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

        $response = Http::timeout($timeout)
            ->post($url, [
                'model' => (string) ($cfg['model'] ?? 'llama3.1:8b'),
                'messages' => $messages,
                'stream' => false,
            ]);

        $response->throw();

        $content = $response->json('choices.0.message.content');

        return is_string($content) ? trim($content) : '';
    }
}
