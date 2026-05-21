<?php

namespace App\Services\Predmer\Contracts;

interface PredmerAiEnrichmentAgent
{
    /** @param array<string, mixed> $payload */
    public function enrich(array $payload): array;
}
