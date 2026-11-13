<?php

namespace Tests\Unit;

use App\Support\ManualCalcPrice;
use PHPUnit\Framework\TestCase;

class ManualCalcPriceTest extends TestCase
{
    public function test_amount_after_last_equals_is_the_unit_price(): void
    {
        $this->assertSame(150.0, ManualCalcPrice::fromText('120+30=150'));
        $this->assertSame(20.0, ManualCalcPrice::fromText('a=10=20'));
        $this->assertSame(1500.0, ManualCalcPrice::fromText('120 + 30 = 1.500,00'));
    }

    public function test_plain_number_is_the_unit_price(): void
    {
        $this->assertSame(150.0, ManualCalcPrice::fromText('150'));
        $this->assertSame(150.5, ManualCalcPrice::fromText('150,5'));
    }

    public function test_stamp_sentence_is_not_an_amount(): void
    {
        $this->assertNull(ManualCalcPrice::fromText('Pečat 10%: 660,00'));
        $this->assertNull(ManualCalcPrice::fromText('Pečat 10%: izlazno ukupno 2.035,00'));
        $this->assertNull(ManualCalcPrice::fromText('Pečat 10%: izlazno ukupno 152,25 (prethodno 145,00)'));
        $this->assertSame(2035.0, ManualCalcPrice::fromText('2.035,00'));
    }

    public function test_expression_without_equals_does_not_become_a_price(): void
    {
        $this->assertNull(ManualCalcPrice::fromText('120+30'));
        $this->assertNull(ManualCalcPrice::fromText('beleška'));
        $this->assertNull(ManualCalcPrice::fromText('150 RSD'));
        $this->assertNull(ManualCalcPrice::fromText(''));
        $this->assertNull(ManualCalcPrice::fromText('120+30='));
    }
}
