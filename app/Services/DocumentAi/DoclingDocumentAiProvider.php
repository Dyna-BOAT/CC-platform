<?php

namespace App\Services\DocumentAi;

use App\Services\AI\Docling\DoclingClient;
use App\Services\AI\Docling\DoclingException;

class DoclingDocumentAiProvider implements DocumentAiProvider
{
    public function __construct(
        private readonly DoclingClient $docling,
    ) {}

    public function name(): string
    {
        return 'docling';
    }

    public function enabled(): bool
    {
        return $this->docling->enabled();
    }

    public function analyze(string $absolutePath, ?string $filename = null): NormalizedDocument
    {
        if (! $this->enabled()) {
            throw DocumentAiException::disabled($this->name());
        }

        try {
            $result = $this->docling->convertFile($absolutePath, $filename);
        } catch (DoclingException $e) {
            throw new DocumentAiException('Docling: '.$e->getMessage(), $e->reason, $e);
        }

        $markdown = trim((string) ($result['markdown'] ?? ''));
        $text = trim((string) ($result['text'] ?? ''));
        $tables = MarkdownTableParser::parse($markdown);

        if ($markdown === '' && $text === '' && $tables === []) {
            throw DocumentAiException::emptyResult($this->name());
        }

        return new NormalizedDocument(
            source: $this->name(),
            markdown: $markdown,
            text: $text,
            tables: $tables,
            pages: isset($result['pages']) && is_numeric($result['pages'])
                ? [['page' => (int) $result['pages']]]
                : [],
            raw: $result,
        );
    }
}
