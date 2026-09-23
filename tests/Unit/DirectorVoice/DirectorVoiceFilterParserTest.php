<?php

namespace Tests\Unit\DirectorVoice;

use App\Services\DirectorVoice\DirectorVoiceFilterParser;
use PHPUnit\Framework\TestCase;

class DirectorVoiceFilterParserTest extends TestCase
{
    public function test_parses_january_month_and_newest_sort(): void
    {
        $parser = new DirectorVoiceFilterParser();
        $filters = $parser->parse('odobrene ponude u januaru 2025 od najnovijeg');

        $this->assertSame('odobrene', $filters['status']);
        $this->assertSame('2025-01-01', $filters['date_from']);
        $this->assertSame('2025-01-31', $filters['date_to']);
        $this->assertSame('desc', $filters['sort']);
    }

    public function test_parses_arrived_material_offers_not_processed(): void
    {
        $parser = new DirectorVoiceFilterParser();
        $arrived = $parser->parse('daj mi pristigle ponude za materijale od najstarijeg datuma');

        $this->assertSame('pristigle', $arrived['status']);
        $this->assertSame('materijal', $arrived['tip']);
        $this->assertSame('asc', $arrived['sort']);
        $this->assertFalse($arrived['processed_only'] ?? false);

        $processed = $parser->parse('daj mi obrađene ponude za materijale');
        $this->assertSame('obradjene', $processed['status']);
        $this->assertTrue($processed['processed_only'] ?? false);

        $unprocessed = $parser->parse('otvori sve neobrađene ponude');
        $this->assertSame('neobradjene', $unprocessed['status']);
        $this->assertFalse($unprocessed['processed_only'] ?? false);
    }

    public function test_parses_work_and_material_type(): void
    {
        $parser = new DirectorVoiceFilterParser();
        $filters = $parser->parse('samo rad i materijal');

        $this->assertSame('radimaterijal', $filters['tip']);
    }

    public function test_describe_lists_active_filters(): void
    {
        $parser = new DirectorVoiceFilterParser();
        $label = $parser->describe([
            'tip' => 'materijal',
            'partner' => 'cement',
            'sort' => 'asc',
        ]);

        $this->assertStringContainsString('materijal', $label);
        $this->assertStringContainsString('cement', $label);
        $this->assertStringContainsString('najstarijeg', $label);
    }
}
