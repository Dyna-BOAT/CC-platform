<?php

namespace Tests\Unit;

use App\Services\Predmer\PredmerAiPromptLoader;
use Tests\TestCase;

class PredmerAiPromptLoaderTest extends TestCase
{
    public function test_loads_enrichment_prompt_from_resources(): void
    {
        $loader = new PredmerAiPromptLoader;
        $prompt = $loader->enrichmentSystemPrompt();

        $this->assertStringContainsString('tip_angazovanja', $prompt);
        $this->assertStringContainsString('faza_podugovaranja', $prompt);
        $this->assertStringContainsString('"results"', $prompt);
    }
}
