<?php

namespace Tests\Unit;

use App\Services\Predmer\PredmerKategorijaMatcher;
use Tests\TestCase;

class PredmerKategorijaMatcherTest extends TestCase
{
    public function test_score_text_exact_and_partial(): void
    {
        $m = new PredmerKategorijaMatcher;
        $this->assertSame(100, $m->scoreText('Beton C25/30', 'beton c25/30'));
        $this->assertGreaterThanOrEqual(55, $m->scoreText('beton', 'beton c25/30 armirani'));
        $this->assertSame(0, $m->scoreText('', 'beton'));
    }

    public function test_predlog_when_no_match(): void
    {
        $m = new PredmerKategorijaMatcher;
        $p = $m->predlogFields([
            'opis_aktivnosti' => 'Postavljanje granitne keramike 60x60',
            'sifra' => '7.1',
            'grupa_radova' => 'Enterijer',
        ], null);

        $this->assertSame('pozicija', $p['nivo']);
        $this->assertSame('7.1', $p['sifra']);
        $this->assertStringContainsString('Predlog nove pozicije', $p['label']);
        $this->assertStringContainsString('keramike', $p['naziv']);
    }

    public function test_enrich_row_links_high_score_candidate(): void
    {
        $m = new PredmerKategorijaMatcher;
        $catalog = ['items' => [
            $m->item('pozicija', 3, 10, 20, 30, null, '7.1', 'Granitna keramika 60x60', 10, 'Enterijer › Keramika 60x60'),
        ]];
        $row = $m->enrichRow([
            'opis_aktivnosti' => 'Granitna keramika 60x60',
            'sifra' => '7.1',
            'grupa_radova_id' => 10,
        ], $catalog);

        $this->assertSame('link', $row['kat_match_action']);
        $this->assertSame(30, $row['pozicija_radova_id']);
        $this->assertSame(20, $row['vrsta_radova_id']);
        $this->assertGreaterThanOrEqual(70, $row['kat_score']);
    }

    public function test_enrich_row_proposes_when_unrelated(): void
    {
        $m = new PredmerKategorijaMatcher;
        $catalog = ['items' => [
            $m->item('pozicija', 3, 10, 20, 30, null, '1.1', 'Iskop zemlje', 10, 'Zemljani › Iskop'),
        ]];
        $row = $m->enrichRow([
            'opis_aktivnosti' => 'Montaža aluminijumske fasade sa termo prekidom',
            'sifra' => '9.4',
            'grupa_radova_id' => 10,
            'grupa_radova' => 'Fasada',
        ], $catalog);

        $this->assertSame('propose', $row['kat_match_action']);
        $this->assertEmpty($row['pozicija_radova_id'] ?? null);
        $this->assertStringContainsString('Predlog nove pozicije', $row['kat_predlog']);
    }
}
