<?php

namespace Tests\Feature;

use App\Http\Controllers\OfferComparisonController;
use App\Models\OfferComparison;
use App\Models\OfferComparisonBid;
use App\Models\OfferComparisonLine;
use App\Models\OfferComparisonLineValue;
use App\Models\User;
use App\Services\OfferComparison\OfferComparisonSheetBlobStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Izmena količine: ukupno = JC × kol; JC u gridu se ne briše; formule se traže asinhrono.
 */
class OfferComparisonCellNoteQtyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('pdo_sqlite nije dostupan (instaliraj php-sqlite3).');
        }
        parent::setUp();
    }

    public function test_predmer_qty_note_updates_ukupno_and_sets_formula_pending(): void
    {
        $user = User::factory()->create();
        $file = 'predmer.xlsx';
        $sheet = 'Sheet1';
        $key = $file.'||'.$sheet;
        $matchKey = 'pos-qty';

        $comparison = OfferComparison::query()->create([
            'user_id' => $user->id,
            'status' => 'ready',
            'meta' => [
                'price_format' => 'sr_2',
                'sheet_blobs' => 0,
                'excel_formula_grids' => [
                    $key => [
                        'sheet' => $sheet,
                        'cells' => [
                            'A2' => ['i' => 0, 'r' => 2, 'ty' => 'n', 'v' => 2, 't' => '2'],
                            'B2' => ['i' => 1, 'r' => 2, 'ty' => 'n', 'v' => 50, 't' => '50'],
                            'C2' => ['i' => 2, 'r' => 2, 'f' => '=A2*B2', 't' => '100'],
                        ],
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
                        'cells' => ['2', '50', '100'],
                        'raw' => [2, 50, 100],
                        'formulas' => ['', '', '=A2*B2'],
                    ],
                ],
                'value_columns' => [
                    $key => ['kolicina' => 0, 'cena' => 1, 'ukupno' => 2],
                ],
            ],
        ]);

        $line = OfferComparisonLine::query()->create([
            'offer_comparison_id' => $comparison->id,
            'match_key' => $matchKey,
            'source_file' => $file,
            'source_sheet' => $sheet,
            'in_predmer' => true,
            'predmer_kolicina' => 2,
            'predmer_cena' => 50,
            'predmer_ukupno' => 100,
        ]);

        $response = $this->actingAs($user)->postJson(route('offer-comparison.cell-note', $comparison), [
            'match_key' => $matchKey,
            'cell_key' => 'g:0',
            'text' => '4',
        ]);

        $response->assertOk()
            ->assertJsonPath('predmer_qty_updated', true)
            ->assertJsonPath('predmer_kolicina', 4)
            ->assertJsonPath('composed.ukupno', 200)
            ->assertJsonPath('formula_pending', true);

        $line->refresh();
        $this->assertSame(4.0, (float) $line->predmer_kolicina);
        $this->assertSame(200.0, (float) $line->predmer_ukupno);
        $this->assertSame(50.0, (float) $line->predmer_cena);
    }

    public function test_offer_qty_note_updates_only_that_bid_ukupno(): void
    {
        $user = User::factory()->create();
        $comparison = OfferComparison::query()->create([
            'user_id' => $user->id,
            'status' => 'ready',
            'meta' => [],
        ]);
        $line = OfferComparisonLine::query()->create([
            'offer_comparison_id' => $comparison->id,
            'match_key' => 'pos-offer',
            'in_predmer' => true,
            'predmer_kolicina' => 10,
            'predmer_cena' => 5,
        ]);
        $bid = OfferComparisonBid::query()->create([
            'offer_comparison_id' => $comparison->id,
            'label' => 'Ponuda A',
            'sort_order' => 1,
        ]);
        OfferComparisonLineValue::query()->create([
            'offer_comparison_line_id' => $line->id,
            'offer_comparison_bid_id' => $bid->id,
            'kolicina' => 10,
            'cena' => 8,
            'ukupno' => 80,
            'status' => OfferComparisonLineValue::STATUS_OK,
        ]);

        $response = $this->actingAs($user)->postJson(route('offer-comparison.cell-note', $comparison), [
            'match_key' => $line->match_key,
            'cell_key' => 'b:'.$bid->id.':kol',
            'text' => '3',
        ]);

        $response->assertOk()
            ->assertJsonPath('offer_recalc', true)
            ->assertJsonPath('offer_bid_id', $bid->id)
            ->assertJsonPath('offer_ukupno', 24);

        $val = OfferComparisonLineValue::query()
            ->where('offer_comparison_line_id', $line->id)
            ->where('offer_comparison_bid_id', $bid->id)
            ->first();
        $this->assertNotNull($val);
        $this->assertSame(3.0, (float) $val->kolicina);
        $this->assertSame(8.0, (float) $val->cena);
        $this->assertSame(24.0, (float) $val->ukupno);
    }

    public function test_write_predmer_grid_prices_qty_only_does_not_clear_unit_price(): void
    {
        $this->mock(OfferComparisonSheetBlobStore::class, function ($mock) {
            $mock->shouldReceive('hydrateAll')->andReturnNull();
            $mock->shouldReceive('tableReady')->andReturn(false);
            $mock->shouldReceive('writeMeta')->andReturnUsing(function (OfferComparison $comparison, array $meta) {
                $comparison->meta = $meta;
                $comparison->syncOriginalAttribute('meta');
            });
        });

        $file = 'predmer.xlsx';
        $sheet = 'Sheet1';
        $key = $file.'||'.$sheet;
        $matchKey = 'pos-grid';
        $jcText = '1.250,00';

        $comparison = OfferComparison::query()->create([
            'user_id' => null,
            'status' => 'ready',
            'meta' => [
                'price_format' => 'sr_2',
                'sheet_blobs' => 0,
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
                        'cells' => ['2', $jcText, '2.500,00'],
                        'raw' => [2, 1250, 2500],
                        'formulas' => ['', '', ''],
                    ],
                ],
                'value_columns' => [
                    $key => ['kolicina' => 0, 'cena' => 1, 'ukupno' => 2],
                ],
            ],
        ]);

        $line = OfferComparisonLine::query()->create([
            'offer_comparison_id' => $comparison->id,
            'match_key' => $matchKey,
            'source_file' => $file,
            'source_sheet' => $sheet,
            'in_predmer' => true,
            'predmer_kolicina' => 2,
            'predmer_cena' => 1250,
            'predmer_ukupno' => 2500,
        ]);

        $controller = app(OfferComparisonController::class);
        $method = new ReflectionMethod(OfferComparisonController::class, 'writePredmerGridPrices');
        $method->setAccessible(true);
        $method->invoke($controller, $comparison->fresh(), [[
            'line' => $line->fresh(),
            'ukupno' => 5000.0,
        ]]);

        $cells = $comparison->fresh()->meta['excel_grid_rows'][$matchKey]['cells'] ?? [];
        $this->assertSame($jcText, $cells[1] ?? null, 'JC kolona ne sme nestati kad se piše samo ukupno');
        $this->assertNotSame('', $cells[1] ?? '');
        $this->assertNotSame('—', $cells[1] ?? '');
    }
}
