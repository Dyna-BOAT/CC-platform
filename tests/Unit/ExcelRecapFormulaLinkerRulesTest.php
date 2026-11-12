<?php

namespace Tests\Unit;

use App\Support\ExcelRecapFormulaLinker;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Brzi unit testovi bez baze — pravila koja su ranije pucala u UI.
 */
class ExcelRecapFormulaLinkerRulesTest extends TestCase
{
    public function test_quantity_overlay_prefers_cell_note_over_line_qty(): void
    {
        $linker = new ExcelRecapFormulaLinker;
        $line = new \App\Models\OfferComparisonLine([
            'predmer_kolicina' => 2,
        ]);

        $fromNote = $this->invoke($linker, 'quantityOverlay', [
            $line,
            ['g:0' => ['text' => '7,5'], 'p:kol' => ['text' => '']],
            0,
        ]);

        $this->assertSame(7.5, $fromNote);
    }

    public function test_amount_from_notes_reads_ukupno_keys(): void
    {
        $linker = new ExcelRecapFormulaLinker;
        $amount = $this->invoke($linker, 'amountFromNotes', [
            [
                'g:2' => ['text' => '1.234,50'],
                'p:ukupno' => ['text' => ''],
            ],
            2,
            ['p:ukupno'],
        ]);

        $this->assertSame(1234.5, $amount);
    }

    public function test_formula_owns_total_for_product_and_sum(): void
    {
        $linker = new ExcelRecapFormulaLinker;

        $this->assertTrue($this->invoke($linker, 'formulaOwnsTotal', ['=A2*B2']));
        $this->assertTrue($this->invoke($linker, 'formulaOwnsTotal', ['=SUM(C2:C10)']));
        $this->assertTrue($this->invoke($linker, 'formulaOwnsTotal', ["='Drugi'!C2"]));
        $this->assertFalse($this->invoke($linker, 'formulaOwnsTotal', ['']));
        $this->assertFalse($this->invoke($linker, 'formulaOwnsTotal', ['123']));
    }

    public function test_jc_times_qty_is_the_ukupno_rule(): void
    {
        // Dokumentuje poslovno pravilo koje UI/server moraju deliti.
        $unit = 125.5;
        $qty = 4.0;
        $this->assertSame(502.0, round($unit * $qty, 4));

        $rad = 80.0;
        $mat = 45.5;
        $this->assertSame(502.0, round(($rad + $mat) * $qty, 4));
    }

    private function invoke(object $target, string $method, array $args): mixed
    {
        $ref = new ReflectionMethod($target, $method);
        $ref->setAccessible(true);

        return $ref->invokeArgs($target, $args);
    }
}
