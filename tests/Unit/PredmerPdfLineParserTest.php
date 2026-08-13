<?php

namespace Tests\Unit;

use App\Services\Predmer\PredmerPdfLineParser;
use App\Services\Predmer\PredmerPdfReader;
use Tests\TestCase;

class PredmerPdfLineParserTest extends TestCase
{
    public function test_parses_sifra_opis_jm_kolicina(): void
    {
        $parser = new PredmerPdfLineParser;
        $rows = $parser->parse("1.2 Beton C25/30 m3 12,50\nIskop zemlje m3 45,00");

        $this->assertCount(2, $rows);
        $this->assertSame('1.2', $rows[0]['poz']);
        $this->assertSame('Beton C25/30', $rows[0]['opis']);
        $this->assertSame('m3', $rows[0]['jm']);
        $this->assertEquals(12.5, $rows[0]['kolicina']);
        $this->assertNull($rows[1]['poz']);
        $this->assertSame('Iskop zemlje', $rows[1]['opis']);
        $this->assertEquals(45.0, $rows[1]['kolicina']);
    }

    public function test_merges_jm_qty_on_next_line(): void
    {
        $parser = new PredmerPdfLineParser;
        $rows = $parser->parse("3.1 Postavljanje keramike\nm2 120,00");

        $this->assertCount(1, $rows);
        $this->assertSame('3.1', $rows[0]['poz']);
        $this->assertSame('Postavljanje keramike', $rows[0]['opis']);
        $this->assertSame('m2', $rows[0]['jm']);
        $this->assertEquals(120.0, $rows[0]['kolicina']);
    }

    public function test_parses_kolicina_then_jm(): void
    {
        $parser = new PredmerPdfLineParser;
        $rows = $parser->parse('2.4 Armatura 1.250,00 kg');

        $this->assertCount(1, $rows);
        $this->assertSame('2.4', $rows[0]['poz']);
        $this->assertSame('kg', $rows[0]['jm']);
        $this->assertEquals(1250.0, $rows[0]['kolicina']);
    }

    public function test_skips_rekapitulacija(): void
    {
        $parser = new PredmerPdfLineParser;
        $rows = $parser->parse("Rekapitulacija radova\nUkupno 1.000,00");

        $this->assertSame([], $rows);
    }

    public function test_looks_like_predmer_filename(): void
    {
        $this->assertTrue(PredmerPdfReader::looksLikePredmerName('Predmer radova AG.pdf'));
        $this->assertTrue(PredmerPdfReader::looksLikePredmerName('Predracun_instalacije.pdf'));
        $this->assertFalse(PredmerPdfReader::looksLikePredmerName('Nacrti_sprat_1.pdf'));
        $this->assertFalse(PredmerPdfReader::looksLikePredmerName('Ugovor.pdf'));
    }
}
