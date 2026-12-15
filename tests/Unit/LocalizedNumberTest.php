<?php

namespace Tests\Unit;

use App\Support\LocalizedNumber;
use PHPUnit\Framework\TestCase;

class LocalizedNumberTest extends TestCase
{
    public function test_european_and_plain_amounts_become_fixed_point(): void
    {
        $this->assertSame('8680.5000', LocalizedNumber::toDecimal('8.680,50'));
        $this->assertSame('150.5000', LocalizedNumber::toDecimal('150,5'));
        $this->assertSame('1000.0000', LocalizedNumber::toDecimal(1000));
        $this->assertSame('-12.5000', LocalizedNumber::toDecimal(-12.5));
        $this->assertSame('0.0000', LocalizedNumber::toDecimal(0));
    }

    public function test_empty_and_non_numeric_are_null(): void
    {
        $this->assertNull(LocalizedNumber::toDecimal(null));
        $this->assertNull(LocalizedNumber::toDecimal(''));
        $this->assertNull(LocalizedNumber::toDecimal('kom.'));
        $this->assertNull(LocalizedNumber::toDecimal(INF));
        $this->assertNull(LocalizedNumber::toDecimal(NAN));
    }

    public function test_values_outside_decimal_18_4_are_dropped(): void
    {
        $this->assertNull(LocalizedNumber::toDecimal(1.23e20));
        $this->assertNull(LocalizedNumber::toDecimal(1e14));
        $this->assertNull(LocalizedNumber::toDecimal(1e7 * 1e7));
    }

    public function test_float_near_the_limit_is_not_sent_as_scientific_notation(): void
    {
        // (string) of this float is "1.0E+14", which MySQL DECIMAL(18,4) rejects.
        $previous = ini_set('precision', '14');
        $nearLimit = 99999999999999.9;
        $this->assertSame('1.0E+14', (string) $nearLimit);

        $stored = LocalizedNumber::toDecimal($nearLimit);
        if ($previous !== false) {
            ini_set('precision', $previous);
        }

        $this->assertNotNull($stored);
        $this->assertMatchesRegularExpression('/^-?\d{1,14}\.\d{4}$/', (string) $stored);
        $this->assertStringNotContainsString('E', (string) $stored);
    }
}
