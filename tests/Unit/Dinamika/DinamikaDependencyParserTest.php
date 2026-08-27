<?php

namespace Tests\Unit\Dinamika;

use App\Services\Dinamika\DinamikaDependencyParser;
use PHPUnit\Framework\TestCase;

class DinamikaDependencyParserTest extends TestCase
{
    public function test_parses_plain_id_as_finish_to_start(): void
    {
        $this->assertSame(
            [['msp_id' => 2, 'type' => 'FS', 'lag_days' => 0]],
            DinamikaDependencyParser::parse('2')
        );
    }

    public function test_parses_type_and_positive_lag(): void
    {
        $this->assertSame(
            [['msp_id' => 2, 'type' => 'SS', 'lag_days' => 10]],
            DinamikaDependencyParser::parse('2SS+10 days')
        );
    }

    public function test_parses_mixed_list_with_implied_fs(): void
    {
        $this->assertSame([
            ['msp_id' => 24, 'type' => 'FS', 'lag_days' => 0],
            ['msp_id' => 30, 'type' => 'SS', 'lag_days' => 10],
        ], DinamikaDependencyParser::parse('24,30SS+10 days'));
    }

    public function test_parses_multiple_typed_tokens(): void
    {
        $this->assertSame([
            ['msp_id' => 6, 'type' => 'SS', 'lag_days' => 72],
            ['msp_id' => 5, 'type' => 'SS', 'lag_days' => 10],
            ['msp_id' => 8, 'type' => 'SS', 'lag_days' => 0],
        ], DinamikaDependencyParser::parse('6SS+72 days,5SS+10 days,8SS'));
    }

    public function test_parses_negative_lag_and_weeks(): void
    {
        $this->assertSame(
            [['msp_id' => 4, 'type' => 'FS', 'lag_days' => -2]],
            DinamikaDependencyParser::parse('4FS-2 days')
        );
        $this->assertSame(
            [['msp_id' => 9, 'type' => 'FF', 'lag_days' => 14]],
            DinamikaDependencyParser::parse('9FF+2 wks')
        );
    }

    public function test_skips_invalid_and_empty(): void
    {
        $this->assertSame([], DinamikaDependencyParser::parse(null));
        $this->assertSame([], DinamikaDependencyParser::parse('  '));
        $this->assertSame(
            [['msp_id' => 3, 'type' => 'FS', 'lag_days' => 0]],
            DinamikaDependencyParser::parse('xyz,3,??')
        );
    }

    public function test_format_round_trip(): void
    {
        $this->assertSame('2', DinamikaDependencyParser::format(2, 'FS', 0));
        $this->assertSame('2SS+10 days', DinamikaDependencyParser::format(2, 'SS', 10));
        $this->assertSame('8SS', DinamikaDependencyParser::format(8, 'SS', 0));
        $this->assertSame('4FS-2 days', DinamikaDependencyParser::format(4, 'FS', -2));

        $parsed = DinamikaDependencyParser::parse('6SS+72 days,5SS+10 days,8SS');
        $this->assertSame('6SS+72 days,5SS+10 days,8SS', DinamikaDependencyParser::formatList($parsed));
    }
}
