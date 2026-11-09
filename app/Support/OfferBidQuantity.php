<?php

namespace App\Support;

use App\Models\OfferComparison;
use App\Models\OfferComparisonLine;

/**
 * Količina po ponudi za poziciju: izmena (cell note) → vrednost iz ponude → null.
 * Predmer količina se ne nameće automatski — koristi se samo kad pozivalac eksplicitno fallback-uje.
 */
final class OfferBidQuantity
{
    public static function effective(OfferComparison $comparison, OfferComparisonLine $line, int $bidId): ?float
    {
        if ($bidId <= 0) {
            return null;
        }

        $matchKey = (string) $line->match_key;
        $noteRaw = $comparison->meta['cell_notes'][$matchKey]['b:'.$bidId.':kol']['text'] ?? null;
        if (is_scalar($noteRaw) && trim((string) $noteRaw) !== '') {
            $fromNote = LocalizedNumber::parse($noteRaw) ?? ManualCalcPrice::fromText((string) $noteRaw);
            if ($fromNote !== null) {
                return $fromNote;
            }
        }

        $value = $line->relationLoaded('values')
            ? $line->values->firstWhere('offer_comparison_bid_id', $bidId)
            : $line->valueForBid($bidId);
        if ($value && $value->kolicina !== null && $value->kolicina !== '') {
            return (float) $value->kolicina;
        }

        return null;
    }

    /**
     * Količina za obračun: izmena/ponuda, inače predmer (da postojeće pozicije bez kol. u ponudi i dalje rade).
     */
    public static function forPricing(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        int $bidId,
        ?float $predmerQty
    ): ?float {
        $offerQty = self::effective($comparison, $line, $bidId);

        return $offerQty ?? $predmerQty;
    }

    public static function coversPredmer(?float $offerQty, ?float $predmerQty, float $epsilon = 0.0001): bool
    {
        if ($predmerQty === null) {
            return true;
        }
        if ($offerQty === null) {
            // Nema kol. u ponudi — tretiramo kao punu (fallback na predmer).
            return true;
        }

        return ($offerQty + $epsilon) >= $predmerQty;
    }
}
