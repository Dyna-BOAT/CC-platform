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
}
