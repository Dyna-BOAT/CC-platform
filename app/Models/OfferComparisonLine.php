<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfferComparisonLine extends Model
{
    protected $fillable = [
        'offer_comparison_id',
        'match_key',
        'sifra',
        'redni_broj',
        'opis',
        'jm',
        'source_sheet',
        'source_file',
        'predmer_kolicina',
        'predmer_cena',
        'predmer_ukupno',
        'predmer_isporuka',
        'in_predmer',
        'selected_bid_id',
        'sort_order',
    ];

    protected $casts = [
        'predmer_kolicina' => 'float',
        'predmer_cena' => 'float',
        'predmer_ukupno' => 'float',
        'in_predmer' => 'boolean',
        'selected_bid_id' => 'integer',
    ];

    public function comparison(): BelongsTo
    {
        return $this->belongsTo(OfferComparison::class, 'offer_comparison_id');
    }

    public function selectedBid(): BelongsTo
    {
        return $this->belongsTo(OfferComparisonBid::class, 'selected_bid_id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(OfferComparisonLineValue::class, 'offer_comparison_line_id');
    }

    public function valueForBid(int $bidId): ?OfferComparisonLineValue
    {
        return $this->values->firstWhere('offer_comparison_bid_id', $bidId);
    }

    public function isManualPredmerLine(): bool
    {
        return str_starts_with((string) $this->match_key, 'manual:');
    }

    /** Ručno dodata pozicija označena kao potencijalno naknadni radovi. */
    public function isNaknadniRadovi(): bool
    {
        $key = (string) $this->match_key;
        if (str_starts_with($key, 'manual:naknadni:')) {
            return true;
        }
        if (str_starts_with($key, 'manual:plain:')) {
            return false;
        }

        // Starije ručne pozicije (samo manual:…) — tretiraj kao potencijalno naknadne
        return str_starts_with($key, 'manual:');
    }
}
