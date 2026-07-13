<?php

namespace App\Services\AI\DTO;

final class SearchHit
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public readonly string $text,
        public readonly float $score,
        public readonly array $metadata,
        public readonly int|string|null $id = null,
    ) {}

    /**
     * @return array{id: int|string|null, text: string, score: float, metadata: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'text' => $this->text,
            'score' => $this->score,
            'metadata' => $this->metadata,
        ];
    }
}
