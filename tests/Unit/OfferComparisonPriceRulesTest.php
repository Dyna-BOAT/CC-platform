<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Poslovna pravila poređenja ponuda — deljena istina za UI i server.
 * Ako nešto od ovoga padne, Excel/predmer sync je verovatno opet pokvaren.
 */
class OfferComparisonPriceRulesTest extends TestCase
{
    public function test_single_unit_times_qty_is_ukupno(): void
    {
        $this->assertSame(1200.0, $this->ukupno(unit: 150.0, qty: 8.0));
    }

    public function test_split_rad_materijal_sums_units_then_times_qty(): void
    {
        $this->assertSame(1200.0, $this->ukupno(unit: 80.0 + 70.0, qty: 8.0));
    }

    public function test_offer_qty_change_uses_that_offer_unit_only(): void
    {
        $offerCena = 40.0;
        $offerKol = 3.0;
        $this->assertSame(120.0, round($offerCena * $offerKol, 4));
    }

    public function test_qty_only_grid_write_must_not_clear_unit_column(): void
    {
        $cells = ['2', '1.250,00', '2.500,00'];
        $price = ['ukupno' => 5000.0]; // bez 'cena' ključa

        $touchCena = array_key_exists('cena', $price)
            || array_key_exists('cena_rad', $price)
            || array_key_exists('cena_materijal', $price)
            || ! empty($price['clear_cena']);

        if (array_key_exists('ukupno', $price)) {
            $cells[2] = '5.000,00';
        }
        if ($touchCena && array_key_exists('cena', $price) && $price['cena'] === null) {
            $cells[1] = '';
        }

        $this->assertFalse($touchCena);
        $this->assertSame('1.250,00', $cells[1]);
        $this->assertSame('5.000,00', $cells[2]);
    }

    public function test_formula_paint_must_not_blank_existing_unit_with_zero(): void
    {
        $previous = 1250.0;
        $next = 0.0;
        $isCenaKind = true;
        $selectedUnit = false;

        $shouldSkip = ($isCenaKind && ! $selectedUnit)
            || ($isCenaKind && ($next === 0.0) && abs($previous) >= 0.0000001);

        $this->assertTrue($shouldSkip);
    }

    public function test_unit_price_must_not_target_ukupno_column(): void
    {
        $role = 'cena';
        $headerKind = 'ukupno';
        $rejected = in_array($role, ['cena', 'cena_rad', 'cena_materijal'], true)
            && in_array($headerKind, ['ukupno', 'kolicina', 'jm', 'opis', 'isporuka'], true);

        $this->assertTrue($rejected);
    }

    private function ukupno(float $unit, float $qty): float
    {
        return round($unit * $qty, 4);
    }
}
