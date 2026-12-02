<?php

namespace Tests\Unit;

use App\Support\OfferPriceSlots;
use PHPUnit\Framework\TestCase;

class OfferPriceSlotsTest extends TestCase
{
    public function test_toggle_adds_and_removes_same_role_bids(): void
    {
        $slots = OfferPriceSlots::toggle([], 'rad', 10);
        $this->assertSame([10], $slots['rad']);
        $this->assertSame([], $slots['puna']);

        $slots = OfferPriceSlots::toggle($slots, 'rad', 20);
        $this->assertSame([10, 20], $slots['rad']);

        $slots = OfferPriceSlots::toggle($slots, 'rad', 10);
        $this->assertSame([20], $slots['rad']);
    }

    public function test_puna_clears_rad_and_materijal(): void
    {
        $slots = [
            'puna' => [],
            'rad' => [1],
            'materijal' => [2],
        ];
        $next = OfferPriceSlots::toggle($slots, 'puna', 9);
        $this->assertSame([9], $next['puna']);
        $this->assertSame([], $next['rad']);
        $this->assertSame([], $next['materijal']);
    }

    public function test_rad_clears_puna_and_removes_same_bid_from_materijal(): void
    {
        $slots = [
            'puna' => [5],
            'rad' => [],
            'materijal' => [7],
        ];
        $next = OfferPriceSlots::toggle($slots, 'rad', 7);
        $this->assertSame([], $next['puna']);
        $this->assertSame([7], $next['rad']);
        $this->assertSame([], $next['materijal']);
    }

    public function test_all_or_null_clears_everything(): void
    {
        $slots = [
            'puna' => [1],
            'rad' => [2],
            'materijal' => [3],
        ];
        $this->assertSame(
            ['puna' => [], 'rad' => [], 'materijal' => []],
            OfferPriceSlots::toggle($slots, 'all', null)
        );
    }

    public function test_assign_keeps_bid_when_already_in_slot(): void
    {
        $slots = [
            'puna' => [],
            'rad' => [10, 20],
            'materijal' => [30],
        ];
        $next = OfferPriceSlots::assign($slots, 'rad', 10);
        $this->assertSame([10, 20], $next['rad']);
        $this->assertSame([30], $next['materijal']);
    }

    public function test_assign_moves_bid_between_roles(): void
    {
        $slots = [
            'puna' => [],
            'rad' => [10],
            'materijal' => [],
        ];
        $next = OfferPriceSlots::assign($slots, 'materijal', 10);
        $this->assertSame([], $next['rad']);
        $this->assertSame([10], $next['materijal']);
    }

    public function test_remove_deletes_only_the_matching_bid_from_its_slot(): void
    {
        $slots = [
            'puna' => [],
            'rad' => [10, 20],
            'materijal' => [30],
        ];

        $next = OfferPriceSlots::remove($slots, 'rad', 10);

        $this->assertSame([], $next['puna']);
        $this->assertSame([20], $next['rad']);
        $this->assertSame([30], $next['materijal']);
    }
}
