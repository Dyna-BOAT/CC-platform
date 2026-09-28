<?php

namespace App\Services\DocumentAi;

interface DocumentAiProvider
{
    public function name(): string;

    public function enabled(): bool;

    /**
     * @throws DocumentAiException
     */
    public function analyze(string $absolutePath, ?string $filename = null): NormalizedDocument;
}
