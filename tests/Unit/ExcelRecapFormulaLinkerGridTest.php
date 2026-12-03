<?php

namespace Tests\Unit;

use App\Models\OfferComparison;
use App\Models\OfferComparisonLine;
use App\Support\ExcelRecapFormulaLinker;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Grid + izmene + rekapitulacija bez baze.
 * Stari Excel keš (količina 2, ukupno 200) mora da ustupi mesto novoj izmeni,
 * a rekap SUM mora da vidi novo ukupno. Jedinična ostaje ulaz, ne praznina.
 */
class ExcelRecapFormulaLinkerGridTest extends TestCase
{
    public function test_quantity_note_beats_stored_line_quantity(): void
    {
        $linker = new ExcelRecapFormulaLinker;
        $line = new OfferComparisonLine(['predmer_kolicina' => 2]);

        $qty = $this->call($linker, 'quantityOverlay', [
            $line,
            ['g:0' => ['text' => '7,5']],
            0,
        ]);

        $this->assertSame(7.5, $qty);
    }

    public function test_ukupno_note_is_read_for_formula_overlay(): void
    {
        $linker = new ExcelRecapFormulaLinker;
        $amount = $this->call($linker, 'amountFromNotes', [
            ['g:2' => ['text' => '1.234,50']],
            2,
            ['p:ukupno'],
        ]);

        $this->assertSame(1234.5, $amount);
    }

    public function test_edited_qty_and_unit_replace_stale_ukupno_and_feed_recap(): void
    {
        $linker = new ExcelRecapFormulaLinker;
        $comparison = $this->comparisonWithStaleGrid();

        // Izmena: kol 5 (bilo 2), JC ostaje 100 → ukupno 500, ne starih 200.
        $rows = [[
            'match_key' => 'pos-1',
            'sheet' => 'Pozicije',
            'excel_row' => 2,
            'cells' => ['5', '100', '500'],
            'raw' => [5, 100, 500],
            'column_roles' => [],
            'formulas' => ['', '', '=A2*B2'],
            'cena_index' => 1,
            'kolicina_index' => 0,
            'ukupno_index' => 2,
            'cena' => 100.0,
            'kolicina' => 5.0,
            'ukupno' => 500.0,
        ]];

        $calculated = $this->call($linker, 'calculateFromGrids', [$comparison, $rows]);

        $this->assertArrayHasKey('pos-1', $calculated);
        $this->assertEqualsWithDelta(500.0, (float) $calculated['pos-1'][2], 0.001);

        $sheets = $linker->sheetFormulaValues();
        $this->assertArrayHasKey('Rekapitulacija', $sheets);
        $recap = (float) ($sheets['Rekapitulacija'][5][0] ?? 0);
        $this->assertEqualsWithDelta(500.0, $recap, 0.001, 'Rekap mora da vidi novo ukupno, ne keš 200');
        $this->assertNotEqualsWithDelta(200.0, $recap, 0.001);
        $this->assertSame([], $linker->errors());
    }

    public function test_two_edited_rows_sum_on_recap(): void
    {
        $linker = new ExcelRecapFormulaLinker;
        $comparison = $this->comparisonWithStaleGrid(twoRows: true);

        $rows = [
            $this->positionRow('pos-1', 2, 4, 50, 200),
            $this->positionRow('pos-2', 3, 3, 100, 300),
        ];

        $this->call($linker, 'calculateFromGrids', [$comparison, $rows]);

        $sheets = $linker->sheetFormulaValues();
        $recap = (float) ($sheets['Rekapitulacija'][5][0] ?? 0);
        $this->assertEqualsWithDelta(500.0, $recap, 0.001);
    }

    public function test_split_rad_and_materijal_unit_times_qty_is_ukupno(): void
    {
        $rad = 80.0;
        $mat = 45.5;
        $qty = 4.0;
        $combined = $rad + $mat;

        $linker = new ExcelRecapFormulaLinker;
        $comparison = $this->comparisonWithStaleGrid();
        $rows = [
            $this->positionRow('pos-1', 2, $qty, $combined, round($combined * $qty, 4)),
        ];

        $calculated = $this->call($linker, 'calculateFromGrids', [$comparison, $rows]);

        $this->assertEqualsWithDelta(502.0, (float) $calculated['pos-1'][2], 0.001);
        $recap = (float) ($linker->sheetFormulaValues()['Rekapitulacija'][5][0] ?? 0);
        $this->assertEqualsWithDelta(502.0, $recap, 0.001);
    }

    public function test_same_sheet_sum_uses_entered_unit_instead_of_stale_total(): void
    {
        $linker = new ExcelRecapFormulaLinker;
        $comparison = new OfferComparison;
        $comparison->meta = [
            'excel_formula_grids' => [
                'f||Arh' => [
                    'sheet' => 'Arh',
                    'cells' => [
                        'E109' => ['i' => 4, 'r' => 109, 'ty' => 'n', 'v' => 7.16, 't' => '7.16'],
                        'G109' => ['i' => 6, 'r' => 109, 'f' => '=F109*E109', 't' => '0,00', 'v' => 0],
                        'G110' => ['i' => 6, 'r' => 110, 'f' => '=SUM(G106:G109)', 't' => '200,00', 'v' => 200],
                    ],
                ],
            ],
            'excel_defined_names' => [],
        ];
        $rows = [[
            'match_key' => 'pos',
            'sheet' => 'Arh',
            'excel_row' => 109,
            'cells' => ['', '', '', 'm2', '7.16', '', '0'],
            'raw' => [],
            'column_roles' => [],
            'formulas' => ['', '', '', '', '', '', '=F109*E109'],
            'cena_index' => 5,
            'kolicina_index' => 4,
            'ukupno_index' => 6,
            'cena' => 10.0,
            'kolicina' => 7.16,
            'ukupno' => 71.6,
        ]];

        $this->call($linker, 'calculateFromGrids', [$comparison, $rows]);

        $sum = (float) ($linker->sheetFormulaValues()['Arh'][110][6] ?? 0);
        $this->assertEqualsWithDelta(71.6, $sum, 0.01);
        $this->assertNotEqualsWithDelta(200.0, $sum, 0.01);
    }

    public function test_selected_offer_note_is_the_unit_that_enters_the_formula(): void
    {
        $linker = new ExcelRecapFormulaLinker;
        $line = new OfferComparisonLine;
        $line->selected_bid_id = 2;
        $comparison = new OfferComparison;
        $comparison->meta = [];

        $unit = $this->call($linker, 'selectedOfferUnit', [
            $comparison,
            $line,
            ['b:2:jc' => ['text' => '10']],
        ]);

        $this->assertSame(10.0, $unit);
    }

    public function test_direct_predmer_unit_edit_enters_formula_without_selected_offer(): void
    {
        $linker = new ExcelRecapFormulaLinker;
        $overlay = $this->call($linker, 'priceOverlay', [
            null,
            null,
            ['cena' => 250.0, 'ukupno' => 500.0],
            null,
        ]);
        $this->assertSame(['cena' => 250.0, 'ukupno' => 500.0], $overlay);
        $chosenOverlay = $this->call($linker, 'priceOverlay', [
            null,
            null,
            ['cena' => 250.0, 'ukupno' => 500.0],
            ['cena' => 300.0, 'ukupno' => 600.0],
        ]);
        $this->assertSame(['cena' => 300.0, 'ukupno' => 600.0], $chosenOverlay);

        $calculated = $this->call($linker, 'calculateFromGrids', [
            $this->comparisonWithStaleGrid(),
            [$this->positionRow('pos-1', 2, 2.0, $overlay['cena'], 500.0)],
        ]);

        $this->assertEqualsWithDelta(500.0, (float) $calculated['pos-1'][2], 0.001);
    }

    public function test_selected_offer_is_kept_when_composer_omits_source_bid_id(): void
    {
        $linker = new ExcelRecapFormulaLinker;
        $comparison = new OfferComparison;
        $comparison->meta = [];
        $line = new OfferComparisonLine([
            'selected_bid_id' => 17,
        ]);
        $line->id = 4;

        $bidId = $this->call($linker, 'selectedBidIdForComposedLine', [
            ['source_bid_id' => null],
            $line,
            $comparison,
        ]);

        $this->assertSame(17, $bidId);
    }

    public function test_unit_price_column_is_not_the_total_column(): void
    {
        $linker = new ExcelRecapFormulaLinker;
        $comparison = new OfferComparison;
        $comparison->meta = [
            'excel_grids' => [
                'f||Arh' => [
                    'file' => 'f',
                    'sheet' => 'Arh',
                    'headers' => ['Kolona 1', 'Pozicija', 'OPIS', 'jed. mer.', 'količina', 'jed. Cena', 'ukupna cena'],
                    'cena_index' => 6,
                    'ukupno_index' => 6,
                ],
            ],
            'value_columns' => [],
        ];

        $columns = $this->call($linker, 'priceColumns', [$comparison, 'f', 'Arh']);

        $this->assertSame(5, $columns['cena']);
        $this->assertSame(6, $columns['ukupno']);
        $this->assertSame(4, $columns['kolicina']);
    }

    public function test_formula_button_sheet_skips_other_sheets(): void
    {
        $linker = new ExcelRecapFormulaLinker;
        $linker->setFormulaSheet('Pozicije');
        $comparison = $this->comparisonWithStaleGrid();
        $meta = $comparison->meta;
        $meta['excel_formula_grids']['predmer.xlsx||Rekapitulacija']['cells']['A6'] = [
            'i' => 0, 'r' => 6, 'f' => '=SUM(A5:A5)', 't' => '200',
        ];
        $meta['excel_formula_grids']['predmer.xlsx||Ostalo'] = [
            'sheet' => 'Ostalo',
            'cells' => [
                'A1' => ['i' => 0, 'r' => 1, 'f' => '=1+1', 't' => '0'],
            ],
        ];
        $comparison->meta = $meta;
        $rows = [[
            'match_key' => 'pos-1',
            'sheet' => 'Pozicije',
            'excel_row' => 2,
            'cells' => ['5', '100', '500'],
            'raw' => [5, 100, 500],
            'column_roles' => [],
            'formulas' => ['', '', '=A2*B2'],
            'cena_index' => 1,
            'kolicina_index' => 0,
            'ukupno_index' => 2,
            'cena' => 100.0,
            'kolicina' => 5.0,
            'ukupno' => 500.0,
        ]];

        $calculated = $this->call($linker, 'calculateFromGrids', [$comparison, $rows]);

        $this->assertEqualsWithDelta(500.0, (float) $calculated['pos-1'][2], 0.001);
        $sheets = $linker->sheetFormulaValues();
        $this->assertEqualsWithDelta(500.0, (float) ($sheets['Rekapitulacija'][5][0] ?? 0), 0.001);
        $this->assertEqualsWithDelta(500.0, (float) ($sheets['Rekapitulacija'][6][0] ?? 0), 0.001);
        $this->assertArrayNotHasKey('Ostalo', $sheets);
    }

    public function test_sum_formula_on_ukupno_is_not_treated_as_plain_product(): void
    {
        $linker = new ExcelRecapFormulaLinker;

        $this->assertTrue($this->call($linker, 'formulaOwnsTotal', ['=SUM(C2:C10)']));
        $this->assertTrue($this->call($linker, 'formulaOwnsTotal', ['=Pozicije!C2']));
        $this->assertTrue($this->call($linker, 'formulaOwnsTotal', ['=A2*B2']));
        $this->assertFalse($this->call($linker, 'formulaOwnsTotal', ['']));
    }

    /**
     * @return array<string, mixed>
     */
    private function positionRow(string $matchKey, int $excelRow, float $qty, float $unit, float $ukupno): array
    {
        $qtyCol = Coordinate::stringFromColumnIndex(1).$excelRow;
        $unitCol = Coordinate::stringFromColumnIndex(2).$excelRow;

        return [
            'match_key' => $matchKey,
            'sheet' => 'Pozicije',
            'excel_row' => $excelRow,
            'cells' => [(string) $qty, (string) $unit, (string) $ukupno],
            'raw' => [$qty, $unit, $ukupno],
            'column_roles' => [],
            'formulas' => ['', '', '='.$qtyCol.'*'.$unitCol],
            'cena_index' => 1,
            'kolicina_index' => 0,
            'ukupno_index' => 2,
            'cena' => $unit,
            'kolicina' => $qty,
            'ukupno' => $ukupno,
        ];
    }

    private function comparisonWithStaleGrid(bool $twoRows = false): OfferComparison
    {
        $pozicije = [
            'sheet' => 'Pozicije',
            'cells' => [
                'A2' => ['i' => 0, 'r' => 2, 'ty' => 'n', 'v' => 2, 't' => '2'],
                'B2' => ['i' => 1, 'r' => 2, 'ty' => 'n', 'v' => 100, 't' => '100'],
                'C2' => ['i' => 2, 'r' => 2, 'f' => '=A2*B2', 't' => '200'],
            ],
        ];
        if ($twoRows) {
            $pozicije['cells']['A3'] = ['i' => 0, 'r' => 3, 'ty' => 'n', 'v' => 1, 't' => '1'];
            $pozicije['cells']['B3'] = ['i' => 1, 'r' => 3, 'ty' => 'n', 'v' => 10, 't' => '10'];
            $pozicije['cells']['C3'] = ['i' => 2, 'r' => 3, 'f' => '=A3*B3', 't' => '10'];
        }

        $recapFormula = $twoRows ? '=SUM(Pozicije!C2:C3)' : '=Pozicije!C2';

        $comparison = new OfferComparison;
        $comparison->meta = [
            'excel_formula_grids' => [
                'predmer.xlsx||Pozicije' => $pozicije,
                'predmer.xlsx||Rekapitulacija' => [
                    'sheet' => 'Rekapitulacija',
                    'cells' => [
                        'A5' => ['i' => 0, 'r' => 5, 'f' => $recapFormula, 't' => '200'],
                    ],
                ],
            ],
            'excel_defined_names' => [],
        ];

        return $comparison;
    }

    private function call(object $target, string $method, array $args): mixed
    {
        $ref = new ReflectionMethod($target, $method);
        $ref->setAccessible(true);

        return $ref->invokeArgs($target, $args);
    }
}
