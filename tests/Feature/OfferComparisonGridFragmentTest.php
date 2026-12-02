<?php

namespace Tests\Feature;

use App\Models\OfferComparison;
use App\Models\OfferComparisonLine;
use App\Models\OfferComparisonSheetBlob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OfferComparisonGridFragmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_show_renders_grid_from_sheet_blob_without_comparison_lines(): void
    {
        $user = User::factory()->create();
        $file = 'predmer.xlsx';
        $sheet = 'Sheet1';
        $comparison = OfferComparison::query()->create([
            'user_id' => $user->id,
            'status' => 'ready',
            'meta' => ['sheet_blobs' => 1],
        ]);
        OfferComparisonSheetBlob::query()->create([
            'offer_comparison_id' => $comparison->id,
            'source_file' => $file,
            'source_sheet' => $sheet,
            'payload' => [
                'sheet_grid' => [
                    'cols' => [['letter' => 'A', 'w' => 120]],
                    'rows' => [[
                        'excel_row' => 1,
                        'cells' => [['i' => 0, 't' => 'BLOB ONLY GRID ROW']],
                    ]],
                ],
            ],
        ]);

        $response = $this->actingAs($user)->get(route('offer-comparison.show', [
            'comparison' => $comparison,
            'prikaz' => '1',
        ]));

        $response->assertOk()
            ->assertSee('data-sheet="Sheet1"', false)
            ->assertSee('BLOB ONLY GRID ROW');
    }

    public function test_initial_show_reads_double_encoded_blob_payload_for_column_settings(): void
    {
        $user = User::factory()->create();
        $file = 'predmer.xlsx';
        $sheet = 'BETONSKI';
        $comparison = OfferComparison::query()->create([
            'user_id' => $user->id,
            'status' => 'ready',
            'meta' => ['sheet_blobs' => 1],
        ]);
        $payload = [
            'excel_grid' => [
                'headers' => ['Oznaka', 'Opis', 'JM', 'Količina', 'Jedinična cena'],
            ],
            'sheet_grid' => [
                'cols' => [['letter' => 'A', 'w' => 120]],
                'rows' => [[
                    'excel_row' => 1,
                    'cells' => [['i' => 0, 't' => 'BLOB ONLY GRID ROW']],
                ]],
            ],
        ];
        DB::table('offer_comparison_sheet_blobs')->insert([
            'offer_comparison_id' => $comparison->id,
            'source_file' => $file,
            'source_sheet' => $sheet,
            'payload' => json_encode(json_encode($payload, JSON_UNESCAPED_UNICODE), JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('offer-comparison.show', [
            'comparison' => $comparison,
            'prikaz' => '1',
            'sheets' => [rawurlencode($file)."\t".rawurlencode($sheet)],
        ]));

        $response->assertOk()
            ->assertSee('js-oc-value-columns', false)
            ->assertSee('Kolone za sheet u obradi')
            ->assertSee('Jedinična cena');
    }

    public function test_initial_show_renders_selected_recap_from_its_sheet_blob(): void
    {
        $user = User::factory()->create();
        $file = 'predmer.xlsx';
        $sheet = 'REKAPITULACIJA';
        $comparison = OfferComparison::query()->create([
            'user_id' => $user->id,
            'status' => 'ready',
            'meta' => [
                'sheet_blobs' => 1,
                'sheet_roles' => [$file.'||'.$sheet => 'rekapitulacija'],
            ],
        ]);
        OfferComparisonSheetBlob::query()->create([
            'offer_comparison_id' => $comparison->id,
            'source_file' => $file,
            'source_sheet' => $sheet,
            'payload' => [
                'sheet_grid' => [
                    'cols' => [['letter' => 'A', 'w' => 120]],
                    'rows' => [[
                        'excel_row' => 1,
                        'cells' => [['i' => 0, 't' => 'ORIGINAL RECAP GRID ROW']],
                    ]],
                ],
            ],
        ]);

        $response = $this->actingAs($user)->get(route('offer-comparison.show', [
            'comparison' => $comparison,
            'prikaz' => '1',
            'sheets' => [rawurlencode($file)."\t".rawurlencode($sheet)],
            'include_recap' => '1',
        ]));

        $response->assertOk()
            ->assertSee('ORIGINAL RECAP GRID ROW')
            ->assertDontSee('Excel kopija nije sačuvana');
    }

    public function test_initial_show_keeps_comparison_rows_when_sheet_has_no_excel_grid_metadata(): void
    {
        $user = User::factory()->create();
        $file = 'predmer.xlsx';
        $sheet = 'Sheet1';
        $comparison = OfferComparison::query()->create([
            'user_id' => $user->id,
            'status' => 'ready',
            'meta' => ['sheet_blobs' => 1],
        ]);
        OfferComparisonSheetBlob::query()->create([
            'offer_comparison_id' => $comparison->id,
            'source_file' => $file,
            'source_sheet' => $sheet,
            'payload' => ['sheet_grid' => ['cols' => [], 'rows' => []]],
        ]);
        $line = OfferComparisonLine::query()->create([
            'offer_comparison_id' => $comparison->id,
            'match_key' => 'sheet-row-1',
            'source_file' => $file,
            'source_sheet' => $sheet,
            'opis' => 'LEGACY COMPARISON ROW',
            'in_predmer' => true,
        ]);

        $response = $this->actingAs($user)->get(route('offer-comparison.show', [
            'comparison' => $comparison,
            'prikaz' => '1',
        ]));

        $response->assertOk()
            ->assertSee('data-line-id="'.$line->id.'"', false)
            ->assertSee('LEGACY COMPARISON ROW');
    }

    public function test_recap_selection_hides_unassigned_legacy_comparison_rows(): void
    {
        $user = User::factory()->create();
        $file = 'predmer.xlsx';
        $sheet = 'REKAPITULACIJA';
        $comparison = OfferComparison::query()->create([
            'user_id' => $user->id,
            'status' => 'ready',
            'meta' => [
                'sheet_blobs' => 1,
                'sheet_roles' => [$file.'||'.$sheet => 'rekapitulacija'],
            ],
        ]);
        OfferComparisonLine::query()->create([
            'offer_comparison_id' => $comparison->id,
            'match_key' => 'legacy-row-1',
            'opis' => 'UNASSIGNED LEGACY ROW',
            'in_predmer' => true,
        ]);

        $response = $this->actingAs($user)->get(route('offer-comparison.show', [
            'comparison' => $comparison,
            'prikaz' => '1',
            'sheets' => [rawurlencode($file)."\t".rawurlencode($sheet)],
            'include_recap' => '1',
        ]));

        $response->assertOk()
            ->assertDontSee('data-oc-sheet-key="__legacy__"', false)
            ->assertDontSee('UNASSIGNED LEGACY ROW');
    }

    public function test_column_settings_use_visual_grid_columns_and_respect_recap_sheet_role(): void
    {
        $user = User::factory()->create();
        $file = 'predmer.xlsx';
        $sheet = 'LIMARSKI';
        $recapSheet = 'TROSKOVNIK';
        $comparison = OfferComparison::query()->create([
            'user_id' => $user->id,
            'status' => 'ready',
            'meta' => [
                'sheet_blobs' => 1,
                'sheet_roles' => [$file.'||'.$recapSheet => 'rekapitulacija'],
                'value_columns' => [
                    $file.'||'.$recapSheet => ['cena_indexes' => [1]],
                ],
            ],
        ]);
        foreach ([$sheet, $recapSheet] as $sourceSheet) {
            OfferComparisonSheetBlob::query()->create([
                'offer_comparison_id' => $comparison->id,
                'source_file' => $file,
                'source_sheet' => $sourceSheet,
                'payload' => [
                    'sheet_grid' => [
                        'cols' => [
                            ['letter' => $sourceSheet === $recapSheet ? 'C' : 'A', 'w' => 120],
                            ['letter' => $sourceSheet === $recapSheet ? 'D' : 'B', 'w' => 120],
                        ],
                        'rows' => $sourceSheet === $recapSheet
                            ? [[
                                'excel_row' => 1,
                                'h' => 20,
                                'cells' => [
                                    ['a' => 'C1', 'i' => 0, 't' => 'Original recap cell', 'formula' => '', 'style' => []],
                                    ['a' => 'D1', 'i' => 1, 't' => '=SUM(D2:D5)', 'formula' => '=SUM(D2:D5)', 'style' => []],
                                ],
                            ]]
                            : [],
                    ],
                ],
            ]);
            OfferComparisonLine::query()->create([
                'offer_comparison_id' => $comparison->id,
                'match_key' => 'sheet-'.$sourceSheet,
                'source_file' => $file,
                'source_sheet' => $sourceSheet,
                'opis' => $sourceSheet,
                'in_predmer' => true,
            ]);
        }

        $response = $this->actingAs($user)->get(route('offer-comparison.show', [
            'comparison' => $comparison,
            'prikaz' => '1',
            'sheets' => [rawurlencode($file)."\t".rawurlencode($sheet)],
            'include_recap' => '1',
        ]));

        $response->assertOk()
            ->assertSee('Kolone za sheet u obradi')
            ->assertSee('Kolona A')
            ->assertSee('Kolona C')
            ->assertSee('Sheetovi rekapitulacije')
            ->assertSee('name="recap[0][indexes][]" value="1" checked', false)
            ->assertSee('Original recap cell')
            ->assertDontSee('Postavke kolona trenutno nemaju zaglavlja sheeta.');
    }

    public function test_sheet_fragment_returns_only_grid_data_as_json(): void
    {
        $user = User::factory()->create();
        $file = 'predmer.xlsx';
        $sheet = 'Sheet1';
        $key = rawurlencode($file)."\t".rawurlencode($sheet);
        $comparison = OfferComparison::query()->create([
            'user_id' => $user->id,
            'status' => 'ready',
            'meta' => [
                'excel_grids' => [
                    $file.'||'.$sheet => [
                        'file' => $file,
                        'sheet' => $sheet,
                        'headers' => [],
                        'rows' => [],
                    ],
                ],
            ],
        ]);

        $response = $this->actingAs($user)->get(route('offer-comparison.show', [
            'comparison' => $comparison,
            'prikaz' => '1',
            'sheets' => [$key],
            'grid_fragment' => '1',
        ]));

        $response->assertOk()
            ->assertJsonStructure([
                'html',
                'sheet',
                'counts',
                'missing_materijal_count',
                'line_count',
                'selected_count',
                'total',
            ])
            ->assertJsonPath('sheet', $key)
            ->assertJsonPath('line_count', 0);

        $this->assertStringContainsString('oc-bid-diff-lines-fragment', $response->json('html'));
        $this->assertStringNotContainsString('<html', $response->json('html'));
    }
}
