<?php

namespace Tests\Unit;

use App\Models\OfferComparison;
use App\Models\OfferComparisonLine;
use App\Services\OfferComparison\OfferComparisonSheetBlobStore;
use App\Support\ExcelRecapFormulaLinker;
use App\Support\OfferPriceFormat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PDO;
use Tests\TestCase;

/**
 * Regresije za Excel overlay: količina → ukupno, jedinična ostaje u paint-u.
 * Zahteva pdo_sqlite (phpunit.xml) ili pokreni u CI.
 */
class ExcelRecapFormulaLinkerOverlayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('pdo_sqlite nije dostupan (instaliraj php-sqlite3).');
        }

        parent::setUp();

        $this->mock(OfferComparisonSheetBlobStore::class, function ($mock) {
            $mock->shouldReceive('hydrateAll')->andReturnNull();
            $mock->shouldReceive('tableReady')->andReturn(false);
            $mock->shouldReceive('writeMeta')->andReturnUsing(function (OfferComparison $comparison, array $meta) {
                $comparison->meta = $meta;
                $comparison->syncOriginalAttribute('meta');
            });
        });
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_qty_note_recalculates_ukupno_in_formula_cells(): void
    {
        [$comparison, $line] = $this->comparisonWithProductFormula(
            qty: 2.0,
            unit: 100.0,
            qtyNote: '5'
        );

        $cells = app(ExcelRecapFormulaLinker::class)->responseCells($comparison->fresh(['lines']));
        $format = OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
        $expectedUkupno = OfferPriceFormat::format(500.0, $format);

        $ukupnoPaint = collect($cells)->first(
            fn (array $cell) => (int) ($cell['line_id'] ?? 0) === (int) $line->id
                && (int) ($cell['index'] ?? -1) === 2
        );

        $this->assertNotNull($ukupnoPaint, 'Ukupno mora biti u formula_cells posle izmene količine');
        $this->assertSame($expectedUkupno, $ukupnoPaint['formatted']);
    }

    public function test_selected_unit_price_is_included_as_selected_unit(): void
    {
        [$comparison, $line] = $this->comparisonWithProductFormula(
            qty: 2.0,
            unit: 100.0,
            qtyNote: null
        );

        $cells = app(ExcelRecapFormulaLinker::class)->responseCells($comparison->fresh(['lines']));
        $format = OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
        $expectedCena = OfferPriceFormat::format(100.0, $format);

        $cenaPaint = collect($cells)->first(
            fn (array $cell) => (int) ($cell['line_id'] ?? 0) === (int) $line->id
                && (int) ($cell['index'] ?? -1) === 1
                && ! empty($cell['selected_unit'])
        );

        $this->assertNotNull($cenaPaint, 'Jedinična mora biti u formula_cells kao selected_unit');
        $this->assertSame($expectedCena, $cenaPaint['formatted']);
    }

    public function test_ukupno_overlay_survives_product_formula_cell(): void
    {
        [$comparison, $line] = $this->comparisonWithProductFormula(
            qty: 3.0,
            unit: 20.0,
            qtyNote: '4'
        );

        $linker = app(ExcelRecapFormulaLinker::class);
        $cells = $linker->responseCells($comparison->fresh(['lines']));
        $format = OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);

        $ukupnoPaint = collect($cells)->first(
            fn (array $cell) => (int) ($cell['line_id'] ?? 0) === (int) $line->id
                && (int) ($cell['index'] ?? -1) === 2
        );

        $this->assertNotNull($ukupnoPaint);
        $this->assertSame(OfferPriceFormat::format(80.0, $format), $ukupnoPaint['formatted']);
        $this->assertSame([], $linker->errors());
    }

    /**
     * @return array{0: OfferComparison, 1: OfferComparisonLine}
     */
    private function comparisonWithProductFormula(float $qty, float $unit, ?string $qtyNote): array
    {
        $file = 'predmer.xlsx';
        $sheet = 'Sheet1';
        $key = $file.'||'.$sheet;
        $matchKey = 'pos-1';
        $ukupno = round($qty * $unit, 4);

        $notes = [];
        if ($qtyNote !== null && $qtyNote !== '') {
            $notes[$matchKey]['g:0'] = ['text' => $qtyNote];
            $qty = (float) str_replace(',', '.', $qtyNote);
            $ukupno = round($qty * $unit, 4);
        }

        $comparison = OfferComparison::query()->create([
            'user_id' => null,
            'status' => 'ready',
            'meta' => [
                'price_format' => 'sr_2',
                'sheet_blobs' => 0,
                'value_columns' => [
                    $key => [
                        'kolicina' => 0,
                        'cena' => 1,
                        'ukupno' => 2,
                    ],
                ],
                'excel_grids' => [
                    $key => [
                        'file' => $file,
                        'sheet' => $sheet,
                        'headers' => ['Količina', 'Jedinična cena', 'Ukupno'],
                        'cena_index' => 1,
                        'ukupno_index' => 2,
                    ],
                ],
                'excel_grid_rows' => [
                    $matchKey => [
                        'row' => 2,
                        'cells' => [(string) $qty, (string) $unit, (string) $ukupno],
                        'raw' => [$qty, $unit, $ukupno],
                        'formulas' => ['', '', '=A2*B2'],
                    ],
                ],
                'excel_formula_grids' => [
                    $key => [
                        'sheet' => $sheet,
                        'cells' => [
                            'A2' => ['i' => 0, 'r' => 2, 'ty' => 'n', 'v' => $qty, 't' => (string) $qty],
                            'B2' => ['i' => 1, 'r' => 2, 'ty' => 'n', 'v' => $unit, 't' => (string) $unit],
                            'C2' => ['i' => 2, 'r' => 2, 'f' => '=A2*B2', 't' => (string) $ukupno],
                        ],
                    ],
                ],
                'cell_notes' => $notes,
                'predmer_jc_izmena' => [],
            ],
        ]);

        $line = OfferComparisonLine::query()->create([
            'offer_comparison_id' => $comparison->id,
            'match_key' => $matchKey,
            'source_file' => $file,
            'source_sheet' => $sheet,
            'in_predmer' => true,
            'predmer_kolicina' => $qty,
            'predmer_cena' => $unit,
            'predmer_ukupno' => $ukupno,
            'sort_order' => 1,
        ]);

        $meta = $comparison->meta;
        $meta['predmer_jc_izmena'][(string) $line->id] = [
            'cena' => $unit,
            'ukupno' => $ukupno,
        ];
        $comparison->update(['meta' => $meta]);

        return [$comparison->fresh(), $line->fresh()];
    }
}
