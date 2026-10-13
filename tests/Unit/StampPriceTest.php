<?php

namespace Tests\Unit;

use App\Support\StampPrice;
use PHPUnit\Framework\TestCase;

class StampPriceTest extends TestCase
{
    public function test_margin_is_applied_to_the_unit_price(): void
    {
        $priced = StampPrice::apply(100, 10, 2.5, 'sr_2');

        $this->assertSame(110.0, $priced['cena']);
        $this->assertSame(275.0, $priced['ukupno']);
    }

    public function test_zero_margin_keeps_the_unit_price(): void
    {
        $priced = StampPrice::apply(150.5, 0, null, 'sr_2');

        $this->assertSame(150.5, $priced['cena']);
        $this->assertNull($priced['ukupno']);
    }
}
