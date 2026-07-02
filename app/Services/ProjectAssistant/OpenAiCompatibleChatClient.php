<?php

namespace App\Services\ProjectAssistant;

use App\Services\ProjectAssistant\Contracts\LlmChatClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiCompatibleChatClient implements LlmChatClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $model,
        private readonly int $timeout,
        private readonly ?string $apiKey = null,
    ) {}

    public function chat(array $messages): string
    {
        $request = Http::timeout($this->timeout)
            ->acceptJson()
            ->asJson();

        if ($this->apiKey) {
            $request = $request->withToken($this->apiKey);
        }

        $response = $request->connectTimeout(10)->post($this->baseUrl.'/chat/completions', [
            'model' => $this->model,
            'messages' => $messages,
            'temperature' => 0.2,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException(
                'LLM greška ('.$response->status().'): '.$response->body()
            );
        }

        $content = data_get($response->json(), 'choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            throw new RuntimeException('LLM nije vratio odgovor.');
        }

        return trim($content);
    }
}
