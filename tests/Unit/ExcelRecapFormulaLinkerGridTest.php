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
