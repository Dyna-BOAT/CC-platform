<?php

namespace Tests\Feature;

use App\Models\OfferComparison;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfferComparisonGridFragmentTest extends TestCase
{
    use RefreshDatabase;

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
