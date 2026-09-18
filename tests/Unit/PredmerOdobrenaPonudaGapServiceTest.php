<?php

namespace Tests\Unit;

use App\Models\DinamikaIzvodjenja;
use App\Services\Predmer\PredmerOdobrenaPonudaGapService;
use PHPUnit\Framework\TestCase;

class PredmerOdobrenaPonudaGapServiceTest extends TestCase
{
    public function test_offer_keys_prefer_sifra_then_poz(): void
    {
        $svc = new PredmerOdobrenaPonudaGapService;
        $keys = $svc->offerKeys([
            'sifra' => '7.1',
            'pozicija_predmera' => '12',
            'opis' => 'Granitna keramika 60x60 u kupatilu',
        ]);

        $this->assertContains('sifra:7.1', $keys);
        $this->assertContains('rb:12', $keys);
        $this->assertNotEmpty(array_filter($keys, fn ($k) => str_starts_with((string) $k, 'opis:')));
    }

    public function test_match_dinamika_to_offer_by_sifra(): void
    {
        $svc = new PredmerOdobrenaPonudaGapService;
        $index = $svc->indexOfferItems([
            ['sifra' => '7.1', 'pozicija_predmera' => '1', 'opis' => 'Keramika'],
        ]);

        $din = new DinamikaIzvodjenja([
            'sifra' => '7.1',
            'pozicija_predmera' => '99',
            'opis_radova' => 'Nešto drugo',
            'kolicina' => 10,
        ]);

        $hit = $svc->matchOffer($din, $index);
        $this->assertNotNull($hit);
        $this->assertSame('7.1', $hit['sifra']);
    }

    public function test_unmatched_when_no_sifra_poz_or_opis(): void
    {
        $svc = new PredmerOdobrenaPonudaGapService;
        $index = $svc->indexOfferItems([
            ['sifra' => '7.1', 'pozicija_predmera' => '1', 'opis' => 'Keramika 60x60 u kupatilu'],
        ]);

        $din = new DinamikaIzvodjenja([
            'sifra' => '9.9',
            'pozicija_predmera' => '88',
            'opis_radova' => 'Aluminijumska fasada sa termo prekidom',
            'kolicina' => 4,
        ]);

        $this->assertNull($svc->matchOffer($din, $index));
    }
}
