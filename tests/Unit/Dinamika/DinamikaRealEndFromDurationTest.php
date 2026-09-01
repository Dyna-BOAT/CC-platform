<?php

namespace Tests\Unit\Dinamika;

use App\Services\Dinamika\DinamikaStavkaChangeLogger;
use PHPUnit\Framework\TestCase;

class DinamikaRealEndFromDurationTest extends TestCase
{
    public function test_infers_real_end_from_plan_span(): void
    {
        $logger = new DinamikaStavkaChangeLogger;
        $end = $logger->inferRealEndFromDuration(
            '2026-05-10',
            null,
            [
                'pocetak_ir' => '2026-05-01',
                'kraj_ir' => '2026-05-07',
                'trajanje' => '7 days',
            ]
        );

        $this->assertSame('2026-05-16', $end);
    }

    public function test_infers_real_end_from_trajanje_when_plan_dates_missing(): void
    {
        $logger = new DinamikaStavkaChangeLogger;
        $end = $logger->inferRealEndFromDuration(
            '2026-05-10',
            '',
            ['trajanje' => '7 days']
        );

        $this->assertSame('2026-05-17', $end);
    }

    public function test_keeps_entered_real_end(): void
    {
        $logger = new DinamikaStavkaChangeLogger;
        $end = $logger->inferRealEndFromDuration(
            '2026-05-10',
            '2026-05-12',
            [
                'pocetak_ir' => '2026-05-01',
                'kraj_ir' => '2026-05-07',
            ]
        );

        $this->assertSame('2026-05-12', $end);
    }

    public function test_parse_trajanje_days(): void
    {
        $this->assertSame(7, DinamikaStavkaChangeLogger::parseTrajanjeDays('7 days'));
        $this->assertSame(10, DinamikaStavkaChangeLogger::parseTrajanjeDays('10 dana'));
        $this->assertNull(DinamikaStavkaChangeLogger::parseTrajanjeDays(''));
    }
}
