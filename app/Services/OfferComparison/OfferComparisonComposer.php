<?php

namespace App\Services\OfferComparison;

use App\Models\OfferComparison;
use App\Models\OfferComparisonLine;
use App\Models\OfferComparisonLineValue;
use App\Support\LocalizedNumber;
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
        $coverage = $line->priceCoverage($bids);
        $selectedBidId = $coverage['combined'];
        $source = 'Predmer investitora';
        $cena = $line->predmer_cena !== null ? (float) $line->predmer_cena : null;
        $kolicina = $line->in_predmer && $line->predmer_kolicina !== null
            ? (float) $line->predmer_kolicina
            : null;
        $ukupno = $line->predmer_ukupno !== null ? (float) $line->predmer_ukupno : null;
        $isporuka = $this->trimOrNull($line->predmer_isporuka ?? null);
        $opis = $line->opis;
        $jm = $line->jm;

        if ($selectedBidId) {
            $v = $line->valueForBid($selectedBidId);
            if ($v && ! $this->isMissing($v)) {
                $bid = $bids->firstWhere('id', $selectedBidId);
                $source = $bid ? $bid->displayLabel() : ('Ponuda #'.$selectedBidId);
                $izmena = $this->izmenaUnitPrice($line, $selectedBidId);
                $cena = $izmena ?? ($v->cena !== null ? (float) $v->cena : null);
                if (! $line->in_predmer) {
                    $kolicina = $v->kolicina !== null ? (float) $v->kolicina : $kolicina;
                    if (filled($v->opis)) {
                        $opis = $v->opis;
                    }
                }
                $bidIsporuka = $this->trimOrNull($v->isporuka ?? null);
                if ($bidIsporuka !== null) {
                    $isporuka = $bidIsporuka;
                }
                $ukupno = $this->multiplyOrFallback(
                    $kolicina,
                    $cena,
                    $izmena !== null ? null : ($v->ukupno !== null ? (float) $v->ukupno : null)
                );
            } else {
                $izmena = $this->izmenaUnitPrice($line, $selectedBidId);
                if ($izmena !== null) {
                    $bid = $bids->firstWhere('id', $selectedBidId);
                    $source = $bid ? $bid->displayLabel() : ('Ponuda #'.$selectedBidId);
                    $cena = $izmena;
                    $ukupno = $this->multiplyOrFallback($kolicina, $cena, null);
                } else {
                    $selectedBidId = null;
                    $ukupno = $this->multiplyOrFallback($kolicina, $cena, $ukupno);
                }
            }
        } elseif ($coverage['rad'] || $coverage['materijal']) {
            $parts = [];
            $cena = 0.0;
            $hasCena = false;
            foreach (['rad' => 'Izvođenje', 'materijal' => 'Materijal'] as $slot => $label) {
                $slotId = $coverage[$slot];
                if (! $slotId) {
                    continue;
                }
                $v = $line->valueForBid($slotId);
                $izmena = $this->izmenaUnitPrice($line, (int) $slotId);
                if ($izmena === null && (! $v || $this->isMissing($v) || $v->cena === null)) {
                    continue;
                }
                $hasCena = true;
                $cena += $izmena ?? (float) $v->cena;
                $bid = $bids->firstWhere('id', $slotId);
                $parts[] = $label.': '.($bid ? $bid->displayLabel() : ('Ponuda #'.$slotId));
                $bidIsporuka = $v ? $this->trimOrNull($v->isporuka ?? null) : null;
                if ($bidIsporuka !== null) {
                    $isporuka = $bidIsporuka;
                }
            }
            if ($hasCena) {
                $source = implode(' + ', $parts);
                $ukupno = $this->multiplyOrFallback($kolicina, $cena, null);
                $selectedBidId = $coverage['rad'] ?: $coverage['materijal'];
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
            'in_predmer' => (bool) $line->in_predmer,
            'included' => $included,
            'naknadni_radovi' => $naknadni,
            'oznaka' => $naknadni ? 'Naknadna pozicija' : '',
        ];
    }

    private function izmenaUnitPrice(OfferComparisonLine $line, int $bidId): ?float
    {
        if ($this->comparison === null || $bidId <= 0) {
            return null;
        }
        $picks = $this->comparison->meta['jc_izmena_pick'][(string) $line->id] ?? null;
        if (! is_array($picks) || ! in_array($bidId, array_map('intval', $picks), true)) {
            return null;
        }
        $amounts = $this->comparison->meta['jc_izmena_amount'][(string) $line->id] ?? null;
        if (is_array($amounts)) {
            foreach ($picks as $slot => $pickedBid) {
                if ((int) $pickedBid === $bidId && isset($amounts[$slot]) && is_numeric($amounts[$slot])) {
                    return (float) $amounts[$slot];
                }
            }
        }
        $note = $this->comparison->meta['cell_notes'][$line->match_key]['b:'.$bidId.':jc']['text'] ?? null;

        return LocalizedNumber::parse($note);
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
