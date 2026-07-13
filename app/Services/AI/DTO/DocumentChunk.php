<?php

namespace App\Services\AI\DTO;

final class DocumentChunk
{
    public function __construct(
        public readonly int $index,
        public readonly string $text,
        public readonly int $start,
        public readonly int $end,
    ) {}

    /**
     * @return array{index: int, text: string, start: int, end: int}
     */
    public function toArray(): array
    {
        return [
            'index' => $this->index,
            'text' => $this->text,
            'start' => $this->start,
            'end' => $this->end,
        ];
    }
}
