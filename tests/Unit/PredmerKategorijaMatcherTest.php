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

        $this->assertSame('vrsta', $p['nivo']);
        $this->assertNull($p['sifra']);
        $this->assertSame('', $p['naziv']);
        $this->assertStringContainsString('Predlog nove vrste', $p['label']);
        $this->assertStringContainsString('Enterijer', $p['label']);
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
        $this->assertSame('vrsta', $row['kat_predlog_nivo']);
        $this->assertSame('', $row['kat_predlog_naziv']);
        $this->assertNull($row['kat_predlog_sifra']);
        $this->assertStringContainsString('Predlog nove vrste', $row['kat_predlog']);
        $this->assertStringContainsString('Fasada', $row['kat_predlog']);
    }

    public function test_enrich_row_links_vrsta_and_leaves_pozicija_empty(): void
    {
        $m = new PredmerKategorijaMatcher;
        $catalog = ['items' => [
            $m->item('vrsta', 2, 10, 20, null, null, '2', 'Zemljani radovi', 10, 'ViK › Zemljani radovi'),
        ]];
        $row = $m->enrichRow([
            'opis_aktivnosti' => 'Zemljani radovi',
            'grupa_radova_id' => 10,
        ], $catalog);

        $this->assertSame('link', $row['kat_match_action']);
        $this->assertSame(20, $row['vrsta_radova_id']);
        $this->assertNull($row['pozicija_radova_id']);
        $this->assertNull($row['podpozicija_radova_id']);
    }

    public function test_ai_pozicija_predlog_stays_a_vrsta_suggestion(): void
    {
        $m = new PredmerKategorijaMatcher;
        $p = $m->predlogFields([
            'opis_aktivnosti' => 'Iskop rova za cev',
            'sifra' => '6.2',
            'grupa_radova' => 'ViK',
            'ai_predlog_nova_kategorija' => 'Pozicija: Iskop rova za cev',
        ], null);

        $this->assertSame('vrsta', $p['nivo']);
        $this->assertSame('', $p['naziv']);
        $this->assertNull($p['sifra']);
        $this->assertStringContainsString('Predlog nove vrste', $p['label']);
        $this->assertStringContainsString('ViK', $p['label']);
        $this->assertStringNotContainsString('Iskop rova', $p['label']);
    }

    public function test_ai_vrsta_predlog_keeps_the_vrsta_name(): void
    {
        $m = new PredmerKategorijaMatcher;
        $p = $m->predlogFields([
            'grupa_radova' => 'ViK',
            'ai_predlog_nova_kategorija' => 'Vrsta: Zemljani radovi',
        ], null);

        $this->assertSame('vrsta', $p['nivo']);
        $this->assertSame('Zemljani radovi', $p['naziv']);
        $this->assertNull($p['sifra']);
        $this->assertStringContainsString('Zemljani radovi', $p['label']);
        $this->assertStringContainsString('ViK', $p['label']);
    }
}
