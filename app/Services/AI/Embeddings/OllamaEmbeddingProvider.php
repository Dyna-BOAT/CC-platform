<?php

namespace App\Services\AI\Embeddings;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OllamaEmbeddingProvider implements EmbeddingProviderInterface
{
    public function embed(string $text): array
    {
        $vectors = $this->embedBatch([$text]);

        return $vectors[0] ?? [];
    }

    public function embedBatch(array $texts): array
    {
        $texts = array_values(array_map('strval', $texts));
        if ($texts === []) {
            return [];
        }

        $base = rtrim((string) config('ai.ollama.base_url'), '/');
        $model = (string) config('ai.ollama.embedding_model', 'nomic-embed-text');
        $timeout = (int) config('ai.ollama.timeout', 120);

        // Novi Ollama /api/embed podržava više tekstova u jednom zahtevu.
        $response = Http::timeout($timeout)
            ->acceptJson()
            ->asJson()
            ->post($base.'/api/embed', [
                'model' => $model,
                'input' => $texts,
            ]);

        $embeddings = $response->successful() ? $response->json('embeddings') : null;
        if (
            is_array($embeddings)
            && count($embeddings) === count($texts)
            && count(array_filter($embeddings, fn ($vector) => is_array($vector) && $vector !== [])) === count($texts)
        ) {
            return array_map(
                fn ($vector) => array_map('floatval', array_values(is_array($vector) ? $vector : [])),
                array_values($embeddings)
            );
        }

        // Kompatibilnost sa starijim Ollama verzijama.
        return array_map(fn (string $text) => $this->requestEmbedding($text), $texts);
    }

    /**
     * @return list<float>
     */
    private function requestEmbedding(string $text): array
    {
        $base = rtrim((string) config('ai.ollama.base_url'), '/');
        $model = (string) config('ai.ollama.embedding_model', 'nomic-embed-text');
        $timeout = (int) config('ai.ollama.timeout', 120);

        // Native Ollama API
        $response = Http::timeout($timeout)
            ->acceptJson()
            ->asJson()
            ->post($base.'/api/embeddings', [
                'model' => $model,
                'prompt' => $text,
            ]);

        if (! $response->successful()) {
            // Fallback: OpenAI-compatible /v1/embeddings
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->asJson()
                ->post($base.'/v1/embeddings', [
                    'model' => $model,
                    'input' => $text,
                ]);
        }

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Ollama embedding failed [%d]: %s',
                $response->status(),
                $response->body()
            ));
        }

        $json = $response->json();
        $vector = $json['embedding'] ?? $json['data'][0]['embedding'] ?? null;

        if (! is_array($vector) || $vector === []) {
            throw new RuntimeException('Ollama embedding response missing vector.');
        }

        return array_map('floatval', array_values($vector));
    }
}
