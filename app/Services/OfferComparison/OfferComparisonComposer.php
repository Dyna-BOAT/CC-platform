<?php

namespace App\Services\OfferComparison;

use App\Models\OfferComparison;
use App\Models\OfferComparisonLine;
use App\Models\OfferComparisonLineValue;
use App\Support\LocalizedNumber;
use App\Support\ManualCalcPrice;
use App\Support\OfferBidQuantity;
use App\Support\OfferPriceSlots;
use Illuminate\Support\Collection;

/**
 * Sastavlja našu cenu po poziciji: količine iz predmera investitora, jc iz izabranog bid-a.
 */
class OfferComparisonComposer
{
    /** @var array<string, array<string, mixed>> */
    private array $valueColumns = [];

    /** @var array<string, array<string, mixed>> */
    private array $gridRows = [];

    private ?OfferComparison $comparison = null;

    /**
     * @return array{
     *   lines: list<array<string, mixed>>,
     *   total: float,
     *   selected_count: int,
     *   line_count: int,
     *   included_count: int
     * }
     */
    public function compose(OfferComparison $comparison): array
    {
        $bids = $comparison->bids;
        $lines = [];
        $total = 0.0;
        $selectedCount = 0;
        $includedCount = 0;

        $this->comparison = $comparison;
        $this->bindValueColumns($comparison);

        foreach ($comparison->lines as $line) {
            $composed = $this->applyValueColumns($line, $this->composeLine($line, $bids));
            if ($line->hasChosenPrice()) {
                $selectedCount++;
            }
            if ($composed['included']) {
                $includedCount++;
                if ($composed['ukupno'] !== null) {
                    $total += (float) $composed['ukupno'];
                }
            }
            $lines[] = $composed;
        }

        return [
            'lines' => $lines,
            'total' => round($total, 4),
            'selected_count' => $selectedCount,
            'line_count' => $comparison->lines->count(),
            'included_count' => $includedCount,
        ];
    }

    /**
     * @param  Collection<int, \App\Models\OfferComparisonBid>  $bids
     * @return array<string, mixed>
     */
    public function composeLine(OfferComparisonLine $line, Collection $bids): array
    {
        $coverage = $line->priceCoverage($bids, false, $this->comparison);
        $combinedIds = is_array($coverage['combined_ids'] ?? null) ? $coverage['combined_ids'] : array_values(array_filter([(int) ($coverage['combined'] ?? 0)]));
        $radIds = is_array($coverage['rad_ids'] ?? null) ? $coverage['rad_ids'] : array_values(array_filter([(int) ($coverage['rad'] ?? 0)]));
        $matIds = is_array($coverage['materijal_ids'] ?? null) ? $coverage['materijal_ids'] : array_values(array_filter([(int) ($coverage['materijal'] ?? 0)]));
        $selectedBidId = $combinedIds[0] ?? ($radIds[0] ?? ($matIds[0] ?? null));
        $source = 'Predmer investitora';
        $cena = $line->predmer_cena !== null ? (float) $line->predmer_cena : null;
        $predmerQty = $line->in_predmer && $line->predmer_kolicina !== null
            ? (float) $line->predmer_kolicina
            : null;
        $kolicina = $predmerQty;
        $ukupno = $line->predmer_ukupno !== null ? (float) $line->predmer_ukupno : null;
        $isporuka = $this->trimOrNull($line->predmer_isporuka ?? null);
        $opis = $line->opis;
        $jm = $line->jm;
        $qtyCovered = 0.0;
        $offerQtyParts = [];

        if ($combinedIds !== []) {
            $priced = $this->sumSlotPrices($line, $bids, $combinedIds, $predmerQty, 'puna');
            if ($priced['has']) {
                $source = $priced['source'];
                $cena = $priced['cena'];
                $ukupno = $priced['ukupno'];
                $qtyCovered = $priced['qty_sum'];
                $offerQtyParts = $priced['qty_parts'];
                $selectedBidId = $combinedIds[0];
                if (! $line->in_predmer && $priced['qty_sum'] > 0) {
                    $kolicina = $priced['qty_sum'];
                }
                if ($priced['opis'] !== null) {
                    $opis = $priced['opis'];
                }
                if ($priced['isporuka'] !== null) {
                    $isporuka = $priced['isporuka'];
                }
            } else {
                $selectedBidId = null;
                $ukupno = $this->multiplyOrFallback($kolicina, $cena, $ukupno);
            }
        } elseif ($radIds !== [] || $matIds !== []) {
            $parts = [];
            $ukupnoSum = 0.0;
            $hasCena = false;
            $roleQtyMax = 0.0;
            foreach (['rad' => ['ids' => $radIds, 'label' => 'Izvođenje'], 'materijal' => ['ids' => $matIds, 'label' => 'Materijal']] as $slot => $meta) {
                if ($meta['ids'] === []) {
                    continue;
                }
                $priced = $this->sumSlotPrices($line, $bids, $meta['ids'], $predmerQty, $slot);
                if (! $priced['has']) {
                    continue;
                }
                $hasCena = true;
                $ukupnoSum += (float) $priced['ukupno'];
                $roleQtyMax = max($roleQtyMax, (float) $priced['qty_sum']);
                $offerQtyParts[$slot] = $priced['qty_sum'];
                foreach ($priced['qty_parts'] as $k => $q) {
                    $offerQtyParts[$k] = $q;
                }
                $parts[] = $meta['label'].': '.$priced['source'];
                if ($priced['isporuka'] !== null) {
                    $isporuka = $priced['isporuka'];
                }
            }
            if ($hasCena) {
                $source = implode(' + ', $parts);
                $qtyCovered = $roleQtyMax;
                if ($predmerQty !== null && abs($predmerQty) > 1e-12 && $ukupnoSum > 0) {
                    $cena = round($ukupnoSum / $predmerQty, 6);
                    $ukupno = round($ukupnoSum, 4);
                } else {
                    $cena = null;
                    $ukupno = round($ukupnoSum, 4);
                }
                $selectedBidId = $radIds[0] ?? ($matIds[0] ?? null);
            } else {
                $cena = $line->predmer_cena !== null ? (float) $line->predmer_cena : null;
                $ukupno = $this->multiplyOrFallback($kolicina, $cena, $ukupno);
            }
        } else {
            $ukupno = $this->multiplyOrFallback($kolicina, $cena, $ukupno);
        }

        $included = (bool) $line->in_predmer || $selectedBidId !== null;
        $naknadni = $line->isNaknadniRadovi();

        return [
            'line_id' => (int) $line->id,
            'sifra' => $line->sifra,
            'redni_broj' => $line->redni_broj,
            'opis' => $opis,
            'jm' => $jm,
            'kolicina' => $kolicina,
            'cena' => $cena,
            'ukupno' => $ukupno,
            'isporuka' => $isporuka,
            'source' => $source,
            'source_bid_id' => $selectedBidId,
            'source_bid_ids' => array_values(array_unique(array_merge($combinedIds, $radIds, $matIds))),
            'in_predmer' => (bool) $line->in_predmer,
            'included' => $included,
            'naknadni_radovi' => $naknadni,
            'oznaka' => $naknadni ? 'Naknadna pozicija' : '',
            'qty_covered' => $qtyCovered > 0 ? $qtyCovered : null,
            'offer_qty_parts' => $offerQtyParts,
            'fali_kolicina' => ! empty($coverage['fali_kolicina']),
            'qty_short_bid_ids' => is_array($coverage['qty_short_bid_ids'] ?? null) ? $coverage['qty_short_bid_ids'] : [],
        ];
    }

    /**
     * Σ (JC × kol) za listu bidova iste uloge.
     *
     * @param  list<int>  $bidIds
     * @return array{has: bool, cena: ?float, ukupno: ?float, qty_sum: float, qty_parts: array<string, float>, source: string, opis: ?string, isporuka: ?string}
     */
    private function sumSlotPrices(
        OfferComparisonLine $line,
        Collection $bids,
        array $bidIds,
        ?float $predmerQty,
        string $role
    ): array {
        $ukupnoSum = 0.0;
        $qtySum = 0.0;
        $parts = [];
        $qtyParts = [];
        $has = false;
        $opis = null;
        $isporuka = null;
        foreach ($bidIds as $bidId) {
            $bidId = (int) $bidId;
            if ($bidId <= 0) {
                continue;
            }
            $v = $line->valueForBid($bidId);
            $izmena = $this->izmenaUnitPrice($line, $bidId);
            if ($izmena === null && (! $v || $this->isMissing($v) || $v->cena === null)) {
                continue;
            }
            $unit = $izmena ?? (float) $v->cena;
            $qty = $this->pricingQty($line, $bidId, $predmerQty, $v);
            if ($qty === null) {
                continue;
            }
            $has = true;
            $ukupnoSum += $unit * $qty;
            $qtySum += $qty;
            $qtyParts[$role.':'.$bidId] = $qty;
            $bid = $bids->firstWhere('id', $bidId);
            $parts[] = $bid ? $bid->displayLabel() : ('Ponuda #'.$bidId);
            if (! $line->in_predmer && $v && filled($v->opis)) {
                $opis = $v->opis;
            }
            $bidIsporuka = $v ? $this->trimOrNull($v->isporuka ?? null) : null;
            if ($bidIsporuka !== null) {
                $isporuka = $bidIsporuka;
            }
        }

        $cena = null;
        $ukupno = null;
        if ($has) {
            $ukupno = round($ukupnoSum, 4);
            if ($predmerQty !== null && abs($predmerQty) > 1e-12 && count($bidIds) > 1) {
                // Više ponuda u istoj ulozi: JC = ponder na predmer (za prikaz).
                $cena = round($ukupnoSum / $predmerQty, 6);
            } elseif ($qtySum > 1e-12) {
                $cena = round($ukupnoSum / $qtySum, 6);
            }
        }

        return [
            'has' => $has,
            'cena' => $cena,
            'ukupno' => $ukupno,
            'qty_sum' => $qtySum,
            'qty_parts' => $qtyParts,
            'source' => implode(' + ', $parts),
            'opis' => $opis,
            'isporuka' => $isporuka,
        ];
    }

    private function izmenaUnitPrice(OfferComparisonLine $line, int $bidId): ?float
    {
        if ($this->comparison === null || $bidId <= 0) {
            return null;
        }
        $picks = $this->comparison->meta['jc_izmena_pick'][(string) $line->id] ?? null;
        $picked = is_array($picks) && in_array($bidId, array_map('intval', $picks), true);
        if (! $picked) {
            $slots = OfferPriceSlots::forLine($this->comparison, $line);
            $picked = in_array($bidId, array_merge($slots['puna'], $slots['rad'], $slots['materijal']), true);
        }
        if (! $picked) {
            return null;
        }
        $note = $this->comparison->meta['cell_notes'][$line->match_key]['b:'.$bidId.':jc']['text'] ?? null;
        $fromNote = ManualCalcPrice::fromText(is_scalar($note) ? (string) $note : null);
        if ($fromNote !== null) {
            return $fromNote;
        }
        $amounts = $this->comparison->meta['jc_izmena_amount'][(string) $line->id] ?? null;
        if (is_array($amounts)) {
            foreach ($picks as $slot => $pickedBid) {
                if ((int) $pickedBid === $bidId && isset($amounts[$slot]) && is_numeric($amounts[$slot])) {
                    return (float) $amounts[$slot];
                }
            }
        }

        return LocalizedNumber::parse(is_scalar($note) ? (string) $note : null);
    }

    /**
     * Količina za obračun JC×kol: izmena/ponuda (kad ima comparison), inače predmer ili vrednost iz bida.
     */
    private function pricingQty(
        OfferComparisonLine $line,
        int $bidId,
        ?float $predmerQty,
        ?OfferComparisonLineValue $value
    ): ?float {
        if ($this->comparison !== null) {
            return OfferBidQuantity::forPricing($this->comparison, $line, $bidId, $predmerQty);
        }
        if ($line->in_predmer) {
            return $predmerQty;
        }
        if ($value && $value->kolicina !== null && $value->kolicina !== '') {
            return (float) $value->kolicina;
        }

        return $predmerQty;
    }

    private function bindValueColumns(OfferComparison $comparison): void
    {
        $choices = $comparison->meta['value_columns'] ?? [];
        $rows = $comparison->meta['excel_grid_rows'] ?? [];
        $this->valueColumns = is_array($choices) ? $choices : [];
        $this->gridRows = is_array($rows) ? $rows : [];
    }

    /**
     * @param  array<string, mixed>  $composed
     * @return array<string, mixed>
     */
    private function applyValueColumns(OfferComparisonLine $line, array $composed): array
    {
        $key = trim((string) ($line->source_file ?? '')).'||'.trim((string) ($line->source_sheet ?? ''));
        $choice = $this->valueColumns[$key] ?? null;
        if (! is_array($choice) || $choice === []) {
            return $composed;
        }
        $cells = $this->gridRows[(string) $line->match_key]['cells'] ?? null;
        $cells = is_array($cells) ? array_values($cells) : null;
        $qtyIndex = $choice['kolicina'] ?? null;
        $qtyNote = '';
        if ($qtyIndex !== null && $qtyIndex !== '' && $this->comparison !== null) {
            $qtyNote = trim((string) ($this->comparison->meta['cell_notes'][(string) $line->match_key]['g:'.(int) $qtyIndex]['text'] ?? ''));
        }
        // Izmena količine / predmer_kolicina imaju prednost; grid zadržava original.
        if ($qtyNote === '') {
            $qty = $this->cellAmount($cells, $qtyIndex);
            if ($qty !== null && ($line->predmer_kolicina === null || $line->predmer_kolicina === '')) {
                $composed['kolicina'] = $qty;
            }
        } elseif (($parsedNote = LocalizedNumber::parse($qtyNote)) !== null) {
            $composed['kolicina'] = $parsedNote;
        }
        $sheetCena = $this->cellAmount($cells, $choice['cena'] ?? null);
        if (empty($composed['source_bid_id']) && $sheetCena !== null) {
            $composed['cena'] = $sheetCena;
        }
        $kolicina = $composed['kolicina'] !== null && $composed['kolicina'] !== '' ? (float) $composed['kolicina'] : null;
        $cena = $composed['cena'] !== null && $composed['cena'] !== '' ? (float) $composed['cena'] : null;
        if ($kolicina !== null && $cena !== null) {
            $composed['ukupno'] = round($kolicina * $cena, 4);
        }

        return $composed;
    }

    private function cellAmount(?array $cells, mixed $index): ?float
    {
        if ($cells === null || $index === null || $index === '' || ! array_key_exists((int) $index, $cells)) {
            return null;
        }
        $raw = $cells[(int) $index];
        if (is_int($raw) || is_float($raw)) {
            return (float) $raw;
        }
        $s = str_replace([' ', "\xc2\xa0"], '', trim((string) $raw));
        if ($s === '') {
            return null;
        }
        $comma = strrpos($s, ',');
        $dot = strrpos($s, '.');
        if ($comma !== false && $dot !== false) {
            if ($comma > $dot) {
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            } else {
                $s = str_replace(',', '', $s);
            }
        } else {
            $s = str_replace(',', '.', $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }

    private function isMissing(OfferComparisonLineValue $v): bool
    {
        return $v->status === OfferComparisonLineValue::STATUS_MISSING;
    }

    private function multiplyOrFallback(?float $qty, ?float $cena, ?float $fallback): ?float
    {
        if ($qty !== null && $cena !== null) {
            return round($qty * $cena, 4);
        }

        return $fallback;
    }

    private function trimOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trim = trim($value);

        return $trim !== '' ? $trim : null;
    }
}
