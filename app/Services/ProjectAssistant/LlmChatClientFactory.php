<?php

namespace App\Services\ProjectAssistant;

use App\Services\ProjectAssistant\Contracts\LlmChatClient;
use InvalidArgumentException;

class LlmChatClientFactory
{
    public static function make(): LlmChatClient
    {
        $provider = (string) config('assistant.provider', 'ollama');

        return match ($provider) {
            'ollama' => new OpenAiCompatibleChatClient(
                baseUrl: (string) config('assistant.ollama.base_url'),
                model: (string) config('assistant.ollama.model'),
                timeout: (int) config('assistant.ollama.timeout'),
            ),
            'openai' => new OpenAiCompatibleChatClient(
                baseUrl: (string) config('assistant.openai.base_url'),
                model: (string) config('assistant.openai.model'),
                timeout: (int) config('assistant.openai.timeout'),
                apiKey: (string) config('assistant.openai.api_key'),
            ),
            default => throw new InvalidArgumentException('Nepoznat ASSISTANT_PROVIDER: '.$provider),
        };
    }
}
