<?php

namespace App\Services\ProjectAssistant;

use App\Services\ProjectAssistant\Contracts\LlmChatClient;
use Illuminate\Support\Facades\Http;

class LlmChatClientFactory
{
    public static function make(): LlmChatClient
    {
        $provider = (string) config('assistant.provider', 'ollama');

        if ($provider === 'openai') {
            return new class implements LlmChatClient {
                public function chat(array $messages): string
                {
                    $cfg = config('assistant.openai', []);
                    $url = rtrim((string) ($cfg['base_url'] ?? ''), '/').'/chat/completions';
                    $response = Http::timeout((int) ($cfg['timeout'] ?? 60))
                        ->withToken((string) ($cfg['api_key'] ?? ''))
                        ->post($url, [
                            'model' => (string) ($cfg['model'] ?? 'gpt-4o-mini'),
                            'messages' => $messages,
                        ]);
                    $response->throw();

                    return trim((string) $response->json('choices.0.message.content'));
                }
            };
        }

        return new OllamaChatClient;
    }
}
