<?php

namespace Tests\Unit;

use App\Services\Finance\GkPredmerPozicijaProgress;
use PHPUnit\Framework\TestCase;

class GkPredmerPozicijaProgressTest extends TestCase
{
    public function test_label_is_closed_over_total_not_quantity_sum(): void
    {
        $out = GkPredmerPozicijaProgress::summarize([
            ['odobreno' => 10, 'realizovano' => 10, 'zatvorena' => true, 'sifra' => '1.1'],
            ['odobreno' => 5, 'realizovano' => 1, 'zatvorena' => false, 'sifra' => '1.2'],
            ['odobreno' => 8, 'realizovano' => 8, 'zatvorena' => true, 'sifra' => '1.3'],
        ]);

        $this->assertSame(3, $out['total']);
        $this->assertSame(2, $out['closed']);
        $this->assertSame('2 / 3', $out['label']);
        $this->assertSame(66.7, $out['pct']);
        $this->assertSame(0, $out['visak_count']);
    }

    public function test_surplus_marks_position_and_over_20_builds_note(): void
    {
        $flags = GkPredmerPozicijaProgress::surplusFlags(10, 11);
        $this->assertTrue($flags['visak']);
        $this->assertFalse($flags['over_20']);

        $over = GkPredmerPozicijaProgress::surplusFlags(10, 13);
        $this->assertTrue($over['visak']);
        $this->assertTrue($over['over_20']);
        $this->assertSame(30.0, $over['pct']);

        $out = GkPredmerPozicijaProgress::summarize([
            ['odobreno' => 10, 'realizovano' => 13, 'zatvorena' => false, 'sifra' => 'A.1', 'opis' => 'Beton'],
        ]);
        $this->assertSame(1, $out['visak_count']);
        $this->assertCount(1, $out['visak_over_20']);
        $this->assertStringContainsString('Višak količine 30.0%', $out['visak_over_20'][0]['napomena']);
        $this->assertStringContainsString('A.1', $out['visak_over_20'][0]['napomena']);
    }

    public function test_stamp_napomena_appends_once(): void
    {
        $first = GkPredmerPozicijaProgress::stampNapomenaIfOver20(null, 10, 13, 'A.1', 'Beton');
        $this->assertNotNull($first);
        $this->assertStringContainsString('Višak količine', $first);

        $again = GkPredmerPozicijaProgress::stampNapomenaIfOver20($first, 10, 14, 'A.1', 'Beton');
        $this->assertSame($first, $again);
    }
}
