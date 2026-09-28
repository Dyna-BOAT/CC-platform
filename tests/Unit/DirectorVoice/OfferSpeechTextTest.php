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
        $this->assertStringContainsString('evra', $spoken);
        $this->assertStringNotContainsString('#', $spoken);
        $this->assertStringNotContainsString('| ---', $spoken);
    }

    public function test_keeps_short_english_company_name(): void
    {
        $speech = new OfferSpeechText();
        $spoken = $speech->forSpeech('Ponuda Siemens AG. Please find attached this quotation and terms.');

        $this->assertStringContainsString('Siemens', $spoken);
        $this->assertStringNotContainsString('Please find attached', $spoken);
    }

    public function test_skips_english_only_sentences_for_speech(): void
    {
        $speech = new OfferSpeechText();
        $spoken = $speech->forSpeech(
            "Ponuda za cement, 12.000 evra.\nPlease find attached this quotation and the payment terms for your company.\nRok isporuke 14 dana."
        );

        $this->assertStringContainsString('Ponuda za cement', $spoken);
        $this->assertStringContainsString('Rok isporuke', $spoken);
        $this->assertStringNotContainsString('Please find attached', $spoken);
    }
}
