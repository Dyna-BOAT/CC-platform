<?php

namespace Tests\Unit;

use App\Services\Predmer\PredmerAiEnrichmentSupport;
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
            'source_sheet' => 'PROIZVODNI DEO',
        ]);

        $this->assertSame('rad', $result['tip_angazovanja']);
        $this->assertSame('PROIZVODNI DEO, podrum', $result['napomene']);
        $this->assertSame('PROIZVODNI DEO', $result['faza_podugovaranja']);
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

    public function test_empty_napomena_becomes_sheet_name(): void
    {
        $row = [
            'source_sheet' => 'POMOĆNE PROSTORIJE PROIZVODNJE',
            'napomene' => 'Predmer draft #13',
        ];
        PredmerAiEnrichmentSupport::ensureSheetNapomena($row);

        $this->assertSame('POMOĆNE PROSTORIJE PROIZVODNJE', $row['napomene']);
        $this->assertSame('POMOĆNE PROSTORIJE PROIZVODNJE', $row['faza_podugovaranja']);
    }

    public function test_opis_nabavka_i_ugradnja_je_rad_i_materijal(): void
    {
        $this->assertSame('radimaterijal', PredmerAiEnrichmentSupport::inferTipAngazovanja([
            'opis_aktivnosti' => 'Nabavka i ugradnja PVC cevi DN110',
        ]));
        $this->assertSame('radimaterijal', PredmerAiEnrichmentSupport::inferTipAngazovanja([
            'opis_aktivnosti' => 'Nabavka, transport i ugradnja šljunka',
        ]));
        $this->assertSame('radimaterijal', PredmerAiEnrichmentSupport::inferTipAngazovanja([
            'opis_aktivnosti' => 'Isporuka i montaža krovne konstrukcije',
        ]));
        $this->assertSame('radimaterijal', PredmerAiEnrichmentSupport::inferTipAngazovanja([
            'opis_aktivnosti' => 'Postavljanje granitne keramike 60x60',
        ]));
        $this->assertSame('radimaterijal', PredmerAiEnrichmentSupport::inferTipAngazovanja([
            'opis_aktivnosti' => 'Polaganje keramičkih pločica',
        ]));
        $this->assertSame('radimaterijal', PredmerAiEnrichmentSupport::inferTipAngazovanja([
            'opis_aktivnosti' => 'Rad i materijal, malterisanje zidova',
        ]));
    }

    public function test_opis_samo_materijal_i_samo_rad(): void
    {
        $this->assertSame('materijal', PredmerAiEnrichmentSupport::inferTipAngazovanja([
            'opis_aktivnosti' => 'Nabavka cementa',
        ]));
        $this->assertSame('materijal', PredmerAiEnrichmentSupport::inferTipAngazovanja([
            'opis_aktivnosti' => 'Samo materijal — crep',
        ]));
        $this->assertSame('materijal', PredmerAiEnrichmentSupport::inferTipAngazovanja([
            'opis_aktivnosti' => 'Materijal za ugradnju',
        ]));
        $this->assertSame('rad', PredmerAiEnrichmentSupport::inferTipAngazovanja([
            'opis_aktivnosti' => 'Samo rad, ugradnja cevi',
        ]));
        $this->assertSame('rad', PredmerAiEnrichmentSupport::inferTipAngazovanja([
            'opis_aktivnosti' => 'Ugradnja bez materijala',
        ]));
        $this->assertSame('radimaterijal', PredmerAiEnrichmentSupport::inferTipAngazovanja([
            'opis_aktivnosti' => 'Iskop zemlje u širokom otkopu',
        ]));
    }
}
