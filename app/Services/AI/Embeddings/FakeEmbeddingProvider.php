<?php

namespace App\Services\AI\Embeddings;

/**
 * Deterministic fake embeddings for tests / offline use.
 */
class FakeEmbeddingProvider implements EmbeddingProviderInterface
{
    public function embed(string $text): array
    {
        return $this->vectorFromText($text);
    }

    public function embedBatch(array $texts): array
    {
        return array_map(fn ($t) => $this->vectorFromText((string) $t), array_values($texts));
    }

    /**
     * @return list<float>
     */
    private function vectorFromText(string $text): array
    {
        $dim = max(8, (int) config('ai.embedding.dimensions', 768));
        $hash = hash('sha256', $text, true);
        $vector = [];

        for ($i = 0; $i < $dim; $i++) {
            $byte = ord($hash[$i % strlen($hash)]);
            // Mix in position so near-identical texts differ slightly
            $vector[] = (($byte / 255.0) * 2 - 1) * (1 - ($i / $dim) * 0.01);
        }

        // L2 normalize
        $norm = sqrt(array_sum(array_map(fn ($v) => $v * $v, $vector))) ?: 1.0;

        return array_map(fn ($v) => $v / $norm, $vector);
    }
}
