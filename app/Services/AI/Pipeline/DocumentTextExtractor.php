<?php

namespace App\Services\AI\Pipeline;

use App\Models\AiDocument;

/**
 * Sprint 1: text already lives on ai_documents.content (no PDF/OCR yet).
 */
class DocumentTextExtractor
{
    public function extract(AiDocument $document): string
    {
        return trim((string) ($document->content ?? ''));
    }
}
