<?php

namespace App\Services\OfferComparison;

use App\Models\OfferComparison;
use App\Models\OfferComparisonLine;
use App\Models\OfferComparisonLineValue;
use App\Services\Tender\TenderDokumentacijaPositionComparer;
use App\Support\PredmerPositionKey;
use Illuminate\Support\Collection;

/**
 * Prikaz poređenja ponuda: uparivanje po opisu, crveni diff, nove pozicije, Δ cena / isporuka.
 * Računa se pri prikazu da i starija poređenja dobiju oznake bez ponovnog run-a.
 */
class OfferComparisonDiffPresenter
{
    private const QTY_TOL = 0.0001;

    private const PRICE_TOL_ABS = 0.01;

    private const PRICE_TOL_REL = 0.005;

    public function __construct(
        private readonly TenderDokumentacijaPositionComparer $comparer,
    ) {}

    /**
     * @return array{counts: array<string, int>, rows: list<array<string, mixed>>}
     */
    public function present(OfferComparison $comparison): array
    {
        $bids = $comparison->bids;
        $gridRows = is_array($comparison->meta['excel_grid_rows'] ?? null) ? $comparison->meta['excel_grid_rows'] : [];
        $excelGrids = is_array($comparison->meta['excel_grids'] ?? null) ? $comparison->meta['excel_grids'] : [];
        $rows = [];
        foreach ($comparison->lines as $line) {
            $gridKey = \App\Models\OfferComparisonSheetBlob::packKey(
                (string) ($line->source_file ?? ''),
                (string) ($line->source_sheet ?? '')
            );
            $gridHeaders = is_array($excelGrids[$gridKey]['headers'] ?? null)
                ? array_values($excelGrids[$gridKey]['headers'])
                : [];
            $rows[] = $this->presentLine(
                $line,
                $bids,
                $gridRows[(string) $line->match_key] ?? null,
                $comparison->sheetIsMaterialOnly($line->source_file, $line->source_sheet),
                $comparison->sheetExcludedFromObrada($line->source_file, $line->source_sheet),
                $gridHeaders,
                $comparison
            );
        }

        usort($rows, function ($x, $y) {
            $rx = $x['excel_row'] ?? null;
            $ry = $y['excel_row'] ?? null;
            if ($rx !== null && $ry !== null) {
                $file = strcmp((string) ($x['source_file'] ?? ''), (string) ($y['source_file'] ?? ''));
                if ($file !== 0) {
                    return $file;
                }
                $sheet = strcmp((string) ($x['source_sheet'] ?? ''), (string) ($y['source_sheet'] ?? ''));
                if ($sheet !== 0) {
                    return $sheet;
                }

                $rowCmp = ((int) $rx) <=> ((int) $ry);
                if ($rowCmp !== 0) {
                    return $rowCmp;
                }
                $sortCmp = ((int) ($x['sort_order'] ?? 0)) <=> ((int) ($y['sort_order'] ?? 0));
                if ($sortCmp !== 0) {
                    return $sortCmp;
                }

                return ((int) ($x['line_id'] ?? 0)) <=> ((int) ($y['line_id'] ?? 0));
            }
            return ((int) ($x['sort_order'] ?? 0)) <=> ((int) ($y['sort_order'] ?? 0));
        });

        // Na otvaranju/osvežavanju: samo keš sa poslednjeg refreshFormulas (izbor/pečat).
        // Bez PhpSpreadsheet ovde — ponovni preračun ide tek kad se cene promene.
        $formulaCache = is_array($comparison->meta['excel_formula_value_cache'] ?? null)
            ? $comparison->meta['excel_formula_value_cache']
            : [];
        $linkedFormulas = is_array($formulaCache['by_match_key'] ?? null) ? $formulaCache['by_match_key'] : [];
        $sheetFormulaValues = is_array($formulaCache['by_sheet'] ?? null) ? $formulaCache['by_sheet'] : [];
        foreach ($rows as $index => $row) {
            $key = (string) ($row['match_key'] ?? '');
            $rows[$index]['grid_formula_values'] = is_array($linkedFormulas[$key] ?? null)
                ? $linkedFormulas[$key]
                : [];
        }

        $missingMaterijalCount = 0;
        foreach ($rows as $row) {
            if (! empty($row['fali_materijal']) || ! empty($row['fali_izvodjenje']) || ! empty($row['fali_kolicina'])) {
                $missingMaterijalCount++;
            }
        }

        $counts = $this->countRows($rows);
        $counts['fali_materijal'] = $missingMaterijalCount;

        return [
            'counts' => $counts,
            'rows' => $rows,
            'missing_materijal_count' => $missingMaterijalCount,
            'formula_errors' => is_array($formulaCache['errors'] ?? null) ? $formulaCache['errors'] : [],
            'formula_sheet_values' => $sheetFormulaValues,
        ];
    }

    /**
     * @param  Collection<int, \App\Models\OfferComparisonBid>  $bids
     * @return array<string, mixed>
     */
    public function presentLine(
        OfferComparisonLine $line,
        Collection $bids,
        ?array $gridRow = null,
        bool $materialOnlySheet = false,
        bool $excludedFromObrada = false,
        array $gridHeaders = [],
        ?OfferComparison $comparison = null,
    ): array
    {
        $predmerIsporuka = $this->resolveIsporuka($line->predmer_isporuka ?? null, $line->opis);
        $bidCells = [];
        $opisChanged = false;
        $cenaDiff = false;
        $isporukaDiff = false;
        $qtyDiff = false;
        $anyMissing = false;
        $anyAdded = ! $line->in_predmer;

        foreach ($bids as $bid) {
            $v = $line->valueForBid((int) $bid->id);
            $cell = $this->presentBidCell($line, $v, $predmerIsporuka);
            $bidCells[(int) $bid->id] = $cell;
            $opisChanged = $opisChanged || $cell['opis_changed'];
            $cenaDiff = $cenaDiff || $cell['cena_diff'];
            $isporukaDiff = $isporukaDiff || $cell['isporuka_diff'];
            $qtyDiff = $qtyDiff || $cell['qty_diff'];
            $anyMissing = $anyMissing || $cell['missing'];
            $anyAdded = $anyAdded || $cell['added'];
        }

        $uniqueA = $line->in_predmer && $anyMissing;
        $uniqueB = $anyAdded || ! $line->in_predmer;
        $kind = $this->lineKind($uniqueB, $uniqueA, $opisChanged, $cenaDiff, $isporukaDiff, $qtyDiff);
        $filters = [$kind];
        if ($uniqueB) {
            $filters[] = 'unique_b';
        }
        if ($uniqueA) {
            $filters[] = 'unique_a';
        }
        if ($opisChanged) {
            $filters[] = 'opis';
        }
        if ($cenaDiff) {
            $filters[] = 'cena';
        }
        if ($isporukaDiff) {
            $filters[] = 'isporuka';
        }
        if ($qtyDiff) {
            $filters[] = 'qty';
        }

        $opisHtml = $uniqueB && ! $line->in_predmer
            ? '<span class="text-success fw-semibold">'.e((string) ($line->opis ?: '—')).'</span>'
            : e((string) ($line->opis ?: '—'));

        $coverage = $line->priceCoverage($bids, $materialOnlySheet, $comparison);
        $selectedBidId = $coverage['combined'];
        $vanBroja = $excludedFromObrada || ! $line->isObradaPosition();
        $faliMaterijal = $vanBroja ? false : $coverage['fali_materijal'];
        $faliIzvodjenje = $vanBroja ? false : $coverage['fali_izvodjenje'];
        $faliKolicina = $vanBroja ? false : ! empty($coverage['fali_kolicina']);
        if ($faliMaterijal || $faliIzvodjenje || $faliKolicina) {
            $filters[] = 'fali_materijal';
        }

        $naknadniRadovi = $line->isNaknadniRadovi();
        if ($naknadniRadovi) {
            $filters[] = 'naknadni';
        }

        return [
            'kind' => $kind,
            'label' => match ($kind) {
                'unique_b' => 'Nova pozicija',
                'unique_a' => 'Samo u predmeru',
                'opis_changed' => 'Izmenjen opis',
                'cena_diff' => 'Razlika u ceni',
                'isporuka_diff' => 'Razlika u isporuci',
                'qty_diff' => 'Razlika u količini',
                default => 'Poklapa se',
            },
            'filters' => array_values(array_unique($filters)),
            'unique_a' => $uniqueA,
            'unique_b' => $uniqueB,
            'opis_changed' => $opisChanged,
            'cena_diff' => $cenaDiff,
            'isporuka_diff' => $isporukaDiff,
            'qty_diff' => $qtyDiff,
            'line_id' => (int) $line->id,
            'sort_order' => (int) $line->sort_order,
            'match_key' => (string) $line->match_key,
            'selected_bid_id' => $selectedBidId,
            'selected_rad_bid_id' => $coverage['rad'],
            'selected_materijal_bid_id' => $coverage['materijal'],
            'selected_bid_ids' => $coverage['combined_ids'] ?? ($selectedBidId ? [$selectedBidId] : []),
            'selected_rad_bid_ids' => $coverage['rad_ids'] ?? (! empty($coverage['rad']) ? [(int) $coverage['rad']] : []),
            'selected_materijal_bid_ids' => $coverage['materijal_ids'] ?? (! empty($coverage['materijal']) ? [(int) $coverage['materijal']] : []),
            'fali_materijal' => $faliMaterijal,
            'fali_izvodjenje' => $faliIzvodjenje,
            'fali_kolicina' => $faliKolicina,
            'qty_short_bid_ids' => is_array($coverage['qty_short_bid_ids'] ?? null) ? $coverage['qty_short_bid_ids'] : [],
            'van_obrade' => $excludedFromObrada,
            'nije_pozicija' => ! $line->isObradaPosition(),
            'naknadni_radovi' => $naknadniRadovi,
            'sifra' => $line->sifra,
            'redni_broj' => $line->redni_broj,
            'jm' => $line->jm,
            'in_predmer' => $line->in_predmer,
            'opis_html' => $opisHtml,
            'predmer_kolicina' => $line->predmer_kolicina,
            'predmer_cena' => $line->predmer_cena,
            'predmer_ukupno' => $line->predmer_ukupno,
            'predmer_isporuka' => $predmerIsporuka,
            'source_sheet' => $line->source_sheet ?? null,
            'source_file' => $line->source_file ?? null,
            'excel_row' => is_array($gridRow) ? ($gridRow['row'] ?? null) : null,
            'grid_section' => is_array($gridRow) && ($gridRow['section'] ?? '') === 'recap' ? 'recap' : 'predmer',
            'grid_layout' => is_array($gridRow) && ($gridRow['layout'] ?? '') === 'exception' ? 'exception' : 'position',
            'layout_cells' => is_array($gridRow) && is_array($gridRow['layout_cells'] ?? null) ? array_values($gridRow['layout_cells']) : [],
            'row_height_px' => is_array($gridRow) && isset($gridRow['height_px']) ? (int) $gridRow['height_px'] : null,
            'grid_cells' => is_array($gridRow) && is_array($gridRow['cells'] ?? null) ? array_values($gridRow['cells']) : null,
            'grid_headers' => array_values($gridHeaders),
            'grid_formulas' => is_array($gridRow) && is_array($gridRow['formulas'] ?? null) ? array_values($gridRow['formulas']) : [],
            'grid_images' => is_array($gridRow) && is_array($gridRow['images'] ?? null) ? $gridRow['images'] : [],
            'bids' => $bidCells,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function classifyPair(
        ?string $opisA,
        ?string $opisB,
        ?float $cenaA,
        ?float $cenaB,
        ?float $ukupnoA,
        ?float $ukupnoB,
        ?float $qtyA,
        ?float $qtyB,
        ?string $isporukaA,
        ?string $isporukaB,
        string $status = OfferComparisonLineValue::STATUS_OK,
        bool $inPredmer = true,
    ): array {
        if ($status === OfferComparisonLineValue::STATUS_MISSING) {
            return [
                'missing' => true,
                'added' => false,
                'opis_changed' => false,
                'cena_diff' => false,
                'qty_diff' => false,
                'isporuka_diff' => false,
                'opis_html' => '—',
            ];
        }
        if (! $inPredmer || $status === OfferComparisonLineValue::STATUS_ADDED) {
            return [
                'missing' => false,
                'added' => true,
                'opis_changed' => false,
                'cena_diff' => false,
                'qty_diff' => false,
                'isporuka_diff' => false,
                'opis_html' => '<span class="text-success fw-semibold">'.e((string) ($opisB ?: '—')).'</span>',
            ];
        }

        $opisSame = PredmerPositionKey::normalizeOpis($opisA) === PredmerPositionKey::normalizeOpis($opisB);
        $bidHasPrice = $cenaB !== null || $ukupnoB !== null;
        $cenaDiff = $bidHasPrice && (
            $this->numberDiffers($cenaA, $cenaB, self::PRICE_TOL_ABS, self::PRICE_TOL_REL)
            || $this->numberDiffers($ukupnoA, $ukupnoB, self::PRICE_TOL_ABS, self::PRICE_TOL_REL)
        );
        $qtyDiff = $this->numberDiffers($qtyA, $qtyB, self::QTY_TOL, self::QTY_TOL);
        $ispA = PredmerPositionKey::normalizeOpis($isporukaA) ?? '';
        $ispB = PredmerPositionKey::normalizeOpis($isporukaB) ?? '';
        $isporukaDiff = $ispA !== $ispB && ($ispA !== '' || $ispB !== '');

        return [
            'missing' => false,
            'added' => false,
            'opis_changed' => ! $opisSame,
            'cena_diff' => $cenaDiff,
            'qty_diff' => $qtyDiff,
            'isporuka_diff' => $isporukaDiff,
            'opis_html' => $opisSame
                ? e((string) ($opisB ?? $opisA ?? ''))
                : $this->comparer->opisDiffHtml($opisA, $opisB),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentBidCell(OfferComparisonLine $line, ?OfferComparisonLineValue $v, ?string $predmerIsporuka): array
    {
        if (! $v) {
            $flags = $this->classifyPair(
                $line->opis,
                null,
                $line->predmer_cena,
                null,
                $line->predmer_ukupno,
                null,
                $line->predmer_kolicina,
                null,
                $predmerIsporuka,
                null,
                OfferComparisonLineValue::STATUS_MISSING,
                $line->in_predmer,
            );

            return $this->cellFromFlags($flags, null, $predmerIsporuka, OfferComparisonLineValue::STATUS_MISSING);
        }

        $bidIsporuka = $this->resolveIsporuka($v->isporuka ?? null, $v->opis);
        $status = (string) $v->status;
        $flags = $this->classifyPair(
            $line->opis,
            $v->opis,
            $line->predmer_cena,
            $v->cena,
            $line->predmer_ukupno,
            $v->ukupno,
            $line->predmer_kolicina,
            $v->kolicina,
            $predmerIsporuka,
            $bidIsporuka,
            $status,
            $line->in_predmer,
        );

        return $this->cellFromFlags($flags, $v, $bidIsporuka, $status);
    }

    /**
     * @param  array<string, mixed>  $flags
     * @return array<string, mixed>
     */
    private function cellFromFlags(array $flags, ?OfferComparisonLineValue $v, ?string $isporuka, string $status): array
    {
        $css = match (true) {
            $flags['added'] => 'oc-cell-added',
            $flags['missing'] => 'oc-cell-missing',
            $flags['opis_changed'] => 'oc-cell-opis',
            $flags['cena_diff'] || $flags['isporuka_diff'] || $flags['qty_diff'] => 'oc-cell-changed',
            default => 'oc-cell-ok',
        };

        return [
            'status' => $status,
            'css' => $css,
            'kolicina' => $v?->kolicina,
            'cena' => $v?->cena,
            'ukupno' => $v?->ukupno,
            'isporuka' => $isporuka,
            'opis_html' => $flags['opis_html'],
            'opis_changed' => $flags['opis_changed'],
            'cena_diff' => $flags['cena_diff'],
            'qty_diff' => $flags['qty_diff'],
            'isporuka_diff' => $flags['isporuka_diff'],
            'missing' => $flags['missing'],
            'added' => $flags['added'],
            'excel_headers' => $v?->excel_headers ?? [],
            'excel_cells' => $v?->excel_cells ?? [],
        ];
    }

    private function resolveIsporuka(mixed $stored, ?string $opis): ?string
    {
        $stored = is_string($stored) ? trim($stored) : '';
        if ($stored !== '') {
            return $stored;
        }

        return $this->comparer->pickIsporuka([], (string) $opis);
    }

    private function lineKind(
        bool $uniqueB,
        bool $uniqueA,
        bool $opisChanged,
        bool $cenaDiff,
        bool $isporukaDiff,
        bool $qtyDiff,
    ): string {
        if ($uniqueB) {
            return 'unique_b';
        }
        if ($uniqueA && ! $opisChanged && ! $cenaDiff && ! $isporukaDiff) {
            return 'unique_a';
        }
        if ($opisChanged) {
            return 'opis_changed';
        }
        if ($cenaDiff) {
            return 'cena_diff';
        }
        if ($isporukaDiff) {
            return 'isporuka_diff';
        }
        if ($qtyDiff) {
            return 'qty_diff';
        }
        if ($uniqueA) {
            return 'unique_a';
        }

        return 'ok';
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function countRows(array $rows): array
    {
        $c = [
            'total' => count($rows),
            'ok' => 0,
            'unique_a' => 0,
            'unique_b' => 0,
            'opis_changed' => 0,
            'cena_diff' => 0,
            'isporuka_diff' => 0,
            'qty_diff' => 0,
        ];
        foreach ($rows as $row) {
            if (($row['kind'] ?? '') === 'ok') {
                $c['ok']++;
            }
            if (! empty($row['unique_a'])) {
                $c['unique_a']++;
            }
            if (! empty($row['unique_b'])) {
                $c['unique_b']++;
            }
            if (! empty($row['opis_changed'])) {
                $c['opis_changed']++;
            }
            if (! empty($row['cena_diff'])) {
                $c['cena_diff']++;
            }
            if (! empty($row['isporuka_diff'])) {
                $c['isporuka_diff']++;
            }
            if (! empty($row['qty_diff'])) {
                $c['qty_diff']++;
            }
        }

        return $c;
    }

    private function numberDiffers(?float $a, ?float $b, float $absTol, float $relTol): bool
    {
        if ($a === null && $b === null) {
            return false;
        }
        if ($a === null || $b === null) {
            return true;
        }
        $d = abs($a - $b);
        if ($d <= $absTol) {
            return false;
        }
        $base = max(abs($a), abs($b), 1e-9);

        return ($d / $base) > $relTol;
    }
}
