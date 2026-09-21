<?php

namespace Tests\Unit\Dinamika;

use App\Support\DinamikaCascadeShiftNotice;
use PHPUnit\Framework\TestCase;

class DinamikaCascadeShiftNoticeTest extends TestCase
{
    public function test_should_notify_when_source_is_late(): void
    {
        $this->assertTrue(DinamikaCascadeShiftNotice::shouldNotify([
            'start_delay_days' => 3,
            'end_delay_days' => 0,
            'affected' => [],
        ]));
        $this->assertFalse(DinamikaCascadeShiftNotice::shouldNotify([
            'start_delay_days' => 0,
            'end_delay_days' => 0,
            'affected' => [],
        ]));
    }

    public function test_izmene_include_source_and_successors(): void
    {
        $rows = DinamikaCascadeShiftNotice::izmene(
            [
                'id' => 1,
                'sifra' => '1.1.0.',
                'opis' => 'Geodetski',
                'realni_pocetak' => '2026-05-10',
                'realni_kraj' => '2026-05-16',
            ],
            [
                'source_label' => '1.1.0. Geodetski',
                'start_delay_days' => 9,
                'end_delay_days' => 9,
                'affected' => [[
                    'id' => 2,
                    'sifra' => '1.1.1.',
                    'label' => '1.1.1. Ose',
                    'direct' => true,
                    'plan_start' => '10.05.2026',
                    'plan_end' => '13.05.2026',
                    'estimated_start' => '19.05.2026',
                    'estimated_end' => '22.05.2026',
                    'delay_days' => 9,
                ]],
            ]
        );

        $this->assertCount(2, $rows);
        $this->assertSame('1.1.0. Geodetski', $rows[0]['opis']);
        $this->assertStringContainsString('početak +9d', $rows[0]['izmena']);
        $this->assertStringContainsString('realni početak 10.05.2026', $rows[0]['izmena']);
        $this->assertSame('1.1.1. Ose', $rows[1]['opis']);
        $this->assertStringContainsString('10.05.2026–13.05.2026 → 19.05.2026–22.05.2026', $rows[1]['izmena']);
        $this->assertStringContainsString('direktna zavisnost', $rows[1]['izmena']);
        $this->assertStringContainsString('Planirani i realni datumi', $rows[1]['izmena']);
    }
}
