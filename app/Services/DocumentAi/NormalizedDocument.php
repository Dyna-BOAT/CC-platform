<?php

namespace App\Services\DocumentAi;

/**
 * Zajednički međurezultat Document AI (još nije BOQ).
 */
final class NormalizedDocument
{
    /**
     * @param  list<array{cells: list<list<string>>, page?: int|null}>  $tables
     * @param  list<array{page?: int|null, text?: string}>  $pages
     */
    public function __construct(
        public readonly string $source,
        public readonly string $markdown = '',
        public readonly string $text = '',
        public readonly array $tables = [],
        public readonly array $pages = [],
        public readonly mixed $raw = null,
    ) {}

    public function hasContent(): bool
    {
        return $this->markdown !== ''
            || $this->text !== ''
            || $this->tables !== [];
    }
}
