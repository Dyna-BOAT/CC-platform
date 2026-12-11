<?php

namespace App\Models;

use App\Support\OfferBidQuantity;
use App\Support\OfferPriceSlots;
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
     * Pozicija u obradi ima vrednost u JM ili količini (ili u obe kolone).
     */
    public function isObradaPosition(): bool
    {
        $hasQuantity = $this->predmer_kolicina !== null && $this->predmer_kolicina !== '';
        $hasUnit = trim((string) ($this->jm ?? '')) !== '';
        if (! $hasQuantity && ! $hasUnit) {
            return false;
        }
        $opis = trim((string) ($this->opis ?? ''));
        if ($opis !== '' && self::opisIsMeasurementClause($opis)) {
            return false;
        }
        if ($opis !== '' && preg_match('/\bukupno\s*:?\s*$/ui', $opis) === 1) {
            return false;
        }
        return true;
    }

    /**
     * Poseban red „Obračun po m3”, ne rečenica unutar opisa pozicije.
     */
    public static function opisIsMeasurementClause(string $opis): bool
    {
        return preg_match('/^\s*[-–—*]?\s*obra[cč]un(?:\s|po\b|:)/ui', trim($opis)) === 1;
    }

    /**
     * Pokriće cene: puna / rad / materijal (liste bidova).
     * Količina: unutar uloge saberi kol.; između R i M svaka uloga mora pokriti predmer.
     *
     * @param  Collection<int, OfferComparisonBid>  $bids
     * @return array{
     *   combined: ?int,
     *   rad: ?int,
     *   materijal: ?int,
     *   combined_ids: list<int>,
     *   rad_ids: list<int>,
     *   materijal_ids: list<int>,
     *   fali_materijal: bool,
     *   fali_izvodjenje: bool,
     *   fali_kolicina: bool,
     *   qty_by_role: array{puna?: float|null, rad?: float|null, materijal?: float|null},
     *   qty_short_bid_ids: list<int>
     * }
     */
    public function priceCoverage(Collection $bids, bool $materialOnlySheet = false, ?OfferComparison $comparison = null): array
    {
        $slots = $comparison
            ? OfferPriceSlots::forLine($comparison, $this)
            : [
                'puna' => $this->selected_bid_id ? [(int) $this->selected_bid_id] : [],
                'rad' => $this->selected_rad_bid_id ? [(int) $this->selected_rad_bid_id] : [],
                'materijal' => $this->selected_materijal_bid_id ? [(int) $this->selected_materijal_bid_id] : [],
            ];

        $combinedIds = $slots['puna'];
        $radIds = $slots['rad'];
        $matIds = $slots['materijal'];

        // Legacy tip: RM kolona označena kao samo R/M → pomeri u odgovarajući slot.
        if ($combinedIds !== [] && $radIds === [] && $matIds === []) {
            $movedRad = [];
            $movedMat = [];
            $keptPuna = [];
            foreach ($combinedIds as $cid) {
                $tip = $bids->firstWhere('id', $cid)?->tipAngazovanja();
                if ($tip === ListaPonuda::TIP_RAD) {
                    $movedRad[] = $cid;
                } elseif ($tip === ListaPonuda::TIP_MATERIJAL) {
                    $movedMat[] = $cid;
                } else {
                    $keptPuna[] = $cid;
                }
            }
            if ($keptPuna === [] && ($movedRad !== [] || $movedMat !== [])) {
                $combinedIds = [];
                $radIds = array_values(array_unique(array_merge($radIds, $movedRad)));
                $matIds = array_values(array_unique(array_merge($matIds, $movedMat)));
            }
        }

        $combined = $combinedIds[0] ?? null;
        $rad = $radIds[0] ?? null;
        $mat = $matIds[0] ?? null;

        $hasQty = $this->predmer_kolicina !== null;
        $faliMaterijal = $hasQty && $combinedIds === [] && $radIds !== [] && $matIds === [];
        $faliIzvodjenje = ! $materialOnlySheet && $hasQty && $combinedIds === [] && $matIds !== [] && $radIds === [];

        $faliKolicina = false;
        $qtyByRole = [];
        $qtyShortBidIds = [];
        if ($comparison && $hasQty) {
            $predmerQty = (float) $this->predmer_kolicina;
            $roles = $combinedIds !== []
                ? ['puna' => $combinedIds]
                : array_filter([
                    'rad' => $radIds,
                    'materijal' => $matIds,
                ], static fn ($ids) => $ids !== []);

            foreach ($roles as $role => $ids) {
                $sum = 0.0;
                $anyExplicit = false;
                foreach ($ids as $slotId) {
                    $offerQty = OfferBidQuantity::effective($comparison, $this, (int) $slotId);
                    if ($offerQty === null) {
                        // Nema kol. u ponudi → tretira se kao puna predmer količina.
                        $sum += $predmerQty;
                    } else {
                        $anyExplicit = true;
                        $sum += $offerQty;
                        if (($offerQty + 0.0001) < $predmerQty && count($ids) === 1) {
                            $qtyShortBidIds[] = (int) $slotId;
                        }
                    }
                }
                $qtyByRole[$role] = $sum;
                // Unutar uloge: zbir mora pokriti predmer (kad postoji bar jedna eksplicitna kol.).
                if ($anyExplicit && ($sum + 0.0001) < $predmerQty) {
                    $faliKolicina = true;
                    foreach ($ids as $slotId) {
                        $offerQty = OfferBidQuantity::effective($comparison, $this, (int) $slotId);
                        if ($offerQty !== null) {
                            $qtyShortBidIds[] = (int) $slotId;
                        }
                    }
                }
            }
            $qtyShortBidIds = array_values(array_unique($qtyShortBidIds));
        }

        return [
            'combined' => $combined,
            'rad' => $rad,
            'materijal' => $mat,
            'combined_ids' => $combinedIds,
            'rad_ids' => $radIds,
            'materijal_ids' => $matIds,
            'fali_materijal' => $faliMaterijal,
            'fali_izvodjenje' => $faliIzvodjenje,
            'fali_kolicina' => $faliKolicina,
            'qty_by_role' => $qtyByRole,
            'qty_short_bid_ids' => $qtyShortBidIds,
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
