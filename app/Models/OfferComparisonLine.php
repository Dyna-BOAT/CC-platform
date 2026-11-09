<?php

namespace App\Models;

use App\Support\OfferBidQuantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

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
        'selected_rad_bid_id',
        'selected_materijal_bid_id',
        'sort_order',
    ];

    protected $casts = [
        'predmer_kolicina' => 'float',
        'predmer_cena' => 'float',
        'predmer_ukupno' => 'float',
        'in_predmer' => 'boolean',
        'selected_bid_id' => 'integer',
        'selected_rad_bid_id' => 'integer',
        'selected_materijal_bid_id' => 'integer',
    ];

    public function comparison(): BelongsTo
    {
        return $this->belongsTo(OfferComparison::class, 'offer_comparison_id');
    }

    public function selectedBid(): BelongsTo
    {
        return $this->belongsTo(OfferComparisonBid::class, 'selected_bid_id');
    }

    public function hasChosenPrice(): bool
    {
        return (bool) $this->selected_bid_id
            || (bool) $this->selected_rad_bid_id
            || (bool) $this->selected_materijal_bid_id;
    }

    /**
     * Red je pozicija za obradu samo kada ima i količinu i jedinicu mere.
     */
    public function isObradaPosition(): bool
    {
        if ($this->predmer_kolicina === null || $this->predmer_kolicina === '') {
            return false;
        }

        return trim((string) ($this->jm ?? '')) !== '';
    }

    /**
     * Pokriće cene: puna ponuda (rad i materijal) ili posebno izvođenje i materijal.
     * Količina: izabrane ponude (sa izmenama) moraju pokriti predmer količinu.
     *
     * @param  Collection<int, OfferComparisonBid>  $bids
     * @return array{combined: ?int, rad: ?int, materijal: ?int, fali_materijal: bool, fali_izvodjenje: bool, fali_kolicina: bool}
     */
    public function priceCoverage(Collection $bids, bool $materialOnlySheet = false, ?OfferComparison $comparison = null): array
    {
        $combined = $this->selected_bid_id ? (int) $this->selected_bid_id : null;
        $rad = $this->selected_rad_bid_id ? (int) $this->selected_rad_bid_id : null;
        $mat = $this->selected_materijal_bid_id ? (int) $this->selected_materijal_bid_id : null;

        if ($combined) {
            $tip = $bids->firstWhere('id', $combined)?->tipAngazovanja();
            if ($tip === ListaPonuda::TIP_RAD) {
                $rad = $rad ?: $combined;
                $combined = null;
            } elseif ($tip === ListaPonuda::TIP_MATERIJAL) {
                $mat = $mat ?: $combined;
                $combined = null;
            }
        }

        $hasQty = $this->predmer_kolicina !== null;
        $faliMaterijal = $hasQty && $combined === null && $rad !== null && $mat === null;
        $faliIzvodjenje = ! $materialOnlySheet && $hasQty && $combined === null && $mat !== null && $rad === null;
        $faliKolicina = false;
        if ($comparison && $hasQty) {
            $predmerQty = (float) $this->predmer_kolicina;
            $slotIds = $combined
                ? [$combined]
                : array_values(array_filter([$rad, $mat]));
            foreach ($slotIds as $slotId) {
                $offerQty = OfferBidQuantity::effective($comparison, $this, (int) $slotId);
                if (! OfferBidQuantity::coversPredmer($offerQty, $predmerQty)) {
                    $faliKolicina = true;
                    break;
                }
            }
        }

        return [
            'combined' => $combined,
            'rad' => $rad,
            'materijal' => $mat,
            'fali_materijal' => $faliMaterijal,
            'fali_izvodjenje' => $faliIzvodjenje,
            'fali_kolicina' => $faliKolicina,
        ];
    }

    /**
     * Pozicija je popunjena kada je izabrana ponuda za rad i za materijal,
     * ili jedna ponuda koja pokriva rad i materijal, i količine pokrivaju predmer.
     *
     * @param  Collection<int, OfferComparisonBid>  $bids
     */
    public function isFullyCovered(Collection $bids, bool $materialOnlySheet = false, ?OfferComparison $comparison = null): bool
    {
        $coverage = $this->priceCoverage($bids, $materialOnlySheet, $comparison);
        if (! empty($coverage['fali_kolicina'])) {
            return false;
        }
        if ($materialOnlySheet) {
            return $coverage['combined'] !== null || $coverage['materijal'] !== null;
        }

        return $coverage['combined'] !== null
            || ($coverage['rad'] !== null && $coverage['materijal'] !== null);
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
