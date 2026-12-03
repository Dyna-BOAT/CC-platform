<?php

namespace Tests\Unit;

use Tests\TestCase;

class OfferComparisonRecapTableTest extends TestCase
{
    public function test_excel_copy_keeps_original_cells_and_shows_nulta_fi_columns(): void
    {
        $html = view('offer-comparison.partials.recap-table', [
            'recapTable' => [
                'cols' => [
                    ['letter' => 'A', 'w' => 120],
                    ['letter' => 'B', 'w' => 80],
                ],
                'rows' => [[
                    'excel_row' => 12,
                    'cells' => [
                        ['i' => 0, 't' => 'Original BOQ header'],
                        ['i' => 1, 't' => '125,50'],
                    ],
                ]],
            ],
            'recapCalc' => [],
            'recapLines' => [12 => 54],
            'offerCols' => false,
            'offerByExcel' => [
                12 => [
                    'nulta' => [
                        'fi_percent' => 8,
                        'jm' => 'm2',
                        'kolicina' => 2,
                        'cena' => 125.5,
                        'ukupno' => 251,
                        'isporuka' => '—',
                    ],
                ],
            ],
            'nultaColumns' => [
                ['kind' => 'kolicina', 'label' => 'kol.'],
                ['kind' => 'cena', 'label' => 'jc'],
                ['kind' => 'ukupno', 'label' => 'uk.'],
                ['kind' => 'isporuka', 'label' => 'isporuka'],
            ],
            'showNulta' => true,
            'offerCenaIndex' => null,
            'offerUkupnoIndex' => null,
            'offerKolIndex' => null,
            'formulaCellsOnly' => false,
            'allowInsert' => false,
            'canWriteOffer' => false,
            'canAdjustSelectedFi' => false,
            'fmt' => fn ($value) => number_format((float) $value, 2, ',', '.'),
            'fmtPrice' => fn ($value) => number_format((float) $value, 2, ',', '.'),
        ])->render();

        $this->assertStringContainsString('Original BOQ header', $html);
        $this->assertStringContainsString('data-oc-nulta-col="fi"', $html);
        $this->assertStringContainsString('Nulta kalkulacija', $html);
        $this->assertStringContainsString('data-oc-nulta="cena"', $html);
        $this->assertStringContainsString('FI 8%', $html);
        $this->assertStringContainsString('125,50', $html);
    }
}
