<?php

namespace Tests\Unit\Dinamika;

use App\Services\Dinamika\DinamikaDelayImpactService;
use PHPUnit\Framework\TestCase;

class DinamikaDelayImpactServiceTest extends TestCase
{
    public function test_no_impact_when_realization_is_not_late(): void
    {
        $result = DinamikaDelayImpactService::compute(
            $this->nodes(),
            $this->fsEdge(),
            1,
            '2026-05-01',
            '2026-05-07'
        );

        $this->assertFalse($result['delayed']);
        $this->assertSame([], $result['affected']);
    }

    public function test_fs_successor_is_delayed_when_predecessor_finish_is_late(): void
    {
        $result = DinamikaDelayImpactService::compute(
            $this->nodes(),
            $this->fsEdge(),
            1,
            '2026-05-06',
            '2026-05-17'
        );

        $this->assertTrue($result['delayed']);
        $this->assertSame(10, $result['end_delay_days']);
        $this->assertCount(1, $result['affected']);
        $this->assertSame(2, $result['affected'][0]['id']);
        $this->assertTrue($result['affected'][0]['direct']);
        $this->assertSame('10.05.2026', $result['affected'][0]['plan_start']);
        $this->assertSame('17.05.2026', $result['affected'][0]['estimated_start']);
        $this->assertSame(7, $result['affected'][0]['delay_days']);
        $this->assertSame('2026-05-20', $result['latest_end']);
    }

    public function test_ss_with_lag_and_transitive_successor(): void
    {
        $nodes = $this->nodes() + [
            3 => [
                'id' => 3,
                'msp_id' => 3,
                'sifra' => '1.1.2.',
                'opis' => 'Elaborat',
                'kategorija' => '',
                'pocetak_ir' => '2026-05-12',
                'kraj_ir' => '2026-05-16',
            ],
        ];
        $edges = [
            ['from' => 1, 'to' => 2, 'type' => 'SS', 'lag_days' => 10],
            ['from' => 2, 'to' => 3, 'type' => 'FS', 'lag_days' => 0],
        ];

        $result = DinamikaDelayImpactService::compute($nodes, $edges, 1, '2026-05-11', null);

        $this->assertTrue($result['delayed']);
        $this->assertSame(10, $result['start_delay_days']);
        $this->assertCount(2, $result['affected']);
        $this->assertTrue($result['affected'][0]['direct']);
        $this->assertSame(2, $result['affected'][0]['id']);
        $this->assertSame('21.05.2026', $result['affected'][0]['estimated_start']);
        $this->assertFalse($result['affected'][1]['direct']);
        $this->assertSame(3, $result['affected'][1]['id']);
    }

    public function test_successor_not_listed_when_lag_still_fits(): void
    {
        $result = DinamikaDelayImpactService::compute(
            $this->nodes(),
            [['from' => 1, 'to' => 2, 'type' => 'FS', 'lag_days' => 0]],
            1,
            null,
            '2026-05-08'
        );

        $this->assertTrue($result['delayed']);
        $this->assertSame(1, $result['end_delay_days']);
        $this->assertSame([], $result['affected']);
    }

    public function test_existing_real_dates_shift_by_delay_days(): void
    {
        $shifted = DinamikaDelayImpactService::shiftExistingRealDates(
            '2026-05-10',
            '2026-05-13',
            7
        );

        $this->assertSame('2026-05-17', $shifted['realni_pocetak']);
        $this->assertSame('2026-05-20', $shifted['realni_kraj']);
        $this->assertSame([], DinamikaDelayImpactService::shiftExistingRealDates(null, null, 7));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function nodes(): array
    {
        return [
            1 => [
                'id' => 1,
                'msp_id' => 1,
                'sifra' => '1.1.0.',
                'opis' => 'Geodetski',
                'kategorija' => '',
                'pocetak_ir' => '2026-05-01',
                'kraj_ir' => '2026-05-07',
            ],
            2 => [
                'id' => 2,
                'msp_id' => 2,
                'sifra' => '1.1.1.',
                'opis' => 'Ose',
                'kategorija' => '',
                'pocetak_ir' => '2026-05-10',
                'kraj_ir' => '2026-05-13',
            ],
        ];
    }

    /**
     * @return list<array{from: int, to: int, type: string, lag_days: int}>
     */
    private function fsEdge(): array
    {
        return [['from' => 1, 'to' => 2, 'type' => 'FS', 'lag_days' => 0]];
    }
}
