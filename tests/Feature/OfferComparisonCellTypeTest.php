<?php

namespace Tests\Feature;

use App\Models\OfferComparison;
use App\Models\OfferComparisonBid;
use App\Models\OfferComparisonLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfferComparisonCellTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_cell_type_override_is_saved_and_default_removes_override(): void
    {
        $user = User::factory()->create();
        $comparison = OfferComparison::query()->create([
            'user_id' => $user->id,
            'status' => 'ready',
        ]);
        $line = OfferComparisonLine::query()->create([
            'offer_comparison_id' => $comparison->id,
            'match_key' => 'position-1',
            'in_predmer' => true,
        ]);
        $bid = OfferComparisonBid::query()->create([
            'offer_comparison_id' => $comparison->id,
            'label' => 'Ponuda',
            'tip_angazovanja' => 'materijal',
        ]);

        $this->actingAs($user)
            ->postJson(route('offer-comparison.cell-type', $comparison), [
                'match_key' => $line->match_key,
                'bid_id' => $bid->id,
                'type' => 'rad',
            ])
            ->assertOk()
            ->assertJson([
                'type' => 'rad',
                'default_type' => 'materijal',
            ]);

        $this->assertSame(
            'rad',
            $comparison->fresh()->meta['bid_cell_types'][$line->match_key][(string) $bid->id]
        );

        $this->actingAs($user)
            ->postJson(route('offer-comparison.cell-type', $comparison), [
                'match_key' => $line->match_key,
                'bid_id' => $bid->id,
                'type' => 'materijal',
            ])
            ->assertOk();

        $this->assertArrayNotHasKey('bid_cell_types', $comparison->fresh()->meta);
    }
}
