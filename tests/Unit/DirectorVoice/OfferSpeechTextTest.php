<?php

namespace Tests\Unit\DirectorVoice;

use App\Services\DirectorVoice\OfferSpeechText;
use PHPUnit\Framework\TestCase;

class OfferSpeechTextTest extends TestCase
{
    public function test_flattens_markdown_table_for_voice(): void
    {
        $speech = new OfferSpeechText();
        $spoken = $speech->forSpeech(
            "# Ponuda\n\n| Stavka | Cena |\n| --- | --- |\n| Cement | 12000 EUR |\n"
        );

        $this->assertStringContainsString('Stavka: Cement', $spoken);
        $this->assertStringContainsString('Cena: 12000 evra', $spoken);
        $this->assertStringNotContainsString('#', $spoken);
        $this->assertStringNotContainsString('| ---', $spoken);
    }
}
