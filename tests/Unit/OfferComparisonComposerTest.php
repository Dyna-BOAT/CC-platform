<?php

namespace Tests\Unit;

use App\Models\OfferComparisonBid;
use App\Models\OfferComparisonLine;
use App\Models\OfferComparisonLineValue;
use App\Services\OfferComparison\OfferComparisonComposer;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class OfferComparisonComposerTest extends TestCase
{
    public function test_unselected_line_keeps_investor_price_and_qty(): void
    {
        $line = $this->line([
            'predmer_kolicina' => 10,
            'predmer_cena' => 100,
            'predmer_ukupno' => 999,
            'in_predmer' => true,
        ]);
        $bids = new Collection([$this->bid(5, 'Acme')]);
        $line->setRelation('values', collect([
            $this->value(5, 12, 80, 960),
        ]));

        $out = (new OfferComparisonComposer)->composeLine($line, $bids);

        $this->assertTrue($out['included']);
        $this->assertSame(10.0, $out['kolicina']);
        $this->assertSame(100.0, $out['cena']);
        $this->assertSame(1000.0, $out['ukupno']);
        $this->assertSame('Predmer investitora', $out['source']);
        $this->assertNull($out['source_bid_id']);
    }

    public function test_selected_bid_uses_bid_price_and_investor_qty(): void
    {
        $line = $this->line([
            'predmer_kolicina' => 10,
            'predmer_cena' => 100,
            'predmer_ukupno' => 1000,
            'in_predmer' => true,
            'selected_bid_id' => 5,
        ]);
        $bids = new Collection([$this->bid(5, 'Acme')]);
        $line->setRelation('values', collect([
            $this->value(5, 12, 80, 960),
        ]));

        $out = (new OfferComparisonComposer)->composeLine($line, $bids);

        $this->assertSame(10.0, $out['kolicina']);
        $this->assertSame(80.0, $out['cena']);
        $this->assertSame(800.0, $out['ukupno']);
        $this->assertSame('Acme', $out['source']);
        $this->assertSame(5, $out['source_bid_id']);
    }

    public function test_position_only_in_offer_is_included_when_selected(): void
    {
        $line = $this->line([
            'opis' => 'Nova pozicija',
            'in_predmer' => false,
            'selected_bid_id' => 7,
        ]);
        $bids = new Collection([$this->bid(7, 'Beta')]);
        $line->setRelation('values', collect([
            $this->value(7, 4, 40, 160, OfferComparisonLineValue::STATUS_ADDED, 'Nova pozicija'),
        ]));

        $out = (new OfferComparisonComposer)->composeLine($line, $bids);

        $this->assertTrue($out['included']);
        $this->assertSame(4.0, $out['kolicina']);
        $this->assertSame(40.0, $out['cena']);
        $this->assertSame(160.0, $out['ukupno']);
        $this->assertSame('Beta', $out['source']);
    }

    public function test_position_only_in_offer_is_skipped_until_selected(): void
    {
        $line = $this->line([
            'opis' => 'Nova pozicija',
            'in_predmer' => false,
        ]);
        $bids = new Collection([$this->bid(7, 'Beta')]);
        $line->setRelation('values', collect([
            $this->value(7, 4, 40, 160, OfferComparisonLineValue::STATUS_ADDED),
        ]));

        $out = (new OfferComparisonComposer)->composeLine($line, $bids);

        $this->assertFalse($out['included']);
    }

    private function line(array $attrs): OfferComparisonLine
    {
        $line = new OfferComparisonLine($attrs);
        $line->id = 11;
        $line->opis = $attrs['opis'] ?? 'Beton C25/30';
        $line->jm = 'm3';

        return $line;
    }

    private function bid(int $id, string $label): OfferComparisonBid
    {
        $bid = new OfferComparisonBid(['label' => $label]);
        $bid->id = $id;

        return $bid;
    }

    private function value(
        int $bidId,
        float $qty,
        float $cena,
        float $ukupno,
        string $status = OfferComparisonLineValue::STATUS_OK,
        ?string $opis = null,
    ): OfferComparisonLineValue {
        $v = new OfferComparisonLineValue([
            'offer_comparison_bid_id' => $bidId,
            'kolicina' => $qty,
            'cena' => $cena,
            'ukupno' => $ukupno,
            'status' => $status,
            'opis' => $opis,
        ]);

        return $v;
    }
}
