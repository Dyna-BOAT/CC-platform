<?php

namespace Tests\Unit;

use App\Services\Predmer\PredmerAiEnrichmentValidator;
use Tests\TestCase;

class PredmerAiEnrichmentValidatorTest extends TestCase
{
    public function test_builds_napomena_with_faza_before_comma(): void
    {
        $validator = new PredmerAiEnrichmentValidator;

        $result = $validator->validateRow([
            'tip_angazovanja' => 'rad',
            'faza_podugovaranja' => 'Faza 2',
            'napomena_dodatak' => 'podrum',
            'confidence' => 80,
        ], [
            'opis_aktivnosti' => 'Betoniranje ploče',
        ]);

        $this->assertSame('rad', $result['tip_angazovanja']);
        $this->assertSame('Faza 2, podrum', $result['napomene']);
        $this->assertSame('Faza 2', $result['faza_podugovaranja']);
        $this->assertSame(80, $result['ai_confidence']);
    }

    public function test_strips_comma_from_faza(): void
    {
        $validator = new PredmerAiEnrichmentValidator;

        $result = $validator->validateRow([
            'faza_podugovaranja' => 'Faza 1, pogrešno',
            'napomena_dodatak' => '',
        ], ['opis_aktivnosti' => 'Test']);

        $this->assertSame('Faza 1 pogrešno', $result['faza_podugovaranja']);
    }
}
