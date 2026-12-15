<?php

namespace Tests\Unit;

use App\Models\OfferComparison;
use Tests\TestCase;

class OfferComparisonSheetRoleTest extends TestCase
{
    public function test_opis_leaves_the_grid_and_recap_stays_in_it(): void
    {
        $comparison = new OfferComparison;
        $comparison->meta = [
            'sheet_roles' => [
                'predmer.xlsx||Tekst' => 'opis',
                'predmer.xlsx||Legenda' => 'legenda',
                'predmer.xlsx||Prilog 1' => 'prilog',
                'predmer.xlsx||REKAPITULACIJA' => 'rekapitulacija',
                'predmer.xlsx||Radovi' => 'materijal',
            ],
        ];

        $this->assertSame('opis', $comparison->sheetRole('predmer.xlsx', 'F2: Tekst'));
        $this->assertTrue($comparison->sheetExcludedFromObradaGrid('predmer.xlsx', 'F2: Tekst'));
        $this->assertTrue($comparison->sheetExcludedFromObradaGrid('predmer.xlsx', 'Legenda'));
        $this->assertTrue($comparison->sheetExcludedFromObradaGrid('predmer.xlsx', 'Prilog 1'));
        $this->assertFalse($comparison->sheetExcludedFromObradaGrid('predmer.xlsx', 'REKAPITULACIJA'));
        $this->assertFalse($comparison->sheetExcludedFromObradaGrid('predmer.xlsx', 'Radovi'));
        $this->assertTrue($comparison->sheetExcludedFromObrada('predmer.xlsx', 'REKAPITULACIJA'));
    }

    public function test_opis_and_prilog_documents_stay_out_of_predmer_and_predracun_grid(): void
    {
        $comparison = new OfferComparison;
        $comparison->meta = [
            'predmer_file_roles' => [
                'by_name' => [
                    'opis-radova.xlsx' => 'opis',
                    'prilog-1.pdf' => 'prilog',
                    'troskovnik.xlsx' => 'predmer',
                ],
            ],
            'sheet_roles' => [
                'troskovnik.xlsx||Tekst' => 'opis',
            ],
        ];

        $this->assertSame('opis', $comparison->fileGridRole('opis-radova.xlsx'));
        $this->assertSame('prilog', $comparison->fileGridRole('prilog-1.pdf'));
        $this->assertNull($comparison->fileGridRole('troskovnik.xlsx'));
        $this->assertTrue($comparison->excludedFromPredmerGrid('opis-radova.xlsx', 'Bilo koji'));
        $this->assertTrue($comparison->sheetExcludedFromObrada('opis-radova.xlsx', 'Bilo koji'));
        $this->assertTrue($comparison->excludedFromPredmerGrid('prilog-1.pdf', 'Prilog'));
        $this->assertTrue($comparison->excludedFromPredmerGrid('troskovnik.xlsx', 'Tekst'));
        $this->assertFalse($comparison->excludedFromPredmerGrid('troskovnik.xlsx', 'Troškovnik'));
        $this->assertFalse($comparison->sheetExcludedFromObrada('troskovnik.xlsx', 'Troškovnik'));
    }
}
