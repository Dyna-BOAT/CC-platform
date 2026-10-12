<?php

namespace Tests\Unit;

use App\Models\OfferComparisonBid;
use App\Models\OfferComparisonLine;
use App\Services\Predmer\OfferComparisonKooperantStavke;
use Illuminate\Support\Collection;
use Tests\TestCase;

class OfferComparisonKooperantStavkeTest extends TestCase
{
    public function test_ista_stavka_moze_biti_rad_materijal_ili_oba(): void
    {
        $rad = $this->bid(1, 10, 'rad', 'Izvođač radova');
        $mat = $this->bid(2, 20, 'materijal', 'Dobavljač');
        $oba = $this->bid(3, 10, 'radimaterijal', 'Izvođač radova');
        $bids = new Collection([$rad, $mat, $oba]);

        $lines = new Collection([
            $this->line('1.1', 'Iskop', 12, null, 1, null),
            $this->line('1.2', 'Cev', 8, null, null, 2),
            $this->line('1.3', 'Šaht', 3, 3, null, null),
            $this->line('1.4', 'Oplata', 5, null, 1, 1),
        ]);

        $svc = new OfferComparisonKooperantStavke;
        $zaRad = $svc->rowsForPartner($lines, $bids, 10, '');
        $zaMat = $svc->rowsForPartner($lines, $bids, 20, '');

        $this->assertSame(['1.1', '1.3', '1.4'], array_column($zaRad, 'sifra'));
        $this->assertSame(['rad', 'radimaterijal', 'radimaterijal'], array_column($zaRad, 'tip'));
        $this->assertSame(['1.2'], array_column($zaMat, 'sifra'));
        $this->assertSame('materijal', $zaMat[0]['tip']);
        $this->assertSame(8.0, $zaMat[0]['kolicina']);
    }

    private function bid(int $id, int $partnerId, string $tip, string $label): OfferComparisonBid
    {
        $bid = new OfferComparisonBid([
            'poslovni_partner_id' => $partnerId,
            'tip_angazovanja' => $tip,
            'label' => $label,
        ]);
        $bid->id = $id;

        return $bid;
    }

    private function line(string $sifra, string $opis, float $kolicina, ?int $combined, ?int $rad, ?int $mat): OfferComparisonLine
    {
        return new OfferComparisonLine([
            'sifra' => $sifra,
            'opis' => $opis,
            'jm' => 'm3',
            'predmer_kolicina' => $kolicina,
            'selected_bid_id' => $combined,
            'selected_rad_bid_id' => $rad,
            'selected_materijal_bid_id' => $mat,
        ]);
    }
}
