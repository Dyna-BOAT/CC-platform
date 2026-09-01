<?php

namespace Tests\Unit\Dinamika;

use App\Support\DinamikaRealizacijaSlip;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class DinamikaRealizacijaSlipTest extends TestCase
{
    public function test_no_slip_when_real_end_before_contract(): void
    {
        $slip = DinamikaRealizacijaSlip::evaluateContractEnd(
            '2026-06-01',
            '2026-05-20',
            null,
            Carbon::parse('2026-06-15')
        );
        $this->assertNull($slip);
    }

    public function test_no_slip_under_ten_days_after_contract(): void
    {
        $slip = DinamikaRealizacijaSlip::evaluateContractEnd(
            '2026-06-01',
            '2026-06-09',
            null,
            Carbon::parse('2026-07-01')
        );
        $this->assertNull($slip);
    }

    public function test_real_end_ten_days_after_contract(): void
    {
        $slip = DinamikaRealizacijaSlip::evaluateContractEnd(
            '2026-06-01',
            '2026-06-11',
            null,
            Carbon::parse('2026-07-01')
        );
        $this->assertNotNull($slip);
        $this->assertSame(10, $slip['days']);
        $this->assertSame('pomereno', $slip['kind']);
        $this->assertSame('kraj', $slip['field']);
    }

    public function test_planned_dinamika_end_past_contract(): void
    {
        $slip = DinamikaRealizacijaSlip::evaluateContractEnd(
            '2026-06-01',
            null,
            '2026-06-20',
            Carbon::parse('2026-06-05')
        );
        $this->assertNotNull($slip);
        $this->assertSame(19, $slip['days']);
        $this->assertSame('pomereno', $slip['kind']);
    }

    public function test_nije_zavrseno_from_tenth_day_after_contract(): void
    {
        $this->assertNull(DinamikaRealizacijaSlip::evaluateContractEnd(
            '2026-06-01',
            null,
            '2026-05-20',
            Carbon::parse('2026-06-10')
        ));

        $onTenth = DinamikaRealizacijaSlip::evaluateContractEnd(
            '2026-06-01',
            null,
            null,
            Carbon::parse('2026-06-11')
        );
        $this->assertNotNull($onTenth);
        $this->assertSame('nije_uneto', $onTenth['kind']);
        $this->assertSame(10, $onTenth['days']);
    }

    public function test_start_dates_are_ignored(): void
    {
        $slip = DinamikaRealizacijaSlip::evaluateContractEnd(
            '2026-06-01',
            '2026-06-01',
            '2026-06-01',
            Carbon::parse('2026-12-01')
        );
        $this->assertNull($slip);
    }

    public function test_planned_end_after_cascade_notifies_even_if_some_real_end_exists(): void
    {
        $slip = DinamikaRealizacijaSlip::evaluateContractEnd(
            '2026-06-01',
            '2026-05-20',
            '2026-06-20',
            Carbon::parse('2026-06-05')
        );
        $this->assertNotNull($slip);
        $this->assertSame('pomereno', $slip['kind']);
        $this->assertSame(19, $slip['days']);
        $this->assertSame('2026-06-20', $slip['real']);
    }
}
