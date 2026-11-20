<?php

namespace App\Support;

use App\Models\OfferComparison;
use App\Models\OfferComparisonLine;
use App\Models\Project;
use App\Models\Tender;
use App\Services\OfferComparison\OfferComparisonComposer;
use PhpOffice\PhpSpreadsheet\Calculation\Calculation;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\DefinedName;
use PhpOffice\PhpSpreadsheet\ReferenceHelper;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Posle izmene cene ili pečata prolazi formule na sheetu predmera i na rekapitulaciji.
 * Ulazne cene su nove, ostale ćelije sa formulom dobijaju izračunat broj.
 */
class ExcelRecapFormulaLinker
{
    /** @var array<string, string> */
    private array $titleMap = [];

    /** @var list<string> */
    private array $errors = [];

    /** @var array<string, array<int, array<int, string>>> */
    private array $sheetFormulaValues = [];

    /** @var array<string, array<string, float>> */
    private array $cachedFormulaNumbers = [];

    /** @var array<string, array<string, float>> */
    private array $visibleCellNumbers = [];

    /** @var array<string, Worksheet> */
    private array $calcSheets = [];

    /** @var list<array{sheet?: string, addr?: string}> */
    private array $formulaOrigins = [];

    private string $formulaSheet = '';

    /** @var array<string, string> sheetKey => title, rekap sheetovi koje ovaj prolaz sme da računa */
    private array $formulaScopeSheets = [];

    private string $writingSheet = '';

    private bool $gridMode = false;

    /** @var array<int, array{cena: float, ukupno: float|null}>|null */
    private ?array $chosenPriceCache = null;

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<string>>
     */
    public function values(OfferComparison $comparison, array $rows): array
    {
        $this->errors = [];
        $this->sheetFormulaValues = [];
        $this->cachedFormulaNumbers = [];
        $this->visibleCellNumbers = [];
        $this->calcSheets = [];
        $this->formulaScopeSheets = [];
        $this->chosenPriceCache = null;
        $this->gridMode = $this->hasFormulaGrid($comparison);
        // Price picks live on predmer lines; a recap-only view still needs those overlays
        // so SUM formulas on rekapitulacija see the selected unit prices.
        if ($this->gridMode) {
            $rows = $this->allGridRows($comparison, $rows);
        }
        $prepared = $this->prepare($comparison, $rows);
        if ($prepared === [] && ! $this->gridMode) {
            return [];
        }
        if ($this->gridMode) {
            return $this->calculateFromGrids($comparison, $prepared);
        }

        return $this->calculate($prepared);
    }

    /**
     * Merge every comparison line that has a stored excel grid row into $rows.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function allGridRows(OfferComparison $comparison, array $rows): array
    {
        $gridRows = is_array($comparison->meta['excel_grid_rows'] ?? null) ? $comparison->meta['excel_grid_rows'] : [];
        $byKey = [];
        foreach ($rows as $row) {
            $key = (string) ($row['match_key'] ?? '');
            if ($key !== '') {
                $byKey[$key] = $row;
            }
        }
        // Query all lines (ignore sheet-filtered relation on the show page).
        $lines = $comparison->lines()->get([
            'id', 'match_key', 'source_sheet', 'source_file',
            'selected_bid_id', 'selected_rad_bid_id', 'selected_materijal_bid_id',
        ]);
        foreach ($lines as $line) {
            $key = (string) $line->match_key;
            if ($key === '' || isset($byKey[$key])) {
                continue;
            }
            $grid = $gridRows[$key] ?? null;
            if (! is_array($grid)) {
                continue;
            }
            $byKey[$key] = [
                'match_key' => $key,
                'line_id' => (int) $line->id,
                'source_sheet' => (string) ($line->source_sheet ?? ''),
                'source_file' => (string) ($line->source_file ?? ''),
                'excel_row' => (int) ($grid['row'] ?? 0),
                'grid_cells' => is_array($grid['cells'] ?? null) ? array_values($grid['cells']) : [],
                'grid_formulas' => is_array($grid['formulas'] ?? null) ? array_values($grid['formulas']) : [],
            ];
        }

        return array_values($byKey);
    }

    /**
     * Izmena ćelije postaje vrednost te Excel adrese. Formula u toj ćeliji se sklanja.
     */
    public function storeCellValue(
        OfferComparison $comparison,
        string $matchKey,
        int $columnIndex,
        string $text,
        bool $keepOriginalDisplay = false
    ): bool {
        // Svež meta: inače stari cell_notes iz ovog requesta pregaze noviju izmenu količine.
        $comparison->refresh();
        $blobStore = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class);
        if (empty($comparison->meta['excel_formula_grids']) && empty($comparison->meta['excel_grid_rows'])) {
            $blobStore->hydrateAll($comparison);
        }
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $grids = is_array($meta['excel_formula_grids'] ?? null) ? $meta['excel_formula_grids'] : [];
        $lines = is_array($meta['excel_grid_rows'] ?? null) ? $meta['excel_grid_rows'] : [];
        $lineGrid = is_array($lines[$matchKey] ?? null) ? $lines[$matchKey] : null;
        $line = $comparison->lines->firstWhere('match_key', $matchKey)
            ?? $comparison->lines()->where('match_key', $matchKey)->first();
        if (! $line instanceof OfferComparisonLine || $grids === []) {
            return false;
        }
        $excelRow = (int) (is_array($lineGrid) ? ($lineGrid['row'] ?? 0) : 0);
        if ($excelRow < 1) {
            return false;
        }
        $key = trim((string) $line->source_file).'||'.trim((string) $line->source_sheet);
        $grid = is_array($grids[$key] ?? null) ? $grids[$key] : null;
        if ($grid === null) {
            $sheetTitle = $this->sheetTitle((string) $line->source_sheet);
            foreach ($grids as $gridKey => $candidate) {
                if (! is_array($candidate)) {
                    continue;
                }
                if ($this->sheetTitle((string) ($candidate['sheet'] ?? '')) === $sheetTitle) {
                    $key = (string) $gridKey;
                    $grid = $candidate;
                    break;
                }
            }
        }
        if (! is_array($grid)) {
            return false;
        }
        try {
            $coord = Coordinate::stringFromColumnIndex($columnIndex + 1).$excelRow;
        } catch (\Throwable) {
            return false;
        }
        $cells = is_array($grid['cells'] ?? null) ? $grid['cells'] : [];
        $current = is_array($cells[$coord] ?? null) ? $cells[$coord] : ['i' => $columnIndex, 'r' => $excelRow];
        $text = trim($text);
        $roles = $this->columnRoles($comparison, (string) $line->source_file, (string) $line->source_sheet);
        $role = $roles[$columnIndex] ?? 'value';
        if ($text === '') {
            if (isset($current['fo']) && is_string($current['fo']) && str_starts_with($current['fo'], '=')) {
                $current['f'] = $current['fo'];
                unset($current['v'], $current['ty']);
            } else {
                unset($current['f'], $current['v'], $current['ty'], $current['t']);
            }
        } else {
            if (! isset($current['fo']) && isset($current['f']) && is_string($current['f']) && str_starts_with($current['f'], '=')) {
                $current['fo'] = $current['f'];
            }
            unset($current['f']);
            $parsed = $role === 'sifra' ? null : ManualCalcPrice::fromText($text);
            $numericCols = $this->numericColumns($this->formulasByRow($grids));
            $sheetTitle = $this->sheetTitle((string) $line->source_sheet);
            $formulaNumber = isset($numericCols[$sheetTitle][$columnIndex]);
            $number = ($parsed !== null && ($role === 'number' || $formulaNumber || ! PredmerSifra::isCellCode($text))) ? $parsed : null;
            if ($number !== null) {
                $current['ty'] = 'n';
                $current['v'] = $number;
            } else {
                $current['ty'] = 's';
                $current['v'] = $text;
            }
            $current['t'] = $text;
            $current['i'] = $columnIndex;
            $current['r'] = $excelRow;
        }
        $cells[$coord] = $current;
        $grid['cells'] = $cells;
        $grids[$key] = $grid;
        $meta['excel_formula_grids'] = $grids;
        // JM/količina izmena: formula grid za obračun/štampu, original ostaje u excel_grid_rows (prikaz).
        if (! $keepOriginalDisplay && is_array($lineGrid)) {
            $rowCells = is_array($lineGrid['cells'] ?? null) ? array_values($lineGrid['cells']) : [];
            $rowRaw = is_array($lineGrid['raw'] ?? null) ? array_values($lineGrid['raw']) : [];
            $rowFormulas = is_array($lineGrid['formulas'] ?? null) ? array_values($lineGrid['formulas']) : [];
            if (array_key_exists($columnIndex, $rowCells) || $text !== '') {
                $rowCells[$columnIndex] = $text;
            }
            if ($text === '') {
                $rowRaw[$columnIndex] = null;
            } elseif (($current['ty'] ?? '') === 'n') {
                $rowRaw[$columnIndex] = $current['v'];
            } else {
                $rowRaw[$columnIndex] = $text;
            }
            if (isset($current['f']) && is_string($current['f'])) {
                $rowFormulas[$columnIndex] = $current['f'];
            } elseif (array_key_exists($columnIndex, $rowFormulas)) {
                $rowFormulas[$columnIndex] = '';
            }
            $lineGrid['cells'] = $rowCells;
            $lineGrid['raw'] = $rowRaw;
            $lineGrid['formulas'] = $rowFormulas;
            $lines[$matchKey] = $lineGrid;
            $meta['excel_grid_rows'] = $lines;
        }
        $blobStore->writeMeta($comparison, $meta);

        return true;
    }

    /**
     * @return list<string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @param  list<string>  $sheets  prazno = svi sheetovi; rekapitulacija ulazi uvek
     * @return list<array{line_id: int, index: int, formatted: string}>
     */
    /**
     * @return array<string, array<int, array<int, string>>>
     */
    public function sheetFormulaValues(): array
    {
        return $this->sheetFormulaValues;
    }

    public function responseCells(OfferComparison $comparison, array $sheets = []): array
    {
        $comparison->loadMissing('lines');
        app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class)->hydrateAll($comparison);
        $gridRows = is_array($comparison->meta['excel_grid_rows'] ?? null) ? $comparison->meta['excel_grid_rows'] : [];
        $rows = [];
        foreach ($comparison->lines as $line) {
            $grid = $gridRows[(string) $line->match_key] ?? null;
            if (! is_array($grid)) {
                continue;
            }
            $rows[] = [
                'match_key' => (string) $line->match_key,
                'line_id' => (int) $line->id,
                'source_sheet' => (string) ($line->source_sheet ?? ''),
                'source_file' => (string) ($line->source_file ?? ''),
                'excel_row' => (int) ($grid['row'] ?? 0),
                'grid_cells' => is_array($grid['cells'] ?? null) ? array_values($grid['cells']) : [],
                'grid_formulas' => is_array($grid['formulas'] ?? null) ? array_values($grid['formulas']) : [],
            ];
        }

        $calculated = $this->values($comparison, $rows);
        $this->persistFormulaValueCache($comparison, $calculated);
        $limit = [];
        foreach ($sheets as $sheet) {
            $title = $this->sheetTitle((string) $sheet);
            if ($title !== '') {
                $limit[$title] = true;
            }
        }
        $format = OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
        $lineIds = [];
        foreach ($rows as $row) {
            $lineIds[(string) ($row['match_key'] ?? '')] = (int) ($row['line_id'] ?? 0);
        }

        $out = [];
        foreach ($rows as $row) {
            $sheet = $this->sheetTitle((string) ($row['source_sheet'] ?? ''));
            $isRecap = $this->sheetIsRecap($comparison, $sheet);
            if ($limit !== [] && ! $isRecap && ! isset($limit[$sheet])) {
                continue;
            }
            $key = (string) ($row['match_key'] ?? '');
            $lineId = $lineIds[$key] ?? 0;
            if ($lineId <= 0) {
                continue;
            }
            $roles = $this->columnRoles($comparison, (string) ($row['source_file'] ?? ''), (string) ($row['source_sheet'] ?? ''));
            $priceColumns = $this->priceColumns($comparison, (string) ($row['source_file'] ?? ''), (string) ($row['source_sheet'] ?? ''));
            foreach ($calculated[$key] ?? [] as $index => $raw) {
                if (! is_numeric($raw)) {
                    continue;
                }
                if ($this->skipUnitPricePaint($priceColumns, (int) $index)) {
                    continue;
                }
                $role = $roles[(int) $index] ?? 'value';
                if ($role === 'sifra') {
                    continue;
                }
                $out[] = [
                    'line_id' => $lineId,
                    'index' => (int) $index,
                    'formatted' => OfferPriceFormat::format((float) $raw, $format),
                    'addr' => $this->columnAddress((int) $index, (int) ($row['excel_row'] ?? 0)),
                    'sheet' => $sheet,
                ];
            }
        }
        foreach ($this->sheetFormulaValues as $sheet => $byRow) {
            $isRecap = $this->sheetIsRecap($comparison, $sheet);
            if ($limit !== [] && ! $isRecap && ! isset($limit[$sheet])) {
                continue;
            }
            $priceColumns = $this->priceColumnsForSheet($comparison, $sheet);
            foreach ($byRow as $excelRow => $cols) {
                if (! is_array($cols)) {
                    continue;
                }
                foreach ($cols as $index => $raw) {
                    if (! is_numeric($raw)) {
                        continue;
                    }
                    if ($this->skipUnitPricePaint($priceColumns, (int) $index)) {
                        continue;
                    }
                    $out[] = [
                        'line_id' => 0,
                        'index' => (int) $index,
                        'formatted' => OfferPriceFormat::format((float) $raw, $format),
                        'addr' => $this->columnAddress((int) $index, (int) $excelRow),
                        'sheet' => $sheet,
                    ];
                }
            }
        }

        // Selected unit prices are overlays (not formula results). Include them so the
        // grid writes jedinična after pick, not only ukupno from SUM/product formulas.
        $chosen = $this->chosenPrices($comparison);
        if ($chosen !== []) {
            $pecat = is_array($comparison->meta['pecat_linije'] ?? null) ? $comparison->meta['pecat_linije'] : [];
            $izmena = is_array($comparison->meta['predmer_jc_izmena'] ?? null) ? $comparison->meta['predmer_jc_izmena'] : [];
            $linesById = $comparison->lines->keyBy(fn ($line) => (int) $line->id);
            foreach ($rows as $row) {
                $lineId = (int) ($row['line_id'] ?? 0);
                if ($lineId < 1) {
                    continue;
                }
                $sheet = $this->sheetTitle((string) ($row['source_sheet'] ?? ''));
                $isRecap = $this->sheetIsRecap($comparison, $sheet);
                if ($limit !== [] && ! $isRecap && ! isset($limit[$sheet])) {
                    continue;
                }
                $overlay = $this->priceOverlay(
                    $linesById->get($lineId),
                    is_array($pecat[(string) $lineId] ?? null) ? $pecat[(string) $lineId] : null,
                    is_array($izmena[(string) $lineId] ?? null) ? $izmena[(string) $lineId] : null,
                    $chosen[$lineId] ?? null
                );
                if (! is_array($overlay) || ! isset($overlay['cena']) || ! is_numeric($overlay['cena'])) {
                    continue;
                }
                $priceColumns = $this->priceColumns(
                    $comparison,
                    (string) ($row['source_file'] ?? ''),
                    (string) ($row['source_sheet'] ?? '')
                );
                if ($priceColumns['cena'] === null) {
                    continue;
                }
                $out[] = [
                    'line_id' => $lineId,
                    'index' => (int) $priceColumns['cena'],
                    'formatted' => OfferPriceFormat::format((float) $overlay['cena'], $format),
                    'addr' => $this->columnAddress((int) $priceColumns['cena'], (int) ($row['excel_row'] ?? 0)),
                    'sheet' => $sheet,
                    'selected_unit' => true,
                ];
            }
        }

        return $out;
    }

    /**
     * Keš za show: ne zovi PhpSpreadsheet ponovo dok se cene ne promene.
     *
     * @param  array<string, list<mixed>>  $calculated
     */
    private function persistFormulaValueCache(OfferComparison $comparison, array $calculated): void
    {
        $fresh = $comparison->fresh();
        if (! $fresh) {
            return;
        }
        $blobStore = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class);
        $blobStore->hydrateAll($fresh);
        $meta = is_array($fresh->meta) ? $fresh->meta : [];
        $byKey = $calculated;
        $bySheet = $this->sheetFormulaValues;
        // Prolaz jednog sheeta ne sme da obriše sačuvane formule ostalih sheetova.
        if ($this->formulaSheet !== '') {
            $previous = is_array($meta['excel_formula_value_cache'] ?? null) ? $meta['excel_formula_value_cache'] : [];
            $byKey = is_array($previous['by_match_key'] ?? null) ? $previous['by_match_key'] : [];
            $bySheet = is_array($previous['by_sheet'] ?? null) ? $previous['by_sheet'] : [];
            foreach ($calculated as $key => $values) {
                if (! is_array($values)) {
                    $byKey[$key] = $values;

                    continue;
                }
                $prior = is_array($byKey[$key] ?? null) ? $byKey[$key] : [];
                $byKey[$key] = array_replace($prior, $values);
            }
            foreach ($this->sheetFormulaValues as $sheet => $rows) {
                if (! is_array($rows)) {
                    continue;
                }
                foreach ($rows as $row => $cols) {
                    $prior = is_array($bySheet[$sheet][$row] ?? null) ? $bySheet[$sheet][$row] : [];
                    $bySheet[$sheet][$row] = is_array($cols) ? array_replace($prior, $cols) : $cols;
                }
            }
            $this->sheetFormulaValues = $bySheet;
        }
        $meta['excel_formula_value_cache'] = [
            'by_match_key' => $byKey,
            'by_sheet' => $bySheet,
            'errors' => $this->errors,
            'at' => now()->toIso8601String(),
        ];
        $blobStore->writeMeta($fresh, $meta);
        $comparison->meta = $fresh->meta;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function prepare(OfferComparison $comparison, array $rows): array
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $pecat = is_array($meta['pecat_linije'] ?? null) ? $meta['pecat_linije'] : [];
        $izborFi = is_array($meta['izbor_fi'] ?? null) ? $meta['izbor_fi'] : [];
        $izmena = is_array($meta['predmer_jc_izmena'] ?? null) ? $meta['predmer_jc_izmena'] : [];
        $chosen = $this->chosenPrices($comparison);
        $storedRows = is_array($meta['excel_grid_rows'] ?? null) ? $meta['excel_grid_rows'] : [];
        $columnRoles = [];
        $linesById = [];
        // Full line set — show page may have filtered $comparison->lines to one sheet.
        foreach ($comparison->lines()->get([
            'id', 'match_key', 'source_sheet', 'source_file',
            'selected_bid_id', 'selected_rad_bid_id', 'selected_materijal_bid_id',
            'predmer_kolicina', 'predmer_cena', 'predmer_ukupno',
        ]) as $line) {
            $linesById[(int) $line->id] = $line;
        }
        $prepared = [];
        $anyFormula = false;
        $cellNotes = is_array($meta['cell_notes'] ?? null) ? $meta['cell_notes'] : [];

        foreach ($rows as $row) {
            $sheet = $this->sheetTitle((string) ($row['source_sheet'] ?? ''));
            $excelRow = (int) ($row['excel_row'] ?? 0);
            $cells = is_array($row['grid_cells'] ?? null) ? array_values($row['grid_cells']) : [];
            if ($sheet === '' || $excelRow < 1 || $cells === []) {
                continue;
            }
            $formulas = is_array($row['grid_formulas'] ?? null) ? array_values($row['grid_formulas']) : [];
            foreach ($formulas as $formula) {
                if (is_string($formula) && str_starts_with(ltrim($formula), '=')) {
                    $anyFormula = true;
                    break;
                }
            }
            $file = (string) ($row['source_file'] ?? '');
            $sourceSheet = (string) ($row['source_sheet'] ?? '');
            $columnKey = trim($file).'||'.trim($sourceSheet);
            $columnRoles[$columnKey] ??= $this->columnRoles($comparison, $file, $sourceSheet);
            $columns = $this->priceColumns($comparison, $file, $sourceSheet);
            $matchKey = (string) ($row['match_key'] ?? '');
            $stored = is_array($storedRows[$matchKey] ?? null) ? $storedRows[$matchKey] : [];
            $lineId = (int) ($row['line_id'] ?? 0);
            $line = $linesById[$lineId] ?? null;
            $overlay = $this->priceOverlay(
                $line,
                is_array($pecat[(string) $lineId] ?? null) ? $pecat[(string) $lineId] : null,
                is_array($izmena[(string) $lineId] ?? null) ? $izmena[(string) $lineId] : null,
                $chosen[$lineId] ?? null
            );
            $rowNotes = is_array($cellNotes[$matchKey] ?? null) ? $cellNotes[$matchKey] : [];
            $kolicina = $this->quantityOverlay(
                $line,
                $rowNotes,
                $columns['kolicina']
            );
            $cena = is_array($overlay) && isset($overlay['cena']) && is_numeric($overlay['cena']) ? (float) $overlay['cena'] : null;
            $ukupno = is_array($overlay) && isset($overlay['ukupno']) && is_numeric($overlay['ukupno']) ? (float) $overlay['ukupno'] : null;
            // Uneta izmena izabrane ponude je broj koji formula čita, ne stari predmer.
            $directPredmer = is_array($izmena[(string) $lineId] ?? null)
                && isset($izmena[(string) $lineId]['cena'])
                && is_numeric($izmena[(string) $lineId]['cena']);
            if (! $directPredmer && $line instanceof OfferComparisonLine) {
                $notedUnit = $this->selectedOfferUnit($comparison, $line, $rowNotes);
                if ($notedUnit !== null) {
                    $factor = $this->lineMarginFactor($line, $pecat, $izborFi, $this->marginFactor($comparison)) ?? 1.0;
                    $cena = round($notedUnit * $factor, 4);
                    $ukupno = null;
                }
            }
            // Unos u ćeliju predmera važi i kad nijedna ponuda nije izabrana.
            if ($cena === null) {
                $fromPredmerCell = $this->amountFromNotes($rowNotes, $columns['cena'], ['p:cena']);
                if ($fromPredmerCell !== null) {
                    $cena = $fromPredmerCell;
                    $ukupno = null;
                }
            }
            // Ručna izmena ukupno (note) ima prednost nad starim overlayjem.
            $ukupnoNote = $this->amountFromNotes($rowNotes, $columns['ukupno'], ['p:ukupno']);
            if ($ukupnoNote !== null) {
                $ukupno = $ukupnoNote;
            }
            // Kao kod JC: nova količina / JC odmah ulazi u JC×kol proizvod (osim eksplicitne izmene ukupno).
            $inObrada = $directPredmer
                || $cena !== null
                || $ukupnoNote !== null
                || ($line instanceof OfferComparisonLine && ((int) ($line->selected_bid_id ?? 0) > 0
                    || (int) ($line->selected_rad_bid_id ?? 0) > 0
                    || (int) ($line->selected_materijal_bid_id ?? 0) > 0));
            if ($ukupnoNote === null && $cena !== null && $kolicina !== null) {
                $ukupno = round($cena * $kolicina, 4);
            } elseif ($inObrada && $ukupno === null && $line instanceof OfferComparisonLine
                && $line->predmer_ukupno !== null && $line->predmer_ukupno !== ''
                && abs((float) $line->predmer_ukupno) >= 0.0000001) {
                $ukupno = (float) $line->predmer_ukupno;
            } elseif (! $inObrada && $ukupno === null && $this->productUkupnoFormula($formulas, $columns['ukupno'])) {
                // Red van obračuna ne nosi stari uvezeni ukupno u SUM.
                $ukupno = 0.0;
            }
            $prepared[] = [
                'match_key' => $matchKey,
                'sheet' => $sheet,
                'excel_row' => $excelRow,
                'cells' => $cells,
                'raw' => is_array($stored['raw'] ?? null) ? array_values($stored['raw']) : [],
                'column_roles' => $columnRoles[$columnKey],
                'formulas' => $formulas,
                'cena_index' => $columns['cena'],
                'kolicina_index' => $columns['kolicina'],
                'ukupno_index' => $columns['ukupno'],
                'cena' => $cena,
                'kolicina' => $kolicina,
                'ukupno' => $ukupno,
            ];
        }

        return ($anyFormula || $this->gridMode) ? $prepared : [];
    }

    /**
     * Količina koju Excel formule vide: izmena ćelije (note) pa predmer_kolicina.
     * Isti princip kao priceOverlay za JC — bez ovoga izmene količine ne ulaze u workbook.
     *
     * @param  array<string, mixed>  $rowNotes
     */
    private function quantityOverlay(?OfferComparisonLine $line, array $rowNotes, ?int $qtyIndex): ?float
    {
        $fromNote = $this->amountFromNotes($rowNotes, $qtyIndex, ['p:kolicina', 'p:kol']);
        if ($fromNote !== null && abs($fromNote) < 1e8) {
            return $fromNote;
        }
        if ($line instanceof OfferComparisonLine
            && $line->predmer_kolicina !== null
            && $line->predmer_kolicina !== '') {
            $stored = (float) $line->predmer_kolicina;
            if (abs($stored) < 1e8) {
                return $stored;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $rowNotes
     * @param  list<string>  $extraKeys
     */
    private function amountFromNotes(array $rowNotes, ?int $columnIndex, array $extraKeys = []): ?float
    {
        $candidates = [];
        if ($columnIndex !== null) {
            $candidates[] = 'g:'.$columnIndex;
        }
        foreach ($extraKeys as $key) {
            $candidates[] = $key;
        }
        foreach ($candidates as $key) {
            $text = trim((string) ($rowNotes[$key]['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            // Samo čist broj ili ručni obračun posle znaka =.
            // „Pečat 10%: 660,00“ i „… (prethodno 600,00)“ nisu iznos:
            // skidanje slova spoji FI i oba iznosa u 10660 ili u stotine milijardi.
            $parsed = ManualCalcPrice::fromText($text);
            if ($parsed !== null) {
                return (float) $parsed;
            }
        }

        return null;
    }

    /**
     * Jedinična uneta na izabranoj ponudi. Taj broj ulazi u ćeliju koju formula množi i sabira.
     *
     * @param  array<string, mixed>  $rowNotes
     */
    private function selectedOfferUnit(OfferComparison $comparison, OfferComparisonLine $line, array $rowNotes): ?float
    {
        $slots = \App\Support\OfferPriceSlots::forLine($comparison, $line);
        $bidIds = array_values(array_unique(array_merge($slots['puna'], $slots['rad'], $slots['materijal'])));
        $sum = 0.0;
        $found = false;
        foreach ($bidIds as $bidId) {
            $text = trim((string) ($rowNotes['b:'.$bidId.':jc']['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $parsed = ManualCalcPrice::fromText($text);
            if ($parsed === null) {
                continue;
            }
            $sum += (float) $parsed;
            $found = true;
        }

        return $found ? $sum : null;
    }

    /**
     * Broj koji formule vide u koloni jedinične: ručna izmena ćelije, pečat ako je ta ponuda i dalje izabrana, inače izabrana cena sa maržom.
     *
     * @param  array<string, mixed>|null  $pecat
     * @param  array<string, mixed>|null  $izmena
     * @param  array{cena: float, ukupno: float|null}|null  $chosen
     * @return array<string, mixed>|null
     */
    private function priceOverlay(?OfferComparisonLine $line, ?array $pecat, ?array $izmena, ?array $chosen): ?array
    {
        if (is_array($izmena) && isset($izmena['cena']) && is_numeric($izmena['cena'])) {
            return $izmena;
        }
        $radId = $line instanceof OfferComparisonLine ? (int) ($line->selected_rad_bid_id ?? 0) : 0;
        $matId = $line instanceof OfferComparisonLine ? (int) ($line->selected_materijal_bid_id ?? 0) : 0;
        // Rad + materijal: jedinična je zbir obe ponude (composer/chosen), ne samo pečat jedne.
        $splitBoth = $radId > 0 && $matId > 0;
        $pecatBid = (int) ($pecat['bid_id'] ?? 0);
        $selected = $line instanceof OfferComparisonLine
            ? array_filter([
                (int) ($line->selected_bid_id ?? 0),
                $radId,
                $matId,
            ])
            : [];
        if (! $splitBoth
            && is_array($pecat)
            && isset($pecat['cena'])
            && is_numeric($pecat['cena'])
            && $pecatBid > 0
            && in_array($pecatBid, $selected, true)
        ) {
            return $pecat;
        }
        if (is_array($chosen) && isset($chosen['cena']) && is_numeric($chosen['cena'])) {
            return $chosen;
        }
        if (is_array($pecat)
            && isset($pecat['cena'])
            && is_numeric($pecat['cena'])
            && $pecatBid > 0
            && in_array($pecatBid, $selected, true)
        ) {
            return $pecat;
        }

        return null;
    }

    /**
     * @return array<int, array{cena: float, ukupno: float|null}>
     */
    private function chosenPrices(OfferComparison $comparison): array
    {
        if ($this->chosenPriceCache !== null) {
            return $this->chosenPriceCache;
        }

        $defaultFactor = $this->marginFactor($comparison);
        $comparison->loadMissing('bids');
        $format = OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
        $izborFi = is_array($comparison->meta['izbor_fi'] ?? null) ? $comparison->meta['izbor_fi'] : [];
        $pecatLinije = is_array($comparison->meta['pecat_linije'] ?? null) ? $comparison->meta['pecat_linije'] : [];
        $previous = $comparison->relationLoaded('lines') ? $comparison->getRelation('lines') : null;
        // Compose over every line so rekapitulacija sees picks from sheets not in the current view.
        $comparison->setRelation('lines', $comparison->lines()->with('values')->get());
        try {
            $composedLines = app(OfferComparisonComposer::class)->compose($comparison)['lines'];
            $linesById = $comparison->lines->keyBy(fn ($line) => (int) $line->id);
        } finally {
            if ($previous !== null) {
                $comparison->setRelation('lines', $previous);
            } else {
                $comparison->unsetRelation('lines');
            }
        }
        $out = [];
        foreach ($composedLines as $row) {
            if (empty($row['source_bid_id']) || ! is_numeric($row['cena'] ?? null)) {
                continue;
            }
            $lineId = (int) ($row['line_id'] ?? 0);
            $line = $linesById->get($lineId);
            $factor = $this->lineMarginFactor($line, $pecatLinije, $izborFi, $defaultFactor);
            if ($factor === null) {
                continue;
            }
            $cena = OfferPriceFormat::round(((float) $row['cena']) * $factor, $format);
            if ($cena === null) {
                continue;
            }
            $qty = is_numeric($row['kolicina'] ?? null) ? (float) $row['kolicina'] : null;
            $out[$lineId] = [
                'cena' => $cena,
                'ukupno' => $qty !== null ? round($qty * $cena, 4) : null,
            ];
        }

        return $this->chosenPriceCache = $out;
    }

    /**
     * @param  array<string, mixed>  $pecatLinije
     * @param  array<string, mixed>  $izborFi
     */
    private function lineMarginFactor(?OfferComparisonLine $line, array $pecatLinije, array $izborFi, ?float $defaultFactor): ?float
    {
        if (! $line) {
            return $defaultFactor;
        }
        $key = (string) $line->id;
        $selected = array_filter([
            (int) ($line->selected_bid_id ?? 0),
            (int) ($line->selected_rad_bid_id ?? 0),
            (int) ($line->selected_materijal_bid_id ?? 0),
        ]);
        $pecat = is_array($pecatLinije[$key] ?? null) ? $pecatLinije[$key] : null;
        $pecatBid = (int) ($pecat['bid_id'] ?? 0);
        if ($pecatBid > 0 && in_array($pecatBid, $selected, true) && isset($pecat['margin_percent'])) {
            return 1 + (round((float) $pecat['margin_percent'], 4) / 100);
        }
        $izbor = is_array($izborFi[$key] ?? null) ? $izborFi[$key] : null;
        if ($selected !== [] && isset($izbor['margin_percent'])) {
            return 1 + (round((float) $izbor['margin_percent'], 4) / 100);
        }

        return $defaultFactor;
    }

    private function marginFactor(OfferComparison $comparison): ?float
    {
        $raw = $this->tenderMarginRaw($comparison);
        if ($raw === null || $raw === '') {
            return null;
        }

        return 1 + (round((float) $raw, 4) / 100);
    }

    private function tenderMarginRaw(OfferComparison $comparison): mixed
    {
        $tenderId = (int) ($comparison->tender_id ?? 0);
        if ($tenderId <= 0 && $comparison->project_id) {
            $tenderId = (int) (Project::query()->whereKey($comparison->project_id)->value('tender_id') ?? 0);
        }
        if ($tenderId <= 0) {
            return null;
        }
        $tender = $comparison->relationLoaded('tender') ? $comparison->tender : null;
        if ($tender instanceof Tender && (int) $tender->id === $tenderId && array_key_exists('tep0_marza_percent', $tender->getAttributes())) {
            return $tender->tep0_marza_percent;
        }

        return Tender::query()->whereKey($tenderId)->value('tep0_marza_percent');
    }

    private function hasFormulaGrid(OfferComparison $comparison): bool
    {
        $grids = is_array($comparison->meta) ? ($comparison->meta['excel_formula_grids'] ?? null) : null;

        return is_array($grids) && $grids !== [];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<string>>
     */
    private function calculateFromGrids(OfferComparison $comparison, array $rows): array
    {
        $this->indexVisibleNumbers($comparison);
        $this->indexPreparedRows($rows);
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $stored = is_array($meta['excel_formula_grids'] ?? null) ? $meta['excel_formula_grids'] : [];
        $stored = $this->mergeRecapCopyFormulas($comparison, $stored);
        $stored = $this->repairUnshiftedCrossSheetFormulas($stored);
        $names = is_array($meta['excel_defined_names'] ?? null) ? $meta['excel_defined_names'] : [];
        $stored = $this->bindFormulaSheets($stored, $names, $this->visualSheetTitles($comparison));
        $formulaIndex = $this->formulasByRow($stored);
        $overrides = [];
        foreach ($rows as $row) {
            $sheet = (string) ($row['sheet'] ?? '');
            $excelRow = (int) ($row['excel_row'] ?? 0);
            if ($sheet === '' || $excelRow < 1) {
                continue;
            }
            if ($row['cena'] !== null && $row['cena_index'] !== null) {
                try {
                    $coord = Coordinate::stringFromColumnIndex(((int) $row['cena_index']) + 1).$excelRow;
                    $overrides[$sheet][$coord] = (float) $row['cena'];
                } catch (\Throwable) {
                }
            }
            // Izmena količine mora ući u workbook kao overlay (kao JC), inače =JC*KOL ostaje na staroj kol.
            if ($row['kolicina'] !== null && ($row['kolicina_index'] ?? null) !== null) {
                try {
                    $coord = Coordinate::stringFromColumnIndex(((int) $row['kolicina_index']) + 1).$excelRow;
                    $overrides[$sheet][$coord] = (float) $row['kolicina'];
                } catch (\Throwable) {
                }
            }
            $ukupnoOverride = $row['ukupno'] ?? null;
            if (($row['cena'] ?? null) !== null && ($row['kolicina'] ?? null) !== null) {
                $ukupnoOverride = round((float) $row['cena'] * (float) $row['kolicina'], 4);
            }
            if ($ukupnoOverride !== null && $row['ukupno_index'] !== null) {
                try {
                    $coord = Coordinate::stringFromColumnIndex(((int) $row['ukupno_index']) + 1).$excelRow;
                    $overrides[$sheet][$coord] = (float) $ukupnoOverride;
                } catch (\Throwable) {
                }
            }
            if ($row['cena'] !== null) {
                foreach ($this->productPriceCells($formulaIndex, $sheet, $excelRow, $row['cena_index'], $row['kolicina_index'] ?? null) as $coord) {
                    $overrides[$sheet][$coord] = (float) $row['cena'];
                }
            }
        }

        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);
        $this->titleMap = [];
        $usedTitles = [];
        $rolesBySheet = [];
        foreach ($rows as $row) {
            $sheet = (string) ($row['sheet'] ?? '');
            if ($sheet !== '' && ! isset($rolesBySheet[$sheet]) && is_array($row['column_roles'] ?? null)) {
                $rolesBySheet[$sheet] = $row['column_roles'];
            }
        }
        $numericCols = $this->numericColumns($formulaIndex);
        $this->addNamedRangeColumns($numericCols, $names);
        $sheets = [];
        foreach ($stored as $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $title = $this->sheetTitle((string) ($grid['sheet'] ?? ''));
            if ($title === '') {
                continue;
            }
            $already = isset($sheets[$title]);
            if (! $already) {
                $actual = $this->uniqueTitle($title, $usedTitles);
                $this->titleMap[$title] = $actual;
                $usedTitles[$actual] = true;
                $worksheet = $spreadsheet->createSheet();
                $worksheet->setTitle($actual);
                $sheets[$title] = $worksheet;
            }
            $worksheet = $sheets[$title];
            $cells = is_array($grid['cells'] ?? null) ? $grid['cells'] : [];
            $roles = $rolesBySheet[$title] ?? [];
            $this->writingSheet = $title;
            foreach ($cells as $coord => $cell) {
                if (! is_array($cell)) {
                    continue;
                }
                if ($already) {
                    $incomingFormula = is_string($cell['f'] ?? null) && str_starts_with(ltrim($cell['f']), '=');
                    try {
                        $existing = $worksheet->getCell((string) $coord);
                        $current = $existing->getValue();
                        $currentNumber = is_int($current) || is_float($current) || (is_string($current) && is_numeric($current));
                        if ($existing->isFormula() && ! $incomingFormula) {
                            continue;
                        }
                        if (! $incomingFormula && $currentNumber && abs((float) $current) >= 0.0000001) {
                            continue;
                        }
                    } catch (\Throwable) {
                    }
                }
                $index = (int) ($cell['i'] ?? 0);
                $role = $roles[$index] ?? 'value';
                $forceNumber = $role !== 'sifra' && isset($numericCols[$title][$index]);
                $this->writeGridCell($worksheet, (string) $coord, $cell, $overrides[$title][$coord] ?? null, $role, $forceNumber);
            }
            foreach ($overrides[$title] ?? [] as $coord => $number) {
                if (isset($cells[$coord]) || ! is_int($number) && ! is_float($number)) {
                    continue;
                }
                try {
                    $worksheet->setCellValue((string) $coord, (float) $number);
                } catch (\Throwable $e) {
                    $this->rememberError((string) $coord.': '.$e->getMessage());
                }
            }
            // JC, količina i ukupno kao input overlay pre evaluacije.
            // Bez forsiranog ukupno, rekap SUM i dalje vidi staru vrednost (formula/keš).
            foreach ($rows as $row) {
                if ((string) ($row['sheet'] ?? '') !== $title) {
                    continue;
                }
                $excelRow = (int) ($row['excel_row'] ?? 0);
                if ($excelRow < 1) {
                    continue;
                }
                foreach (['cena_index', 'kolicina_index', 'ukupno_index'] as $idxKey) {
                    $colIndex = $row[$idxKey] ?? null;
                    if ($colIndex === null) {
                        continue;
                    }
                    try {
                        $coord = Coordinate::stringFromColumnIndex(((int) $colIndex) + 1).$excelRow;
                    } catch (\Throwable) {
                        continue;
                    }
                    $number = $overrides[$title][$coord] ?? null;
                    if (! is_int($number) && ! is_float($number)) {
                        continue;
                    }
                    // SUM / cross-sheet na ukupno ostaje formula; JC×kol i ručni broj se forsira.
                    if ($idxKey === 'ukupno_index') {
                        $existing = is_array($cells[$coord] ?? null) ? $cells[$coord] : null;
                        $existingFormula = is_array($existing) ? ltrim((string) ($existing['f'] ?? '')) : '';
                        if ($existingFormula !== '' && str_starts_with($existingFormula, '=')
                            && (preg_match('/\bSUM(?:IF)?\s*\(/i', $existingFormula) === 1
                                || str_contains($existingFormula, '!'))) {
                            continue;
                        }
                    }
                    try {
                        $worksheet->setCellValue((string) $coord, (float) $number);
                        unset($this->cachedFormulaNumbers[$title][$coord]);
                    } catch (\Throwable $e) {
                        $this->rememberError((string) $coord.': '.$e->getMessage());
                    }
                }
            }
        }
        $this->fillValuesFromSheetCopies($comparison, $spreadsheet, $sheets, $usedTitles);
        $this->rememberMissingSheets($formulaIndex, $names, $sheets);
        $this->writeDefinedNames($spreadsheet, $sheets, $names);
        // Ne pinuj stari keš preko svežih overlay vrednosti (JC/kol/ukupno).
        // Ni preko zbira koji te ćelije sabira: inače G110 ostane na starom iznosu.
        foreach ($overrides as $sheetName => $coords) {
            if (! is_array($coords)) {
                continue;
            }
            foreach (array_keys($coords) as $coord) {
                unset($this->cachedFormulaNumbers[(string) $sheetName][(string) $coord]);
            }
        }
        $this->forgetCachedDependents($formulaIndex, $overrides);
        if ($this->formulaSheet !== '') {
            $this->trackRecapSheetsReading($formulaIndex, $this->formulaSheet);
        }
        $this->applyCachedFormulaValues($spreadsheet, $sheets);
        $this->calcSheets = $sheets;
        $this->pinCrossSheetReferences($spreadsheet, $sheets);

        if ($this->formulaOrigins !== []) {
            $only = (new ExcelFormulaLinks)->closure($stored, $formulaIndex, $this->formulaOrigins);
        } elseif ($this->formulaSheet !== '') {
            $only = $this->onlyFormulasOnSheet($formulaIndex, $this->formulaSheet);
        } else {
            $only = null;
        }
        $out = [];
        try {
            $out = $this->evaluateStoredFormulas($sheets, $formulaIndex, $rows, $only);
            // Drugi prolaz samo za formule koje pokazuju na drugi sheet i za zbirove koji ih čitaju.
            $crossOnly = $this->crossSheetPassOnly($formulaIndex, $only);
            if ($crossOnly !== []) {
                $this->pinCrossSheetReferences($spreadsheet, $sheets);
                Calculation::getInstance($spreadsheet)->clearCalculationCache();
                $again = $this->evaluateStoredFormulas($sheets, $formulaIndex, $rows, $crossOnly);
                foreach ($again as $key => $values) {
                    if (! is_array($values)) {
                        continue;
                    }
                    $prior = is_array($out[$key] ?? null) ? $out[$key] : [];
                    $out[$key] = array_replace($prior, $values);
                }
            }
        } catch (\Throwable $e) {
            $this->rememberError($e->getMessage());
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        // Overlay ukupno mora ući u paint (ćelija više nije formula posle force-apply).
        foreach ($rows as $row) {
            if ($this->formulaSheet !== ''
                && $this->sheetKey((string) ($row['sheet'] ?? '')) !== $this->sheetKey($this->formulaSheet)) {
                continue;
            }
            $matchKey = (string) ($row['match_key'] ?? '');
            $ukupnoIndex = $row['ukupno_index'] ?? null;
            $ukupno = $row['ukupno'] ?? null;
            if ($matchKey === '' || $ukupnoIndex === null || $ukupno === null || ! is_numeric($ukupno)) {
                continue;
            }
            if (! isset($out[$matchKey]) || ! is_array($out[$matchKey])) {
                $out[$matchKey] = [];
            }
            $out[$matchKey][(int) $ukupnoIndex] = (string) (float) $ukupno;
        }

        return $out;
    }

    /**
     * @param  list<array{sheet?: string, addr?: string}>  $origins
     */
    public function setFormulaSheet(string $sheet): void
    {
        $this->formulaSheet = $this->sheetTitle($sheet);
    }

    /**
     * Sve formule jednog sheeta. Ostali sheetovi se ne računaju u ovom prolazu.
     *
     * @param  array<string, array<int, array<int, string>>>  $formulaIndex
     * @return array<string, array<int, array<int, true>>>
     */
    private function onlyFormulasOnSheet(array $formulaIndex, string $sheet): array
    {
        $wanted = $this->sheetKey($sheet);
        $only = [];
        foreach ($formulaIndex as $title => $byRow) {
            if ($wanted === '' || $this->sheetKey((string) $title) !== $wanted || ! is_array($byRow)) {
                continue;
            }
            foreach ($byRow as $row => $formulas) {
                if (! is_array($formulas)) {
                    continue;
                }
                foreach ($formulas as $index => $formula) {
                    if (! is_string($formula) || ! str_starts_with(ltrim($formula), '=')) {
                        continue;
                    }
                    $only[(string) $title][(int) $row][(int) $index] = true;
                }
            }
        }
        $this->appendRecapFormulasReadingSheet($formulaIndex, $sheet, $only);
        if ($only === []) {
            $this->rememberError('Sheet „'.$sheet.'” nema Excel formula u ovom prolazu.');
        }

        return $only;
    }

    /**
     * Rekapitulacija koja čita otvoreni sheet, i njen ukupno koji te redove sabira.
     *
     * @param  array<string, array<int, array<int, string>>>  $formulaIndex
     * @param  array<string, array<int, array<int, true>>>  $only
     */
    private function appendRecapFormulasReadingSheet(array $formulaIndex, string $sheet, array &$only): void
    {
        $links = new ExcelFormulaLinks;
        $seeds = [];
        foreach ($formulaIndex as $title => $byRow) {
            if (! $this->isRecapSheetTitle((string) $title) || ! is_array($byRow)) {
                continue;
            }
            foreach ($byRow as $row => $formulas) {
                if (! is_array($formulas)) {
                    continue;
                }
                foreach ($formulas as $index => $formula) {
                    if (! is_string($formula) || ! $this->formulaReadsSheet($links, $formula, (string) $title, $sheet)) {
                        continue;
                    }
                    $only[(string) $title][(int) $row][(int) $index] = true;
                    $this->rememberFormulaSeed($seeds, (string) $title, (int) $row, (int) $index);
                }
            }
        }
        if ($seeds === []) {
            return;
        }
        $guard = 0;
        do {
            $added = false;
            $guard++;
            foreach ($formulaIndex as $title => $byRow) {
                if (! $this->isRecapSheetTitle((string) $title) || ! is_array($byRow)) {
                    continue;
                }
                if (! isset($this->formulaScopeSheets[$this->sheetKey((string) $title)])) {
                    continue;
                }
                foreach ($byRow as $row => $formulas) {
                    if (! is_array($formulas)) {
                        continue;
                    }
                    foreach ($formulas as $index => $formula) {
                        if (isset($only[(string) $title][(int) $row][(int) $index])) {
                            continue;
                        }
                        if (! is_string($formula) || ! str_starts_with(ltrim($formula), '=')) {
                            continue;
                        }
                        foreach ($links->precedents($formula, (string) $title) as $ref) {
                            if (! $this->rangeHitsActive($ref, $seeds)) {
                                continue;
                            }
                            $only[(string) $title][(int) $row][(int) $index] = true;
                            $this->rememberFormulaSeed($seeds, (string) $title, (int) $row, (int) $index);
                            $added = true;
                            break;
                        }
                    }
                }
            }
        } while ($added && $guard < 30);
    }

    /**
     * @param  array<string, array<int, array<int, string>>>  $formulaIndex
     */
    private function trackRecapSheetsReading(array $formulaIndex, string $sheet): void
    {
        $links = new ExcelFormulaLinks;
        foreach ($formulaIndex as $title => $byRow) {
            if (! $this->isRecapSheetTitle((string) $title) || ! is_array($byRow)) {
                continue;
            }
            foreach ($byRow as $formulas) {
                if (! is_array($formulas)) {
                    continue;
                }
                foreach ($formulas as $formula) {
                    if (! is_string($formula) || ! $this->formulaReadsSheet($links, $formula, (string) $title, $sheet)) {
                        continue;
                    }
                    $this->formulaScopeSheets[$this->sheetKey((string) $title)] = (string) $title;
                    break 2;
                }
            }
        }
    }

    private function isRecapSheetTitle(string $title): bool
    {
        return preg_match('/rekapitulac/iu', $this->sheetTitle($title)) === 1;
    }

    private function formulaReadsSheet(ExcelFormulaLinks $links, string $formula, string $homeSheet, string $targetSheet): bool
    {
        $wanted = $this->sheetKey($targetSheet);
        if ($wanted === '' || ! str_contains($formula, '!')) {
            return false;
        }
        foreach ($links->precedents($formula, $homeSheet) as $ref) {
            if ($this->sheetKey((string) ($ref['sheet'] ?? '')) === $wanted) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, array{sheet: string, col: int, row: int}>  $seeds
     */
    private function rememberFormulaSeed(array &$seeds, string $sheet, int $row, int $index): void
    {
        $this->formulaScopeSheets[$this->sheetKey($sheet)] = $sheet;
        try {
            $coord = strtoupper(Coordinate::stringFromColumnIndex($index + 1).$row);
        } catch (\Throwable) {
            return;
        }
        $seeds[$this->sheetKey($sheet).'|'.$coord] = [
            'sheet' => $sheet,
            'col' => $index,
            'row' => $row,
        ];
    }

    /**
     * @param  array<int, string>  $formulas
     */
    private function productUkupnoFormula(array $formulas, mixed $ukupnoIndex): bool
    {
        if ($ukupnoIndex === null || $ukupnoIndex === '') {
            return false;
        }
        $formula = $formulas[(int) $ukupnoIndex] ?? $formulas[(string) $ukupnoIndex] ?? '';
        $formula = is_string($formula) ? ltrim($formula) : '';
        if (! str_starts_with($formula, '=') || ! str_contains($formula, '*')) {
            return false;
        }

        return preg_match('/\bSUM(?:IF)?\s*\(/i', $formula) !== 1 && ! str_contains($formula, '!');
    }

    public function setFormulaOrigins(array $origins): void
    {
        $this->formulaOrigins = [];
        foreach ($origins as $origin) {
            if (! is_array($origin)) {
                continue;
            }
            $addr = strtoupper(trim((string) ($origin['addr'] ?? '')));
            if ($addr === '') {
                continue;
            }
            $this->formulaOrigins[] = [
                'sheet' => trim((string) ($origin['sheet'] ?? '')),
                'addr' => $addr,
            ];
            if (count($this->formulaOrigins) >= 200) {
                break;
            }
        }
    }

    /**
     * Formule sa vezom na drugi sheet, plus formule ovog sheeta koje taj rezultat čitaju.
     * =F109*E109 ostaje na prvom prolazu.
     *
     * @param  array<string, array<int, array<int, string>>>  $formulaIndex
     * @param  array<string, array<int, array<int, true>>>|null  $limit
     * @return array<string, array<int, array<int, true>>>
     */
    private function crossSheetPassOnly(array $formulaIndex, ?array $limit): array
    {
        $links = new ExcelFormulaLinks;
        $only = [];
        $seeds = [];
        foreach ($formulaIndex as $sheet => $byRow) {
            if (! is_array($byRow)) {
                continue;
            }
            foreach ($byRow as $row => $formulas) {
                if (! is_array($formulas)) {
                    continue;
                }
                foreach ($formulas as $index => $formula) {
                    if ($limit !== null && ! isset($limit[$sheet][(int) $row][(int) $index])) {
                        continue;
                    }
                    if (! is_string($formula) || ! str_contains($formula, '!')) {
                        continue;
                    }
                    $only[$sheet][(int) $row][(int) $index] = true;
                    try {
                        $coord = strtoupper(Coordinate::stringFromColumnIndex(((int) $index) + 1).((int) $row));
                    } catch (\Throwable) {
                        continue;
                    }
                    $seeds[$this->sheetKey((string) $sheet).'|'.$coord] = [
                        'sheet' => (string) $sheet,
                        'col' => (int) $index,
                        'row' => (int) $row,
                    ];
                }
            }
        }
        if ($only === []) {
            return [];
        }
        $guard = 0;
        do {
            $added = false;
            $guard++;
            foreach ($formulaIndex as $sheet => $byRow) {
                if (! is_array($byRow)) {
                    continue;
                }
                foreach ($byRow as $row => $formulas) {
                    if (! is_array($formulas)) {
                        continue;
                    }
                    foreach ($formulas as $index => $formula) {
                        if (isset($only[$sheet][(int) $row][(int) $index])) {
                            continue;
                        }
                        if ($limit !== null && ! isset($limit[$sheet][(int) $row][(int) $index])) {
                            continue;
                        }
                        if (! is_string($formula) || ! str_starts_with(ltrim($formula), '=')) {
                            continue;
                        }
                        foreach ($links->precedents($formula, (string) $sheet) as $ref) {
                            if (! $this->rangeHitsActive($ref, $seeds)) {
                                continue;
                            }
                            $only[$sheet][(int) $row][(int) $index] = true;
                            try {
                                $coord = strtoupper(Coordinate::stringFromColumnIndex(((int) $index) + 1).((int) $row));
                            } catch (\Throwable) {
                                break;
                            }
                            $seeds[$this->sheetKey((string) $sheet).'|'.$coord] = [
                                'sheet' => (string) $sheet,
                                'col' => (int) $index,
                                'row' => (int) $row,
                            ];
                            $added = true;
                            break;
                        }
                    }
                }
            }
        } while ($added && $guard < 30);

        return $only;
    }

    private function sheetInFormulaScope(string $sheet): bool
    {
        if ($this->formulaSheet === '') {
            return true;
        }
        $key = $this->sheetKey($sheet);
        if ($key === $this->sheetKey($this->formulaSheet)) {
            return true;
        }

        return isset($this->formulaScopeSheets[$key]);
    }

    /**
     * @param  array<string, array<int, array<int, true>>>  $only
     */
    private function onlyTouchesSheet(array $only, string $title): bool
    {
        $wanted = $this->sheetKey($title);
        foreach ($only as $sheet => $rows) {
            if ($this->sheetKey((string) $sheet) === $wanted) {
                return true;
            }
        }

        return false;
    }

    /**
     * Jedan prolaz kroz ćelije: kolone koje zaista imaju formulu, po redu.
     *
     * @return array<int, array<int, true>>
     */
    private function formulaColumnsOnSheet(Worksheet $worksheet): array
    {
        $byRow = [];
        foreach ($worksheet->getCellCollection()->getCoordinates() as $coord) {
            try {
                $cell = $worksheet->getCell((string) $coord);
                if (! $cell->isFormula()) {
                    continue;
                }
                [$column, $row] = Coordinate::indexesFromString((string) $coord);
            } catch (\Throwable) {
                continue;
            }
            if ($row < 1 || $column < 1) {
                continue;
            }
            $byRow[$row][$column - 1] = true;
        }

        return $byRow;
    }

    /**
     * Deljena formula prema drugom sheetu je sačuvana ista u svakom redu.
     * Gornja ćelija ostaje, ostale se pomeraju kao u Excelu. Apsolutna referenca ostaje.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    private function repairUnshiftedCrossSheetFormulas(array $stored): array
    {
        foreach ($stored as $key => $grid) {
            if (! is_array($grid) || ! is_array($grid['cells'] ?? null)) {
                continue;
            }
            $cells = $grid['cells'];
            $groups = [];
            foreach ($cells as $coord => $cell) {
                if (! is_array($cell)) {
                    continue;
                }
                $formula = is_string($cell['f'] ?? null) ? ltrim($cell['f']) : '';
                if (! str_starts_with($formula, '=') || ! str_contains($formula, '!')) {
                    continue;
                }
                $groups[$formula][] = (string) $coord;
            }
            foreach ($groups as $formula => $coords) {
                if (count($coords) < 2) {
                    continue;
                }
                usort($coords, function (string $a, string $b): int {
                    try {
                        [$aCol, $aRow] = Coordinate::indexesFromString($a);
                        [$bCol, $bRow] = Coordinate::indexesFromString($b);
                    } catch (\Throwable) {
                        return 0;
                    }

                    return $aRow <=> $bRow ?: $aCol <=> $bCol;
                });
                try {
                    [$masterCol, $masterRow] = Coordinate::indexesFromString($coords[0]);
                } catch (\Throwable) {
                    continue;
                }
                foreach (array_slice($coords, 1) as $coord) {
                    try {
                        [$col, $row] = Coordinate::indexesFromString($coord);
                    } catch (\Throwable) {
                        continue;
                    }
                    $shifted = ReferenceHelper::getInstance()->updateFormulaReferencesAnyWorksheet(
                        $formula,
                        $col - $masterCol,
                        $row - $masterRow
                    );
                    if ($shifted !== $formula && is_array($cells[$coord] ?? null)) {
                        $cells[$coord]['f'] = $shifted;
                    }
                }
            }
            $stored[$key]['cells'] = $cells;
        }

        return $stored;
    }

    /**
     * Formula kaže Hidrotehnika, a sheet u fajlu je 04. Hidrotehnika, HIDROTEHNIKA ili [1]Hidrotehnika.
     * Ta referenca se veže na učitani sheet pre računanja. Argumenti sa tačka-zarezom postaju zarez.
     *
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $names
     * @return array<string, mixed>
     */
    /**
     * @param  list<string>  $extraTitles
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $names
     * @return array<string, mixed>
     */
    private function bindFormulaSheets(array $stored, array &$names, array $extraTitles = []): array
    {
        $titles = [];
        foreach ($extraTitles as $title) {
            $title = $this->sheetTitle((string) $title);
            if ($title !== '') {
                $titles[$title] = $title;
            }
        }
        foreach ($stored as $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $title = $this->sheetTitle((string) ($grid['sheet'] ?? ''));
            if ($title !== '') {
                $titles[$title] = $title;
            }
        }
        $tokens = [];
        foreach ($stored as $grid) {
            if (! is_array($grid) || ! is_array($grid['cells'] ?? null)) {
                continue;
            }
            foreach ($grid['cells'] as $cell) {
                if (! is_array($cell) || ! is_string($cell['f'] ?? null)) {
                    continue;
                }
                foreach ($this->formulaSheetTokens($cell['f']) as $token) {
                    $tokens[$token] = true;
                }
            }
        }
        foreach ($names as $fileNames) {
            if (! is_array($fileNames)) {
                continue;
            }
            foreach ($fileNames as $defined) {
                if (! is_array($defined) || ! is_string($defined['v'] ?? null)) {
                    continue;
                }
                foreach ($this->formulaSheetTokens($defined['v']) as $token) {
                    $tokens[$token] = true;
                }
            }
        }
        $map = [];
        foreach (array_keys($tokens) as $token) {
            $resolved = $this->resolveSheetToken($token, $titles);
            if ($resolved !== null && $resolved !== $token) {
                $map[$token] = $resolved;
            }
        }
        if ($map === []) {
            foreach ($stored as $key => $grid) {
                if (! is_array($grid) || ! is_array($grid['cells'] ?? null)) {
                    continue;
                }
                foreach ($grid['cells'] as $coord => $cell) {
                    if (! is_array($cell) || ! is_string($cell['f'] ?? null) || ! str_contains($cell['f'], ';')) {
                        continue;
                    }
                    $stored[$key]['cells'][$coord]['f'] = $this->normalizeFormulaSeparators($cell['f']);
                }
            }
            foreach ($names as $file => $fileNames) {
                if (! is_array($fileNames)) {
                    continue;
                }
                foreach ($fileNames as $index => $defined) {
                    if (! is_array($defined) || ! is_string($defined['v'] ?? null) || ! str_contains($defined['v'], ';')) {
                        continue;
                    }
                    $names[$file][$index]['v'] = $this->normalizeFormulaSeparators($defined['v']);
                }
            }

            return $stored;
        }
        foreach ($stored as $key => $grid) {
            if (! is_array($grid) || ! is_array($grid['cells'] ?? null)) {
                continue;
            }
            foreach ($grid['cells'] as $coord => $cell) {
                if (! is_array($cell) || ! is_string($cell['f'] ?? null)) {
                    continue;
                }
                $formula = $this->replaceSheetTokens($this->normalizeFormulaSeparators($cell['f']), $map);
                if ($formula !== $cell['f']) {
                    $stored[$key]['cells'][$coord]['f'] = $formula;
                }
            }
        }
        foreach ($names as $file => $fileNames) {
            if (! is_array($fileNames)) {
                continue;
            }
            foreach ($fileNames as $index => $defined) {
                if (! is_array($defined) || ! is_string($defined['v'] ?? null)) {
                    continue;
                }
                $value = $this->replaceSheetTokens($this->normalizeFormulaSeparators($defined['v']), $map);
                if ($value !== $defined['v']) {
                    $names[$file][$index]['v'] = $value;
                }
            }
        }

        return $stored;
    }

    /**
     * @return list<string>
     */
    private function visualSheetTitles(OfferComparison $comparison): array
    {
        $titles = [];
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        foreach (['excel_sheet_grids', 'excel_recap_tables'] as $metaKey) {
            $grids = is_array($meta[$metaKey] ?? null) ? $meta[$metaKey] : [];
            foreach ($grids as $gridKey => $grid) {
                if (! is_array($grid)) {
                    continue;
                }
                $sheet = $this->sheetTitle((string) ($grid['sheet'] ?? ''));
                if ($sheet === '' && str_contains((string) $gridKey, '||')) {
                    $sheet = $this->sheetTitle((string) explode('||', (string) $gridKey, 2)[1]);
                }
                if ($sheet !== '') {
                    $titles[$sheet] = $sheet;
                }
            }
        }

        return array_values($titles);
    }

    /**
     * Cene koje se vide na kopiji sheeta ulaze u obračun i kad formula-grid ima nulu.
     *
     * @param  array<string, Worksheet>  $sheets
     * @param  array<string, true>  $usedTitles
     */
    private function fillValuesFromSheetCopies(OfferComparison $comparison, Spreadsheet $spreadsheet, array &$sheets, array &$usedTitles): void
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $titles = [];
        foreach ($sheets as $title => $worksheet) {
            if ($worksheet instanceof Worksheet) {
                $titles[(string) $title] = (string) $title;
            }
        }
        foreach (['excel_sheet_grids', 'excel_recap_tables'] as $metaKey) {
            $grids = is_array($meta[$metaKey] ?? null) ? $meta[$metaKey] : [];
            foreach ($grids as $gridKey => $grid) {
                if (! is_array($grid) || ! is_array($grid['rows'] ?? null)) {
                    continue;
                }
                $sheet = $this->sheetTitle((string) ($grid['sheet'] ?? ''));
                if ($sheet === '' && str_contains((string) $gridKey, '||')) {
                    $sheet = $this->sheetTitle((string) explode('||', (string) $gridKey, 2)[1]);
                }
                if ($sheet === '') {
                    continue;
                }
                $worksheet = $this->worksheetForTitle($sheets, $sheet);
                if (! $worksheet instanceof Worksheet) {
                    $actual = $this->uniqueTitle($sheet, $usedTitles);
                    $this->titleMap[$sheet] = $actual;
                    $usedTitles[$actual] = true;
                    $worksheet = $spreadsheet->createSheet();
                    $worksheet->setTitle($actual);
                    $sheets[$sheet] = $worksheet;
                    $titles[$sheet] = $sheet;
                }
                foreach ($grid['rows'] as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $excelRow = (int) ($row['excel_row'] ?? 0);
                    foreach (is_array($row['cells'] ?? null) ? $row['cells'] : [] as $cell) {
                        if (! is_array($cell) || ! empty($cell['skip'])) {
                            continue;
                        }
                        $coord = strtoupper(trim((string) ($cell['a'] ?? '')));
                        $index = isset($cell['i']) ? (int) $cell['i'] : -1;
                        if ($coord === '' && $excelRow > 0 && $index >= 0) {
                            try {
                                $coord = Coordinate::stringFromColumnIndex($index + 1).$excelRow;
                            } catch (\Throwable) {
                                $coord = '';
                            }
                        }
                        if ($coord === '') {
                            continue;
                        }
                        $formula = is_string($cell['formula'] ?? null) ? ltrim($cell['formula']) : '';
                        if ($formula !== '' && ! str_starts_with($formula, '=')) {
                            $formula = '='.$formula;
                        }
                        try {
                            $existing = $worksheet->getCell($coord);
                        } catch (\Throwable) {
                            continue;
                        }
                        $shown = is_scalar($cell['t'] ?? null) ? trim((string) $cell['t']) : '';
                        $shownNumber = $this->visibleNumber($shown);
                        if ($shownNumber !== null && abs($shownNumber) >= 0.0000001) {
                            $this->cachedFormulaNumbers[$sheet][$coord] = $shownNumber;
                        }
                        if (str_starts_with($formula, '=')) {
                            if (! $existing->isFormula()) {
                                $map = [];
                                foreach ($this->formulaSheetTokens($formula) as $token) {
                                    $resolved = $this->resolveSheetToken($token, $titles);
                                    if ($resolved !== null && $resolved !== $token) {
                                        $map[$token] = $resolved;
                                    }
                                }
                                $formula = $this->rewriteFormulaSheets($this->replaceSheetTokens($formula, $map));
                                try {
                                    $worksheet->setCellValue($coord, $formula);
                                } catch (\Throwable $e) {
                                    $this->rememberError($coord.': '.$e->getMessage());
                                }
                            }

                            continue;
                        }
                        if ($existing->isFormula()) {
                            continue;
                        }
                        $text = $shown;
                        $number = $shownNumber;
                        if ($number === null || abs($number) < 0.0000001) {
                            continue;
                        }
                        $current = $existing->getValue();
                        if ((is_int($current) || is_float($current) || (is_string($current) && is_numeric($current))) && abs((float) $current) >= 0.0000001) {
                            continue;
                        }
                        $worksheet->setCellValue($coord, $number);
                    }
                }
            }
        }
    }

    /**
     * Stari prikaz zbira ne sme da preživi kad je uneta nova vrednost u opsegu.
     *
     * @param  array<string, array<int, array<int, string>>>  $formulaIndex
     * @param  array<string, array<string, float>>  $overrides
     */
    private function forgetCachedDependents(array $formulaIndex, array $overrides): void
    {
        $active = [];
        foreach ($overrides as $sheet => $coords) {
            if (! is_array($coords)) {
                continue;
            }
            foreach (array_keys($coords) as $coord) {
                try {
                    [$column, $row] = Coordinate::indexesFromString((string) $coord);
                } catch (\Throwable) {
                    continue;
                }
                $active[$this->sheetKey((string) $sheet).'|'.strtoupper((string) $coord)] = [
                    'sheet' => (string) $sheet,
                    'col' => $column - 1,
                    'row' => $row,
                ];
            }
        }
        if ($active === []) {
            return;
        }
        $links = new ExcelFormulaLinks;
        $guard = 0;
        do {
            $added = false;
            $guard++;
            foreach ($formulaIndex as $sheet => $byRow) {
                if (! is_array($byRow)) {
                    continue;
                }
                foreach ($byRow as $row => $byCol) {
                    if (! is_array($byCol)) {
                        continue;
                    }
                    foreach ($byCol as $col => $formula) {
                        if (! is_string($formula) || ! str_starts_with(ltrim($formula), '=')) {
                            continue;
                        }
                        try {
                            $coord = strtoupper(Coordinate::stringFromColumnIndex(((int) $col) + 1).((int) $row));
                        } catch (\Throwable) {
                            continue;
                        }
                        $key = $this->sheetKey((string) $sheet).'|'.$coord;
                        if (isset($active[$key])) {
                            unset($this->cachedFormulaNumbers[(string) $sheet][$coord]);
                            continue;
                        }
                        foreach ($links->precedents($formula, (string) $sheet) as $ref) {
                            if (! $this->rangeHitsActive($ref, $active)) {
                                continue;
                            }
                            unset($this->cachedFormulaNumbers[(string) $sheet][$coord]);
                            $active[$key] = [
                                'sheet' => (string) $sheet,
                                'col' => (int) $col,
                                'row' => (int) $row,
                            ];
                            $added = true;
                            break;
                        }
                    }
                }
            }
        } while ($added && $guard < 30);
    }

    /**
     * @param  array{sheet: string, c1: int, r1: int, c2: int, r2: int}  $ref
     * @param  array<string, array{sheet: string, col: int, row: int}>  $active
     */
    private function rangeHitsActive(array $ref, array $active): bool
    {
        foreach ($active as $cell) {
            if ($this->sheetKey($cell['sheet']) !== $this->sheetKey((string) ($ref['sheet'] ?? ''))) {
                continue;
            }
            if ($cell['col'] < (int) $ref['c1'] || $cell['col'] > (int) $ref['c2']) {
                continue;
            }
            if ($cell['row'] < (int) $ref['r1'] || $cell['row'] > (int) $ref['r2']) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Formula koja izađe 0, a Excel je u ćeliji već imao broj, postaje taj broj.
     * Zbir na rekapitulaciji onda vidi D170, ne nulu.
     *
     * @param  array<string, Worksheet>  $sheets
     */
    private function applyCachedFormulaValues(Spreadsheet $spreadsheet, array $sheets): void
    {
        for ($pass = 0; $pass < 2; $pass++) {
            $applied = 0;
            foreach ($this->cachedFormulaNumbers as $sheet => $cells) {
                if (! $this->sheetInFormulaScope((string) $sheet)) {
                    continue;
                }
                $worksheet = $this->worksheetForTitle($sheets, (string) $sheet);
                if (! $worksheet instanceof Worksheet || ! is_array($cells)) {
                    continue;
                }
                foreach ($cells as $coord => $number) {
                    if (! is_numeric($number) || abs((float) $number) < 0.0000001) {
                        continue;
                    }
                    $coord = (string) $coord;
                    try {
                        $cell = $worksheet->getCell($coord);
                    } catch (\Throwable) {
                        continue;
                    }
                    if (! $cell->isFormula()) {
                        continue;
                    }
                    $calculated = null;
                    try {
                        $calculated = $cell->getCalculatedValue();
                    } catch (\Throwable) {
                        $calculated = null;
                    }
                    if (is_array($calculated)) {
                        $calculated = count($calculated) === 1 ? reset($calculated) : null;
                        if (is_array($calculated)) {
                            $calculated = count($calculated) === 1 ? reset($calculated) : null;
                        }
                    }
                    if (is_numeric($calculated) && abs((float) $calculated) >= 0.0000001) {
                        continue;
                    }
                    $worksheet->setCellValue($coord, (float) $number);
                    $applied++;
                }
            }
            Calculation::getInstance($spreadsheet)->clearCalculationCache();
            if ($applied === 0) {
                break;
            }
        }
    }

    private function worksheetForTitle(array $sheets, string $sheet): ?Worksheet
    {
        $wanted = $this->sheetKey($sheet);
        if ($wanted === '') {
            return null;
        }
        foreach ($sheets as $title => $worksheet) {
            if ($worksheet instanceof Worksheet && $this->sheetKey((string) $title) === $wanted) {
                return $worksheet;
            }
        }

        return null;
    }

    private function visibleNumber(string $text): ?float
    {
        $text = trim($text);
        if ($text === '' || $this->isCodeText($text)) {
            return null;
        }
        if ($this->isDecimalPrice($text)) {
            return LocalizedNumber::parse($text);
        }
        if (PredmerSifra::isCellCode($text)) {
            return null;
        }

        return LocalizedNumber::parse($text);
    }

    /**
     * @return list<string>
     */
    private function formulaSheetTokens(string $formula): array
    {
        $out = [];
        if (preg_match_all("/'((?:[^']|'')*)'!/u", $formula, $quoted)) {
            foreach ($quoted[1] as $name) {
                $name = trim(str_replace("''", "'", (string) $name));
                if ($name !== '') {
                    $out[$name] = true;
                }
            }
        }
        if (preg_match_all('/(?<![\'\p{L}\p{N}_])([\p{L}_][\p{L}\p{N}_.\-]*)!/u', $formula, $bare)) {
            foreach ($bare[1] as $name) {
                $name = trim((string) $name);
                if ($name !== '') {
                    $out[$name] = true;
                }
            }
        }

        return array_keys($out);
    }

    /**
     * @param  array<string, string>  $titles
     */
    private function resolveSheetToken(string $token, array $titles): ?string
    {
        $wanted = $this->bareSheetToken($token);
        if ($wanted === '' || $titles === []) {
            return null;
        }
        $folded = $this->foldSheet($wanted);
        $exact = [];
        foreach ($titles as $title) {
            if ($this->foldSheet($title) === $folded) {
                $exact[] = $title;
            }
        }
        if ($exact !== []) {
            return $exact[0];
        }
        $coreWanted = $this->sheetCore($folded);
        if (mb_strlen($coreWanted) < 4) {
            return null;
        }
        $loose = [];
        foreach ($titles as $title) {
            $core = $this->sheetCore($this->foldSheet($title));
            if ($core === '' || mb_strlen($core) < 4) {
                continue;
            }
            if ($core === $coreWanted || str_contains($core, $coreWanted) || str_contains($coreWanted, $core)) {
                $loose[] = $title;
            }
        }

        return count($loose) === 1 ? $loose[0] : null;
    }

    private function bareSheetToken(string $token): string
    {
        $token = trim($token);
        if (preg_match('/\[(?:[^\]]*)\](.*)$/u', $token, $match)) {
            $token = trim((string) $match[1]);
        }

        return $token;
    }

    private function foldSheet(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = strtr($value, [
            'š' => 's', 'đ' => 'dj', 'č' => 'c', 'ć' => 'c', 'ž' => 'z',
        ]);
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    private function sheetCore(string $folded): string
    {
        $core = preg_replace('/^\d+(?:[.\-]\d+)*[\s.\-_]*/u', '', $folded) ?? $folded;

        return trim($core);
    }

    /**
     * @param  array<string, string>  $map
     */
    private function replaceSheetTokens(string $formula, array $map): string
    {
        if ($map === []) {
            return $formula;
        }
        uksort($map, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        $formula = preg_replace_callback(
            "/'((?:[^']|'')*)'!/u",
            function (array $match) use ($map): string {
                $name = str_replace("''", "'", $match[1]);
                $to = $map[$name] ?? null;
                if ($to === null || $to === $name) {
                    return $match[0];
                }

                return "'".str_replace("'", "''", $to)."'!";
            },
            $formula
        ) ?? $formula;

        return preg_replace_callback(
            '/(?<![\'\p{L}\p{N}_])([\p{L}_][\p{L}\p{N}_.\-]*)!/u',
            function (array $match) use ($map): string {
                $name = $match[1];
                $to = $map[$name] ?? null;
                if ($to === null || $to === $name) {
                    return $match[0];
                }

                return "'".str_replace("'", "''", $to)."'!";
            },
            $formula
        ) ?? $formula;
    }

    private function normalizeFormulaSeparators(string $formula): string
    {
        if (! str_contains($formula, ';')) {
            return $formula;
        }
        $out = '';
        $quote = false;
        $length = strlen($formula);
        for ($i = 0; $i < $length; $i++) {
            $char = $formula[$i];
            if ($char === '"') {
                $quote = ! $quote;
                $out .= $char;
                continue;
            }
            $out .= (! $quote && $char === ';') ? ',' : $char;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $cell
     */
    private function writeGridCell(Worksheet $worksheet, string $coord, array $cell, mixed $override, string $role = 'value', bool $forceNumber = false): void
    {
        $column = ((int) ($cell['i'] ?? 0)) + 1;
        $row = (int) ($cell['r'] ?? 0);
        if ($row < 1) {
            try {
                [$column, $row] = Coordinate::indexesFromString($coord);
            } catch (\Throwable) {
                return;
            }
        }
        $coordinate = [$column, $row];
        $formula = is_string($cell['f'] ?? null) ? ltrim($cell['f']) : '';
        if ((is_int($override) || is_float($override)) && ! $this->formulaOwnsTotal($formula)) {
            $worksheet->setCellValue($coordinate, (float) $override);

            return;
        }
        if (str_starts_with($formula, '=')) {
            $cachedText = is_string($cell['t'] ?? null) ? trim($cell['t']) : '';
            $cachedNumber = $this->isCodeText($cachedText) ? null : $this->cellAmount($cell);
            if ($this->writingSheet !== '' && $cachedNumber !== null && abs($cachedNumber) >= 0.0000001) {
                $this->cachedFormulaNumbers[$this->writingSheet][$coord] = $cachedNumber;
            }
            try {
                $worksheet->setCellValue($coordinate, $this->rewriteFormulaSheets($formula));
            } catch (\Throwable $e) {
                $this->rememberError($coord.': '.$e->getMessage().' — '.$formula);
            }

            return;
        }
        $shownText = is_string($cell['t'] ?? null) ? trim($cell['t']) : '';
        $codeText = $this->isCodeText($shownText) || (is_string($cell['v'] ?? null) && $this->isCodeText((string) $cell['v']));
        if (! $codeText && $role !== 'sifra' && (is_int($cell['v'] ?? null) || is_float($cell['v'] ?? null) || (($cell['ty'] ?? '') === 'n' && is_numeric($cell['v'] ?? null)))) {
            $worksheet->setCellValue($coordinate, (float) $cell['v']);

            return;
        }
        $literal = is_string($cell['v'] ?? null) ? trim($cell['v']) : '';
        if ($literal === '' && is_string($cell['t'] ?? null)) {
            $literal = trim($cell['t']);
        }
        if ($role === 'number' || ($forceNumber && $role !== 'sifra') || ($role !== 'sifra' && $role !== 'label' && $this->isDecimalPrice($literal))) {
            $parsed = $this->asFormulaNumber($cell['v'] ?? null, $literal);
            if ($parsed !== null) {
                $worksheet->setCellValue($coordinate, $parsed);

                return;
            }
        }
        if ($literal === '') {
            return;
        }
        $keepText = $role === 'sifra' || $role === 'label' || PredmerSifra::isCellCode($literal) || $this->isCodeText($literal);
        if (! $keepText) {
            $number = LocalizedNumber::parse($literal);
            if ($number !== null) {
                $worksheet->setCellValue($coordinate, $number);

                return;
            }
        }
        $worksheet->setCellValueExplicit($coordinate, $literal, DataType::TYPE_STRING);
    }

    /**
     * @param  array<string, Worksheet>  $sheets
     * @param  array<string, mixed>  $namesByFile
     */
    private function writeDefinedNames(Spreadsheet $spreadsheet, array $sheets, array $namesByFile): void
    {
        $seen = [];
        $first = null;
        foreach ($sheets as $worksheet) {
            $first = $worksheet;
            break;
        }
        if (! $first instanceof Worksheet) {
            return;
        }
        foreach ($namesByFile as $fileNames) {
            if (! is_array($fileNames)) {
                continue;
            }
            foreach ($fileNames as $defined) {
                if (! is_array($defined)) {
                    continue;
                }
                $name = trim((string) ($defined['n'] ?? ''));
                $value = trim((string) ($defined['v'] ?? ''));
                if ($name === '' || $value === '' || $value === '#REF!' || isset($seen[$name])) {
                    continue;
                }
                $scopeTitle = $this->sheetTitle((string) ($defined['sheet'] ?? ''));
                $scope = $scopeTitle !== '' ? ($sheets[$scopeTitle] ?? null) : null;
                $local = ! empty($defined['local']);
                if ($local && ! $scope instanceof Worksheet) {
                    continue;
                }
                $value = $this->rewriteFormulaSheets($value);
                $namedSheet = $this->worksheetNamedInFormula($value, $sheets);
                try {
                    $spreadsheet->addDefinedName(DefinedName::createInstance(
                        $name,
                        $scope instanceof Worksheet ? $scope : ($namedSheet ?? $first),
                        $value,
                        $local,
                        $scope instanceof Worksheet ? $scope : null
                    ));
                    $seen[$name] = true;
                } catch (\Throwable $e) {
                    $this->rememberError($name.': '.$e->getMessage());
                }
            }
        }
    }

    /**
     * @param  array<string, Worksheet>  $sheets
     */
    private function worksheetNamedInFormula(string $formula, array $sheets): ?Worksheet
    {
        $best = null;
        $bestLen = 0;
        foreach ($sheets as $worksheet) {
            if (! $worksheet instanceof Worksheet) {
                continue;
            }
            $title = (string) $worksheet->getTitle();
            if ($title === '') {
                continue;
            }
            $quoted = "'".str_replace("'", "''", $title)."'!";
            $plain = $title.'!';
            $len = str_contains($formula, $quoted) ? strlen($quoted) : (str_contains($formula, $plain) ? strlen($plain) : 0);
            if ($len > $bestLen) {
                $best = $worksheet;
                $bestLen = $len;
            }
        }

        return $best;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<string>>
     */
    private function calculate(array $rows): array
    {
        $bySheet = [];
        foreach ($rows as $row) {
            $bySheet[$row['sheet']][] = $row;
        }

        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);
        $this->titleMap = [];
        $usedTitles = [];
        foreach (array_keys($bySheet) as $title) {
            $actual = $this->uniqueTitle($title, $usedTitles);
            $this->titleMap[$title] = $actual;
            $usedTitles[$actual] = true;
        }
        $sheets = [];
        foreach ($bySheet as $title => $sheetRows) {
            $worksheet = $spreadsheet->createSheet();
            $worksheet->setTitle($this->titleMap[$title]);
            $sheets[$title] = $worksheet;
            foreach ($sheetRows as $sheetRow) {
                $this->writeRow($worksheet, $sheetRow);
            }
        }

        $out = [];
        try {
            Calculation::getInstance($spreadsheet)->clearCalculationCache();
            foreach ($bySheet as $title => $sheetRows) {
                $worksheet = $sheets[$title];
                foreach ($sheetRows as $sheetRow) {
                    $values = $this->calculatedFormulas($worksheet, $sheetRow);
                    $this->rememberSheetFormula((string) $title, (int) ($sheetRow['excel_row'] ?? 0), $values);
                    if ($sheetRow['match_key'] !== '' && $values !== []) {
                        $out[$sheetRow['match_key']] = $values;
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->rememberError($e->getMessage());
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $sheetRow
     */
    private function writeRow(Worksheet $worksheet, array $sheetRow): void
    {
        $cenaIndex = $sheetRow['cena_index'];
        foreach ($sheetRow['cells'] as $index => $value) {
            $formula = $sheetRow['formulas'][$index] ?? '';
            $formula = is_string($formula) ? ltrim($formula) : '';
            $hasFormula = str_starts_with($formula, '=');
            $coordinate = [(int) $index + 1, (int) $sheetRow['excel_row']];
            if ($cenaIndex !== null && (int) $index === (int) $cenaIndex && $sheetRow['cena'] !== null && ! $this->formulaOwnsTotal($formula)) {
                $worksheet->setCellValue($coordinate, $sheetRow['cena']);
                continue;
            }
            if ($hasFormula) {
                try {
                    $worksheet->setCellValue($coordinate, $this->rewriteFormulaSheets($formula));
                } catch (\Throwable $e) {
                    $this->rememberError($this->cellAddress($sheetRow, (int) $index).': '.$e->getMessage().' — '.$formula);
                }
                continue;
            }
            $roles = is_array($sheetRow['column_roles'] ?? null) ? $sheetRow['column_roles'] : [];
            $rawList = is_array($sheetRow['raw'] ?? null) ? $sheetRow['raw'] : [];
            $raw = array_key_exists($index, $rawList) ? $rawList[$index] : null;
            $this->writeStoredCell($worksheet, $coordinate, $raw, $value, $roles[(int) $index] ?? 'value');
        }
    }

    private function writeStoredCell(Worksheet $worksheet, array $coordinate, mixed $raw, mixed $value, string $role): void
    {
        $display = is_scalar($value) ? trim((string) $value) : '';
        $rawText = is_string($raw) ? trim($raw) : '';

        if ($role === 'sifra' || $role === 'label') {
            $literal = $rawText !== '' ? $rawText : $display;
            if ($literal === '') {
                return;
            }
            $worksheet->setCellValueExplicit($coordinate, $literal, DataType::TYPE_STRING);

            return;
        }

        $asText = $rawText !== '' ? $rawText : $display;
        if ($role !== 'number' && PredmerSifra::isCellCode($asText)) {
            $worksheet->setCellValueExplicit($coordinate, $asText, DataType::TYPE_STRING);

            return;
        }

        if (is_int($raw) || is_float($raw)) {
            $worksheet->setCellValue($coordinate, (float) $raw);

            return;
        }

        $number = LocalizedNumber::parse($rawText !== '' ? $rawText : ($display !== '' ? $display : null));
        if ($number !== null) {
            $worksheet->setCellValue($coordinate, $number);

            return;
        }

        $literal = $rawText !== '' ? $rawText : $display;
        if ($literal === '') {
            return;
        }
        $worksheet->setCellValueExplicit($coordinate, $literal, DataType::TYPE_STRING);
    }

    /**
     * Šifra i natpisi ostaju tekst. Redni broj, količina i cena idu kao broj.
     *
     * @return array<int, string>
     */
    private function columnRoles(OfferComparison $comparison, string $file, string $sheet): array
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $grids = is_array($meta['excel_grids'] ?? null) ? $meta['excel_grids'] : [];
        $grid = is_array($grids[trim($file).'||'.trim($sheet)] ?? null) ? $grids[trim($file).'||'.trim($sheet)] : [];
        $headers = is_array($grid['headers'] ?? null) ? array_values($grid['headers']) : [];
        $roles = [];
        foreach ($headers as $index => $header) {
            $label = PredmerHeaderColumns::scalarLabel($header);
            $field = PredmerHeaderColumns::field($label);
            $kind = PredmerHeaderColumns::kind($label);
            if ($field === 'sifra') {
                $roles[(int) $index] = 'sifra';
            } elseif (in_array($field, ['kolicina', 'cena', 'ukupno', 'redni_broj'], true)
                || in_array($kind, ['kolicina', 'cena', 'cena_rad', 'cena_materijal', 'ukupno', 'redni_broj'], true)
                || PredmerHeaderColumns::isUnitPriceKind($kind)) {
                $roles[(int) $index] = 'number';
            } elseif (in_array($field, ['opis', 'jm', 'isporuka'], true) || in_array($kind, ['opis', 'jm', 'isporuka'], true)) {
                $roles[(int) $index] = 'label';
            }
        }
        $columnKey = trim($file).'||'.trim($sheet);
        $choices = is_array($meta['value_columns'] ?? null) ? $meta['value_columns'] : [];
        $choice = is_array($choices[$columnKey] ?? null) ? $choices[$columnKey] : [];
        $explicit = is_array($choice['explicit'] ?? null) ? $choice['explicit'] : [];
        foreach (['kolicina', 'ukupno', 'cena', 'cena_rad', 'cena_materijal'] as $role) {
            if (! in_array($role, $explicit, true) || ! isset($choice[$role]) || $choice[$role] === '' || $choice[$role] === null) {
                continue;
            }
            $roles[(int) $choice[$role]] = 'number';
        }
        if (in_array('jm', $explicit, true) && isset($choice['jm']) && $choice['jm'] !== '' && $choice['jm'] !== null) {
            $roles[(int) $choice['jm']] = 'label';
        }
        if ($headers !== [] && ! isset($roles[0])) {
            $firstKind = PredmerHeaderColumns::kind(PredmerHeaderColumns::scalarLabel($headers[0]));
            $firstField = PredmerHeaderColumns::field(PredmerHeaderColumns::scalarLabel($headers[0]));
            if ($firstField !== 'redni_broj'
                && ! in_array($firstKind, ['kolicina', 'cena', 'cena_rad', 'cena_materijal', 'ukupno'], true)
                && ! PredmerHeaderColumns::isUnitPriceKind($firstKind)) {
                $roles[0] = 'sifra';
            }
        }

        return $roles;
    }

    /**
     * @param  array<string, mixed>  $stored
     * @return array<string, array<int, array<int, string>>>
     */
    private function formulasByRow(array $stored): array
    {
        $bySheet = [];
        foreach ($stored as $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $title = $this->sheetTitle((string) ($grid['sheet'] ?? ''));
            if ($title === '') {
                continue;
            }
            $cells = is_array($grid['cells'] ?? null) ? $grid['cells'] : [];
            foreach ($cells as $coord => $cell) {
                if (! is_array($cell)) {
                    continue;
                }
                $formula = is_string($cell['f'] ?? null) ? ltrim($cell['f']) : '';
                if (! str_starts_with($formula, '=')) {
                    continue;
                }
                $row = (int) ($cell['r'] ?? 0);
                $index = (int) ($cell['i'] ?? -1);
                if ($row < 1 || $index < 0) {
                    try {
                        [$index, $row] = Coordinate::indexesFromString((string) $coord);
                        $index--;
                    } catch (\Throwable) {
                        continue;
                    }
                }
                if ($row < 1 || $index < 0) {
                    continue;
                }
                $bySheet[$title][$row][$index] = $formula;
            }
        }

        return $bySheet;
    }

    /**
     * @param  array<int, string>  $values
     */
    private function rememberSheetFormula(string $sheet, int $row, array $values): void
    {
        if ($sheet === '' || $row < 1) {
            return;
        }
        foreach ($values as $index => $raw) {
            if (! is_numeric($raw)) {
                continue;
            }
            $this->sheetFormulaValues[$sheet][$row][(int) $index] = (string) $raw;
        }
    }

    private function columnAddress(int $index, int $row): string
    {
        if ($row < 1 || $index < 0) {
            return '';
        }
        try {
            return Coordinate::stringFromColumnIndex($index + 1).$row;
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * @return array{cena: ?int, ukupno: ?int, kolicina: ?int}
     */
    private function priceColumnsForSheet(OfferComparison $comparison, string $sheet): array
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $grids = is_array($meta['excel_grids'] ?? null) ? $meta['excel_grids'] : [];
        $wanted = $this->sheetTitle($sheet);
        foreach ($grids as $grid) {
            if (! is_array($grid)) {
                continue;
            }
            if ($this->sheetTitle((string) ($grid['sheet'] ?? '')) !== $wanted) {
                continue;
            }

            return $this->priceColumns($comparison, (string) ($grid['file'] ?? ''), (string) ($grid['sheet'] ?? ''));
        }

        return ['cena' => null, 'ukupno' => null, 'kolicina' => null];
    }

    /**
     * Kolone koje formule sabiraju ili množe. Vredi za svaki sheet, uključujući referencu na drugi sheet.
     * Kriterijum SUMIF ostaje tekst, da se šifra ne pretvori u broj.
     *
     * @param  array<string, array<int, array<int, string>>>  $formulaIndex
     * @return array<string, array<int, true>>
     */
    private function numericColumns(array $formulaIndex): array
    {
        $columns = [];
        foreach ($formulaIndex as $sheet => $rows) {
            foreach ($rows as $formulas) {
                foreach ($formulas as $formula) {
                    if (! is_string($formula)) {
                        continue;
                    }
                    foreach ($this->numericRefs($formula, (string) $sheet) as [$target, $index]) {
                        if ($target !== '' && $index >= 0) {
                            $columns[$target][$index] = true;
                        }
                    }
                }
            }
        }

        return $columns;
    }

    /**
     * @param  array<string, array<int, true>>  $columns
     * @param  array<string, mixed>  $namesByFile
     */
    private function addNamedRangeColumns(array &$columns, array $namesByFile): void
    {
        foreach ($namesByFile as $fileNames) {
            if (! is_array($fileNames)) {
                continue;
            }
            foreach ($fileNames as $defined) {
                if (! is_array($defined)) {
                    continue;
                }
                $value = trim((string) ($defined['v'] ?? ''));
                if ($value === '' || $value === '#REF!') {
                    continue;
                }
                foreach ($this->columnsInExpr($value, '') as [$target, $index]) {
                    if ($target !== '' && $index >= 0) {
                        $columns[$target][$index] = true;
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, array<int, array<int, string>>>  $formulaIndex
     * @param  array<string, mixed>  $namesByFile
     * @param  array<string, Worksheet>  $sheets
     */
    private function rememberMissingSheets(array $formulaIndex, array $namesByFile, array $sheets): void
    {
        $known = [];
        foreach ($sheets as $title => $worksheet) {
            $known[mb_strtolower((string) $title)] = true;
            if ($worksheet instanceof Worksheet) {
                $known[mb_strtolower($worksheet->getTitle())] = true;
            }
        }
        $wanted = [];
        foreach ($formulaIndex as $sheet => $rows) {
            if (! is_array($rows)) {
                continue;
            }
            foreach ($rows as $formulas) {
                if (! is_array($formulas)) {
                    continue;
                }
                foreach ($formulas as $formula) {
                    if (! is_string($formula)) {
                        continue;
                    }
                    foreach ($this->columnsInExpr($formula, (string) $sheet) as [$target]) {
                        if ($target !== '' && mb_strtolower($target) !== mb_strtolower((string) $sheet)) {
                            $wanted[$target] = true;
                        }
                    }
                }
            }
        }
        foreach ($namesByFile as $fileNames) {
            if (! is_array($fileNames)) {
                continue;
            }
            foreach ($fileNames as $defined) {
                if (! is_array($defined)) {
                    continue;
                }
                $value = trim((string) ($defined['v'] ?? ''));
                if ($value === '' || $value === '#REF!') {
                    continue;
                }
                foreach ($this->columnsInExpr($value, '') as [$target]) {
                    if ($target !== '') {
                        $wanted[$target] = true;
                    }
                }
            }
        }
        foreach (array_keys($wanted) as $target) {
            if (! isset($known[mb_strtolower((string) $target)])) {
                $this->rememberError('Sheet „'.$target.'” nije učitan, pa formula ne vidi njegove vrednosti.');
            }
        }
    }

    private function cachedFormulaNumber(string $sheet, string $coord): ?float
    {
        $coord = strtoupper($coord);
        $cached = $this->cachedFormulaNumbers[$sheet][$coord] ?? null;
        if (is_int($cached) || is_float($cached)) {
            return (float) $cached;
        }
        $wanted = $this->sheetKey($sheet);
        foreach ($this->cachedFormulaNumbers as $title => $cells) {
            if (! is_array($cells) || $this->sheetKey((string) $title) !== $wanted) {
                continue;
            }
            $cached = $cells[$coord] ?? null;
            if (is_int($cached) || is_float($cached)) {
                return (float) $cached;
            }
        }

        return null;
    }

    /**
     * ='3-Hidrotehnika'!D170:D170 i ='1-Arhitektura i gradjevina'!D274:E274
     * na rekapitulaciji postaju broj iz te ćelije. Opseg od dve kolone inače ostane 0.
     *
     * @param  array<string, Worksheet>  $sheets
     */
    private function pinCrossSheetReferences(Spreadsheet $spreadsheet, array $sheets): void
    {
        $titles = [];
        foreach ($sheets as $title => $worksheet) {
            if ($worksheet instanceof Worksheet) {
                $titles[(string) $title] = (string) $title;
            }
        }
        $pattern = '/^=\s*(?:\'((?:[^\']|\'\')*)\'|([^!]+))!(\$?[A-Z]{1,3}\$?\d+(?::\$?[A-Z]{1,3}\$?\d+)?)\s*$/iu';
        foreach ($sheets as $title => $worksheet) {
            if (! $worksheet instanceof Worksheet || ! $this->sheetInFormulaScope((string) $title)) {
                continue;
            }
            foreach ($worksheet->getCellCollection()->getCoordinates() as $coord) {
                try {
                    $cell = $worksheet->getCell($coord);
                } catch (\Throwable) {
                    continue;
                }
                if (! $cell->isFormula()) {
                    continue;
                }
                $formula = ltrim((string) $cell->getValue());
                if ($formula !== '' && ! str_starts_with($formula, '=')) {
                    $formula = '='.$formula;
                }
                if (! preg_match($pattern, $formula, $match)) {
                    continue;
                }
                $token = ($match[1] ?? '') !== '' ? str_replace("''", "'", $match[1]) : trim((string) ($match[2] ?? ''));
                $resolved = $this->resolveSheetToken($token, $titles) ?? $token;
                try {
                    [$formulaColumn] = Coordinate::indexesFromString((string) $coord);
                } catch (\Throwable) {
                    continue;
                }
                $number = $this->referencedNumber($sheets, $resolved, str_replace('$', '', (string) $match[3]), (int) $formulaColumn);
                if ($number === null || abs($number) < 0.0000001) {
                    continue;
                }
                $current = null;
                try {
                    $current = $cell->getCalculatedValue();
                } catch (\Throwable) {
                    $current = null;
                }
                $current = $this->firstScalar($current);
                if (is_numeric($current) && abs((float) $current) >= 0.0000001) {
                    continue;
                }
                $worksheet->setCellValue((string) $coord, $number);
            }
        }
        Calculation::getInstance($spreadsheet)->clearCalculationCache();
    }

    /**
     * @param  array<string, Worksheet>  $sheets
     */
    private function referencedNumber(array $sheets, string $sheet, string $range, int $formulaColumn): ?float
    {
        $worksheet = $this->worksheetForTitle($sheets, $sheet);
        if ($range === '') {
            return null;
        }
        if (! $worksheet instanceof Worksheet) {
            return $this->amountFromRangeMemory($sheet, $range, $formulaColumn);
        }
        if (! str_contains($range, ':')) {
            $range .= ':'.$range;
        }
        try {
            [$start, $end] = Coordinate::rangeBoundaries($range);
        } catch (\Throwable) {
            return null;
        }
        $c1 = (int) $start[0];
        $r1 = (int) $start[1];
        $c2 = (int) $end[0];
        $r2 = (int) $end[1];
        if ($c2 < $c1 || $r2 < $r1 || ($r2 - $r1 + 1) * ($c2 - $c1 + 1) > 8) {
            return null;
        }
        $prefer = ($formulaColumn >= $c1 && $formulaColumn <= $c2) ? $formulaColumn : $c1;
        $preferred = null;
        $only = null;
        $nonzero = 0;
        for ($row = $r1; $row <= $r2; $row++) {
            for ($col = $c1; $col <= $c2; $col++) {
                try {
                    $coord = Coordinate::stringFromColumnIndex($col).$row;
                } catch (\Throwable) {
                    continue;
                }
                $number = $this->cellNumber($worksheet, $sheet, $coord);
                if ($col === $prefer && $row === $r1) {
                    $preferred = $number;
                }
                if ($number !== null && abs($number) >= 0.0000001) {
                    $only = $number;
                    $nonzero++;
                }
            }
        }
        if ($preferred !== null && abs($preferred) >= 0.0000001) {
            return $preferred;
        }
        $dominant = $this->rowDominantNumber($sheet, $r1);
        if ($dominant !== null) {
            return $dominant;
        }

        return $nonzero === 1 ? $only : null;
    }

    /**
     * Sačuvani prikaz ćelije, npr. 535.50 ili 4,504.50, i kad formula u toj koloni izađe 0.
     */
    private function indexVisibleNumbers(OfferComparison $comparison): void
    {
        $this->visibleCellNumbers = [];
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $formulaGrids = is_array($meta['excel_formula_grids'] ?? null) ? $meta['excel_formula_grids'] : [];
        foreach ($formulaGrids as $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $sheet = $this->sheetTitle((string) ($grid['sheet'] ?? ''));
            $cells = is_array($grid['cells'] ?? null) ? $grid['cells'] : [];
            foreach ($cells as $coord => $cell) {
                if (! is_array($cell)) {
                    continue;
                }
                $this->rememberVisibleNumber($sheet, strtoupper((string) $coord), $this->cellAmount($cell));
            }
        }
        foreach (['excel_sheet_grids', 'excel_recap_tables'] as $metaKey) {
            $tables = is_array($meta[$metaKey] ?? null) ? $meta[$metaKey] : [];
            foreach ($tables as $key => $table) {
                if (! is_array($table)) {
                    continue;
                }
                $sheet = $this->sheetTitle((string) ($table['sheet'] ?? ''));
                if ($sheet === '' && str_contains((string) $key, '||')) {
                    $sheet = $this->sheetTitle((string) explode('||', (string) $key, 2)[1]);
                }
                foreach (is_array($table['rows'] ?? null) ? $table['rows'] : [] as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $excelRow = (int) ($row['excel_row'] ?? 0);
                    foreach (is_array($row['cells'] ?? null) ? $row['cells'] : [] as $cell) {
                        if (! is_array($cell) || ! empty($cell['skip'])) {
                            continue;
                        }
                        $coord = strtoupper(trim((string) ($cell['a'] ?? '')));
                        $index = isset($cell['i']) ? (int) $cell['i'] : -1;
                        if ($coord === '' && $excelRow > 0 && $index >= 0) {
                            try {
                                $coord = Coordinate::stringFromColumnIndex($index + 1).$excelRow;
                            } catch (\Throwable) {
                                $coord = '';
                            }
                        }
                        if ($coord === '') {
                            continue;
                        }
                        $number = $this->cellAmount($cell);
                        $this->rememberVisibleNumber($sheet, $coord, $number);
                        $span = (int) ($cell['cs'] ?? 1);
                        if ($span < 2 || $number === null) {
                            continue;
                        }
                        try {
                            [$column] = Coordinate::indexesFromString($coord);
                        } catch (\Throwable) {
                            continue;
                        }
                        for ($offset = 1; $offset < $span; $offset++) {
                            try {
                                $covered = Coordinate::stringFromColumnIndex($column + $offset).$excelRow;
                            } catch (\Throwable) {
                                continue;
                            }
                            $this->rememberVisibleNumber($sheet, $covered, $number);
                        }
                    }
                }
            }
        }
    }

    private function rememberVisibleNumber(string $sheet, string $coord, ?float $number): void
    {
        if ($sheet === '' || $coord === '' || $number === null || abs($number) < 0.0000001) {
            return;
        }
        $key = $this->sheetKey($sheet);
        $coord = strtoupper($coord);
        $existing = $this->visibleCellNumbers[$key][$coord] ?? null;
        if ($existing === null || abs($number) > abs((float) $existing)) {
            $this->visibleCellNumbers[$key][$coord] = $number;
        }
    }

    /**
     * Isti način kao za šifru: sačuvani broj ćelije, pa vidljiv tekst.
     * Ćelija šifre se preskače, pa na redu ostaje iznos.
     *
     * @param  array<string, mixed>  $cell
     */
    private function cellAmount(array $cell): ?float
    {
        $text = is_scalar($cell['t'] ?? null) ? trim((string) $cell['t']) : '';
        if ($text === '' && is_string($cell['v'] ?? null)) {
            $text = trim($cell['v']);
        }
        if ($this->isCodeText($text)) {
            return null;
        }
        $fromText = $this->visibleNumber($text);
        if ($fromText !== null && abs($fromText) < 0.0000001) {
            $fromText = null;
        }
        if ($fromText !== null) {
            return $fromText;
        }
        if ((is_int($cell['v'] ?? null) || is_float($cell['v'] ?? null)) && abs((float) $cell['v']) >= 0.0000001) {
            return $this->storedAmount((float) $cell['v']);
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function indexPreparedRows(array $rows): void
    {
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sheet = $this->sheetTitle((string) ($row['sheet'] ?? ''));
            $excelRow = (int) ($row['excel_row'] ?? 0);
            if ($sheet === '' || $excelRow < 1) {
                continue;
            }
            $cells = is_array($row['cells'] ?? null) ? $row['cells'] : [];
            $raw = is_array($row['raw'] ?? null) ? $row['raw'] : [];
            foreach ($cells as $index => $text) {
                if (is_array($text)) {
                    continue;
                }
                $coord = 'V'.((int) $index).'R'.$excelRow;
                $cell = ['t' => is_scalar($text) ? (string) $text : ''];
                if (isset($raw[$index]) && (is_int($raw[$index]) || is_float($raw[$index]))) {
                    $cell['v'] = $raw[$index];
                }
                $this->rememberVisibleNumber($sheet, $coord, $this->cellAmount($cell));
            }
        }
    }

    /**
     * Iznos sa dve decimale, npr. 535.50 ili 4,504.50. Šifra 03 01 00 i 5.2 nisu iznos.
     */
    private function moneyAmount(string $text): ?float
    {
        $compact = str_replace(["\xc2\xa0", "\u{00A0}"], ' ', trim($text));
        if ($compact === '' || $compact === '-' || $this->isCodeText($compact)) {
            return null;
        }
        if (preg_match('/^0?\d{1,2}\.\d{1}$/', str_replace(' ', '', $compact)) === 1) {
            return null;
        }
        $normalized = str_replace(' ', '', $compact);
        $isMoney = preg_match('/^-?\d{1,3}(?:\.\d{3})*,\d{2}$/', $normalized) === 1
            || preg_match('/^-?\d{1,3}(?:,\d{3})*\.\d{2}$/', $normalized) === 1
            || preg_match('/^-?\d+[.,]\d{2}$/', $normalized) === 1;
        if (! $isMoney) {
            return null;
        }
        $parsed = LocalizedNumber::parse($normalized);

        return $parsed !== null && abs($parsed) >= 0.0000001 ? $parsed : null;
    }

    private function isCodeText(string $text): bool
    {
        $compact = str_replace(["\xc2\xa0", "\u{00A0}"], ' ', trim($text));
        $compact = preg_replace('/\s+/u', ' ', $compact) ?? $compact;
        if ($compact === '') {
            return false;
        }
        if (PredmerSifra::isSpacedCode($compact) || PredmerSifra::isCellCode($compact)) {
            return true;
        }

        return preg_match('/^\d{1,2}(?:\.\d{1,2})?(?:\s+\d{1,4})+$/u', $compact) === 1;
    }

    /**
     * Sačuvani broj formule. Cela šifra 30100 i oznaka 5.2 nisu iznos.
     */
    private function storedAmount(float $raw): ?float
    {
        if (abs($raw) < 0.0000001) {
            return null;
        }
        if (abs($raw - round($raw, 2)) > 0.0001) {
            return null;
        }
        $whole = abs($raw - round($raw)) < 0.001;
        $oneDecimal = abs($raw - round($raw, 1)) < 0.0001;
        if (! $whole && $oneDecimal && abs($raw) < 100) {
            return null;
        }

        return $raw;
    }

    private function sameMoneySheet(string $key, string $wanted, string $core): bool
    {
        if ($key === $wanted) {
            return true;
        }

        return mb_strlen($core) >= 4 && $this->sheetCore($key) === $core;
    }

    private function indexedNumber(string $sheet, string $coord): ?float
    {
        $coord = strtoupper($coord);
        $wanted = $this->sheetKey($sheet);
        $core = $this->sheetCore($wanted);
        foreach ($this->visibleCellNumbers as $key => $cells) {
            if (! is_array($cells) || ! $this->sameMoneySheet((string) $key, $wanted, $core)) {
                continue;
            }
            $number = $cells[$coord] ?? null;
            if (is_numeric($number) && abs((float) $number) >= 0.0000001) {
                return (float) $number;
            }
        }

        return null;
    }

    private function rowDominantNumber(string $sheet, int $row): ?float
    {
        if ($row < 1) {
            return null;
        }
        $numbers = [];
        $wanted = $this->sheetKey($sheet);
        $core = $this->sheetCore($wanted);
        foreach ($this->visibleCellNumbers as $key => $cells) {
            if (! is_array($cells) || ! $this->sameMoneySheet((string) $key, $wanted, $core)) {
                continue;
            }
            foreach ($cells as $coord => $number) {
                if (! preg_match('/(\d+)$/', (string) $coord, $match) || (int) $match[1] !== $row) {
                    continue;
                }
                if (! is_numeric($number) || abs((float) $number) < 0.0000001) {
                    continue;
                }
                $numbers[] = (float) $number;
            }
        }
        if ($numbers === []) {
            return null;
        }
        $unique = [];
        foreach ($numbers as $number) {
            $unique[number_format($number, 2, '.', '')] = $number;
        }
        $numbers = array_values($unique);
        usort($numbers, fn (float $a, float $b): int => abs($b) <=> abs($a));

        return $numbers[0];
    }

    private function cellNumber(Worksheet $worksheet, string $sheet, string $coord): ?float
    {
        $coord = strtoupper($coord);
        $indexed = $this->indexedNumber($sheet, $coord);
        if ($indexed !== null) {
            return $indexed;
        }
        $cached = $this->cachedFormulaNumber($sheet, $coord);
        if ($cached !== null) {
            $cached = $this->storedAmount($cached);
            if ($cached !== null) {
                return $cached;
            }
        }
        try {
            $cell = $worksheet->getCell($coord);
        } catch (\Throwable) {
            return null;
        }
        $value = $cell->getValue();
        if (is_int($value) || is_float($value)) {
            return $this->storedAmount((float) $value);
        }
        if (is_string($value) && ! str_starts_with(ltrim($value), '=')) {
            $parsed = $this->moneyAmount($value);
            if ($parsed !== null && abs($parsed) >= 0.0000001) {
                return $parsed;
            }
        }
        if ($cell->isFormula()) {
            try {
                $calculated = $this->oneNumber($cell->getCalculatedValue());
            } catch (\Throwable) {
                $calculated = null;
            }
            if ($calculated !== null) {
                return $this->storedAmount($calculated);
            }
        }
        try {
            $shown = $this->moneyAmount(trim((string) $cell->getFormattedValue()));
        } catch (\Throwable) {
            $shown = null;
        }

        return ($shown !== null && abs($shown) >= 0.0000001) ? $shown : null;
    }

    private function oneNumber(mixed $calculated): ?float
    {
        if (is_array($calculated)) {
            $numbers = [];
            array_walk_recursive($calculated, function ($item) use (&$numbers): void {
                if (is_int($item) || is_float($item) || (is_string($item) && is_numeric($item))) {
                    $numbers[] = (float) $item;
                }
            });
            if (count($numbers) !== 1) {
                return null;
            }
            $calculated = $numbers[0];
        }
        if (is_int($calculated) || is_float($calculated) || (is_string($calculated) && is_numeric($calculated))) {
            return (float) $calculated;
        }

        return null;
    }

    private function crossSheetAmount(string $formula, int $columnIndex): ?float
    {
        $pattern = '/^=\s*(?:\'((?:[^\']|\'\')*)\'|([^!]+))!(\$?[A-Z]{1,3}\$?\d+(?::\$?[A-Z]{1,3}\$?\d+)?)\s*$/iu';
        if (! preg_match($pattern, ltrim($formula), $match) || $this->calcSheets === []) {
            return null;
        }
        $token = ($match[1] ?? '') !== '' ? str_replace("''", "'", $match[1]) : trim((string) ($match[2] ?? ''));
        $titles = [];
        foreach ($this->calcSheets as $title => $worksheet) {
            if ($worksheet instanceof Worksheet) {
                $titles[(string) $title] = (string) $title;
            }
        }
        $resolved = $this->resolveSheetToken($token, $titles) ?? $token;
        $range = str_replace('$', '', (string) $match[3]);
        $fromMemory = $this->amountFromRangeMemory($resolved, $range, $columnIndex + 1);
        if ($fromMemory !== null) {
            return $fromMemory;
        }

        return $this->referencedNumber($this->calcSheets, $resolved, $range, $columnIndex + 1);
    }

    private function amountFromRangeMemory(string $sheet, string $range, int $formulaColumn): ?float
    {
        $range = str_replace('$', '', $range);
        if (! preg_match('/^([A-Z]{1,3})(\d+)(?::([A-Z]{1,3})(\d+))?/i', $range, $match)) {
            return null;
        }
        try {
            $startColumn = Coordinate::columnIndexFromString(strtoupper($match[1]));
            $endColumn = isset($match[3]) && $match[3] !== ''
                ? Coordinate::columnIndexFromString(strtoupper($match[3]))
                : $startColumn;
        } catch (\Throwable) {
            return null;
        }
        $row = (int) $match[2];
        $column = ($formulaColumn >= $startColumn && $formulaColumn <= $endColumn) ? $formulaColumn : $startColumn;
        $saved = $this->calculatedSheetNumber($sheet, $column - 1, $row);
        if ($saved !== null) {
            return $saved;
        }
        try {
            $coord = Coordinate::stringFromColumnIndex($column).$row;
        } catch (\Throwable) {
            $coord = '';
        }
        if ($coord !== '') {
            $indexed = $this->indexedNumber($sheet, $coord);
            if ($indexed !== null) {
                return $indexed;
            }
        }

        return $this->rowDominantNumber($sheet, $row);
    }

    private function calculatedSheetNumber(string $sheet, int $columnIndex, int $row): ?float
    {
        if ($row < 1 || $columnIndex < 0) {
            return null;
        }
        $wanted = $this->sheetKey($sheet);
        $core = $this->sheetCore($wanted);
        foreach ($this->sheetFormulaValues as $title => $rows) {
            if (! is_array($rows) || ! $this->sameMoneySheet($this->sheetKey((string) $title), $wanted, $core)) {
                continue;
            }
            $raw = $rows[$row][$columnIndex] ?? null;
            if (is_numeric($raw) && abs((float) $raw) >= 0.0000001) {
                return (float) $raw;
            }
        }

        return null;
    }

    private function firstScalar(mixed $calculated): mixed
    {
        if (! is_array($calculated)) {
            return $calculated;
        }
        if (count($calculated) !== 1) {
            return null;
        }
        $one = reset($calculated);

        return is_array($one) ? (count($one) === 1 ? reset($one) : null) : $one;
    }

    private function isDecimalPrice(string $literal): bool
    {
        $compact = str_replace(["\xc2\xa0", "\u{00A0}", ' '], '', trim($literal));

        return preg_match('/^\d{1,3}(?:\.\d{3})*,\d{1,2}$/', $compact) === 1
            || preg_match('/^\d+,\d{1,2}$/', $compact) === 1;
    }

    private function asFormulaNumber(mixed $raw, string $literal): ?float
    {
        if (is_int($raw) || is_float($raw)) {
            return (float) $raw;
        }
        if ($literal === '' || $this->isCodeText($literal)) {
            return null;
        }
        if (preg_match('/^\d{1,4}(?:\.\d{1,4}){2,}(?:,\d{2})?$/u', $literal) === 1) {
            return null;
        }
        if (is_string($raw) && $literal === trim($raw) && is_numeric($raw) && ! PredmerSifra::isCellCode($raw)) {
            return (float) $raw;
        }

        return LocalizedNumber::parse($literal);
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function numericRefs(string $formula, string $sheet): array
    {
        $body = ltrim($formula);
        if (! str_starts_with($body, '=')) {
            return [];
        }
        $body = substr($body, 1);
        if (preg_match('/^SUMIF\s*\((.*)\)\s*$/is', $body, $match)) {
            $args = $this->splitFormulaArgs($match[1]);

            return $this->columnsInExpr($args[2] ?? ($args[0] ?? ''), $sheet);
        }
        if (preg_match('/^SUMIFS\s*\((.*)\)\s*$/is', $body, $match)) {
            $args = $this->splitFormulaArgs($match[1]);

            return $this->columnsInExpr($args[0] ?? '', $sheet);
        }

        $stripped = preg_replace('/"(?:[^"]|"")*"/', '', $body) ?? $body;

        return $this->columnsInExpr($stripped, $sheet);
    }

    /**
     * @return list<string>
     */
    private function splitFormulaArgs(string $args): array
    {
        $parts = [];
        $buffer = '';
        $depth = 0;
        $length = strlen($args);
        for ($i = 0; $i < $length; $i++) {
            $char = $args[$i];
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth = max(0, $depth - 1);
            } elseif ($char === ',' && $depth === 0) {
                $parts[] = trim($buffer);
                $buffer = '';
                continue;
            }
            $buffer .= $char;
        }
        if (trim($buffer) !== '') {
            $parts[] = trim($buffer);
        }

        return $parts;
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function columnsInExpr(string $expr, string $defaultSheet): array
    {
        $out = [];
        $pattern = "/(?:(?:'((?:[^']|'')*)'|([\\p{L}_][\\p{L}\\p{N}_.\\-]*))!)?\\$?([A-Z]{1,3})\\$?(\\d+)?/iu";
        if (! preg_match_all($pattern, $expr, $matches, PREG_OFFSET_CAPTURE)) {
            return [];
        }
        foreach ($matches[0] as $i => $full) {
            $token = (string) $full[0];
            $offset = (int) $full[1];
            $next = substr($expr, $offset + strlen($token), 1);
            if ($next === '(') {
                continue;
            }
            $quoted = (string) ($matches[1][$i][0] ?? '');
            $bare = (string) ($matches[2][$i][0] ?? '');
            $letters = strtoupper((string) ($matches[3][$i][0] ?? ''));
            if ($letters === '') {
                continue;
            }
            try {
                $index = Coordinate::columnIndexFromString($letters) - 1;
            } catch (\Throwable) {
                continue;
            }
            $refSheet = $quoted !== '' ? str_replace("''", "'", $quoted) : $bare;
            $target = $refSheet !== '' ? $this->sheetTitle($refSheet) : $defaultSheet;
            $out[] = [$target, $index];
        }

        return $out;
    }

    private function formulaOwnsTotal(string $formula): bool
    {
        if ($formula === '' || ! str_starts_with($formula, '=')) {
            return false;
        }
        if (preg_match('/\bSUM(?:IF)?\s*\(/i', $formula) === 1 || str_contains($formula, '!')) {
            return true;
        }

        return str_contains($formula, '*');
    }

    /**
     * Jedinična cena ide u ćeliju koju formula reda množi, na kom god sheetu.
     *
     * @param  array<string, array<int, array<int, string>>>  $formulaIndex
     * @return list<string>
     */
    private function productPriceCells(array $formulaIndex, string $sheet, int $excelRow, ?int $cenaIndex, ?int $kolicinaIndex): array
    {
        $coords = [];
        foreach ($formulaIndex[$sheet][$excelRow] ?? [] as $formula) {
            if (! is_string($formula) || ! str_contains($formula, '*')) {
                continue;
            }
            if (! preg_match_all('/\$?([A-Z]{1,3})\$?'.$excelRow.'\b/i', $formula, $matches)) {
                continue;
            }
            $cols = [];
            foreach ($matches[1] as $letters) {
                try {
                    $cols[] = Coordinate::columnIndexFromString(strtoupper((string) $letters)) - 1;
                } catch (\Throwable) {
                    continue;
                }
            }
            $cols = array_values(array_unique($cols));
            if (count($cols) !== 2) {
                continue;
            }
            $priceCol = null;
            if ($kolicinaIndex !== null && in_array($kolicinaIndex, $cols, true)) {
                foreach ($cols as $col) {
                    if ($col !== $kolicinaIndex) {
                        $priceCol = $col;
                    }
                }
            } elseif ($cenaIndex !== null && in_array($cenaIndex, $cols, true)) {
                $priceCol = $cenaIndex;
            }
            if ($priceCol === null) {
                continue;
            }
            try {
                $coords[] = Coordinate::stringFromColumnIndex($priceCol + 1).$excelRow;
            } catch (\Throwable) {
                continue;
            }
        }

        return array_values(array_unique($coords));
    }

    /**
     * @param  array<string, Worksheet>  $sheets
     * @param  array<string, array<int, array<int, string>>>  $formulaIndex
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, array<int, array<int, true>>>|null  $only
     * @return array<string, array<int, string>>
     */
    private function evaluateStoredFormulas(array $sheets, array $formulaIndex, array $rows, ?array $only = null): array
    {
        foreach ($sheets as $worksheet) {
            $parent = $worksheet->getParent();
            if ($parent instanceof Spreadsheet) {
                Calculation::getInstance($parent)->clearCalculationCache();
            }
            break;
        }
        $formulaColumns = [];
        foreach ($sheets as $title => $worksheet) {
            if (! $worksheet instanceof Worksheet || ! $this->sheetInFormulaScope((string) $title)) {
                continue;
            }
            if ($only !== null && ! $this->onlyTouchesSheet($only, (string) $title)) {
                continue;
            }
            $formulaColumns[$this->sheetKey((string) $title)] = $this->formulaColumnsOnSheet($worksheet);
        }
        $out = [];
        $seenRows = [];
        foreach ($rows as $row) {
            $worksheet = $sheets[$row['sheet']] ?? null;
            if (! $worksheet instanceof Worksheet) {
                continue;
            }
            $excelRow = (int) ($row['excel_row'] ?? 0);
            $sheetName = (string) ($row['sheet'] ?? '');
            if ($only !== null && ! isset($only[$sheetName][$excelRow])) {
                continue;
            }
            $seenRows[$sheetName][$excelRow] = true;
            $merged = is_array($row['formulas'] ?? null) ? $row['formulas'] : [];
            foreach ($formulaIndex[$sheetName][$excelRow] ?? [] as $index => $formula) {
                $merged[(int) $index] = $formula;
            }
            if ($only !== null) {
                $merged = array_intersect_key($merged, $only[$sheetName][$excelRow]);
            }
            $row['formulas'] = $merged;
            $row['formula_columns'] = $formulaColumns[$this->sheetKey($sheetName)][$excelRow] ?? [];
            $values = $this->calculatedFormulas($worksheet, $row);
            $this->rememberSheetFormula((string) $row['sheet'], $excelRow, $values);
            if ($row['match_key'] !== '' && $values !== []) {
                $out[$row['match_key']] = $values;
            }
        }
        foreach ($formulaIndex as $sheet => $byRow) {
            $worksheet = $sheets[$sheet] ?? null;
            if (! $worksheet instanceof Worksheet || ! is_array($byRow)) {
                continue;
            }
            foreach ($byRow as $excelRow => $formulas) {
                if (isset($seenRows[$sheet][(int) $excelRow]) || ! is_array($formulas)) {
                    continue;
                }
                if ($only !== null) {
                    if (! isset($only[$sheet][(int) $excelRow])) {
                        continue;
                    }
                    $formulas = array_intersect_key($formulas, $only[$sheet][(int) $excelRow]);
                    if ($formulas === []) {
                        continue;
                    }
                }
                $values = $this->calculatedFormulas($worksheet, [
                    'sheet' => $sheet,
                    'excel_row' => (int) $excelRow,
                    'formulas' => $formulas,
                    'formula_columns' => $formulaColumns[$this->sheetKey((string) $sheet)][(int) $excelRow] ?? [],
                    'cells' => [],
                    'cena' => null,
                    'cena_index' => null,
                    'match_key' => '',
                ]);
                $this->rememberSheetFormula($sheet, (int) $excelRow, $values);
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $sheetRow
     * @return array<int, string>
     */
    private function calculatedFormulas(Worksheet $worksheet, array $sheetRow): array
    {
        $values = [];
        $any = false;
        $cenaIndex = $sheetRow['cena_index'];
        $ukupnoIndex = $sheetRow['ukupno_index'] ?? null;
        $excelRow = (int) ($sheetRow['excel_row'] ?? 0);
        $formulas = is_array($sheetRow['formulas'] ?? null) ? $sheetRow['formulas'] : [];
        $indexes = [];
        foreach ($formulas as $index => $formula) {
            $formula = is_string($formula) ? ltrim($formula) : '';
            if (str_starts_with($formula, '=')) {
                $indexes[(int) $index] = true;
            }
        }
        foreach (is_array($sheetRow['formula_columns'] ?? null) ? $sheetRow['formula_columns'] : [] as $index => $on) {
            if ($on) {
                $indexes[(int) $index] = true;
            }
        }
        if ($indexes === [] || $excelRow < 1) {
            return [];
        }
        ksort($indexes);
        foreach (array_keys($indexes) as $index) {
            $formula = $formulas[$index] ?? '';
            $formula = is_string($formula) ? ltrim($formula) : '';
            try {
                $coord = Coordinate::stringFromColumnIndex(((int) $index) + 1).$excelRow;
            } catch (\Throwable) {
                continue;
            }
            if (! $worksheet->getCellCollection()->has($coord)) {
                continue;
            }
            try {
                $cell = $worksheet->getCell($coord);
            } catch (\Throwable) {
                continue;
            }
            if (! str_starts_with($formula, '=')) {
                try {
                    if ($cell->isFormula()) {
                        $formula = ltrim((string) $cell->getValue());
                        if ($formula !== '' && ! str_starts_with($formula, '=')) {
                            $formula = '='.$formula;
                        }
                    }
                } catch (\Throwable) {
                    $formula = '';
                }
            }
            $ownsTotal = $this->formulaOwnsTotal($formula);
            $isTotalColumn = $ukupnoIndex !== null && $ukupnoIndex !== '' && (int) $index === (int) $ukupnoIndex;
            if (! str_starts_with($formula, '=') || (! $ownsTotal && ! $isTotalColumn && $cenaIndex !== null && (int) $index === (int) $cenaIndex && $sheetRow['cena'] !== null)) {
                continue;
            }
            $address = $this->cellAddress($sheetRow, $index);
            try {
                $calculated = $cell->getCalculatedValue();
            } catch (\Throwable $e) {
                $pinned = str_contains($formula, '!') ? $this->crossSheetAmount($formula, (int) $index) : null;
                if ($pinned !== null && abs($pinned) >= 0.0000001) {
                    try {
                        $worksheet->setCellValue($coord, $pinned);
                    } catch (\Throwable) {
                    }
                    $values[$index] = (string) $pinned;
                    $any = true;
                    continue;
                }
                $cached = $this->cachedFormulaNumber((string) ($sheetRow['sheet'] ?? ''), $coord);
                if ($cached !== null) {
                    $values[$index] = (string) $cached;
                    $any = true;
                    continue;
                }
                $this->rememberError($address.': '.$e->getMessage().' — '.$formula);
                continue;
            }
            $scalar = $this->oneNumber($calculated);
            if (($scalar === null || abs($scalar) < 0.0000001) && str_contains($formula, '!')) {
                $pinned = $this->crossSheetAmount($formula, (int) $index);
                if ($pinned !== null && abs($pinned) >= 0.0000001) {
                    $scalar = $pinned;
                    try {
                        $worksheet->setCellValue($coord, $pinned);
                    } catch (\Throwable) {
                    }
                }
            }
            $calculated = $scalar;
            if (is_int($calculated) || is_float($calculated) || (is_string($calculated) && is_numeric($calculated))) {
                if (abs((float) $calculated) < 0.0000001) {
                    if (str_contains($formula, '!')) {
                        continue;
                    }
                    $cached = $this->cachedFormulaNumber((string) ($sheetRow['sheet'] ?? ''), $coord);
                    if ($cached !== null) {
                        $calculated = $cached;
                    }
                }
                $values[$index] = (string) $calculated;
                $any = true;
                continue;
            }
            if (is_string($calculated)) {
                $trimmed = trim($calculated);
                $compact = str_replace(["\xc2\xa0", "\u{00A0}", ' '], '', $trimmed);
                $decimalPrice = preg_match('/^\d{1,3}(?:\.\d{3})*,\d{1,2}$/', $compact) === 1
                    || preg_match('/^\d+,\d{1,2}$/', $compact) === 1;
                $parsed = ($decimalPrice || ! PredmerSifra::isCellCode($trimmed)) ? LocalizedNumber::parse($trimmed) : null;
                if ($parsed !== null) {
                    $values[$index] = (string) $parsed;
                    $any = true;
                    continue;
                }
                if (str_starts_with($trimmed, '#')) {
                    $cached = $this->cachedFormulaNumber((string) ($sheetRow['sheet'] ?? ''), $coord);
                    if ($cached !== null) {
                        $values[$index] = (string) $cached;
                        $any = true;
                        continue;
                    }
                    $this->rememberError($address.': '.$trimmed.' — '.$formula);
                }
            }
        }

        return $any ? $values : [];
    }

    /**
     * Jedinična bez formule ostaje upisana cena. Kolona ukupno i formula zbira se prikazuju.
     *
     * @param  array{cena: ?int, ukupno: ?int, kolicina: ?int}  $priceColumns
     */
    private function skipUnitPricePaint(array $priceColumns, int $index): bool
    {
        if ($priceColumns['cena'] === null || $index !== (int) $priceColumns['cena']) {
            return false;
        }

        return $priceColumns['ukupno'] === null || $index !== (int) $priceColumns['ukupno'];
    }

    /**
     * @param  array<string, mixed>  $sheetRow
     */
    private function cellAddress(array $sheetRow, int $index): string
    {
        $sheet = (string) ($sheetRow['sheet'] ?? '');
        $row = (int) ($sheetRow['excel_row'] ?? 0);
        try {
            $coord = Coordinate::stringFromColumnIndex($index + 1).$row;
        } catch (\Throwable) {
            $coord = 'C'.($index + 1).'R'.$row;
        }

        return $sheet !== '' ? $sheet.'!'.$coord : $coord;
    }

    private function rememberError(string $message): void
    {
        $message = trim($message);
        if ($message === '' || count($this->errors) >= 40 || in_array($message, $this->errors, true)) {
            return;
        }
        $this->errors[] = $message;
    }

    /**
     * @return array{cena: ?int, ukupno: ?int, kolicina: ?int}
     */
    private function priceColumns(OfferComparison $comparison, string $file, string $sheet): array
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $grids = is_array($meta['excel_grids'] ?? null) ? $meta['excel_grids'] : [];
        $choices = is_array($meta['value_columns'] ?? null) ? $meta['value_columns'] : [];
        $key = trim($file).'||'.trim($sheet);
        $grid = is_array($grids[$key] ?? null) ? $grids[$key] : [];
        $choice = is_array($choices[$key] ?? null) ? $choices[$key] : [];
        $headers = is_array($grid['headers'] ?? null) ? array_values($grid['headers']) : [];

        $cena = $this->columnIndex($choice, 'cena', $grid['cena_index'] ?? null, $headers, 'cena');
        $ukupno = $this->columnIndex($choice, 'ukupno', $grid['ukupno_index'] ?? null, $headers, 'ukupno');
        $kolicina = $this->columnIndex($choice, 'kolicina', null, $headers, 'kolicina');
        // Uvoz ponekad obe cene zalepi na kolonu ukupno. Formula množi „jed. cena”, ne zbir.
        if ($cena !== null && $ukupno !== null && (int) $cena === (int) $ukupno) {
            foreach ($headers as $index => $header) {
                if ((int) $index === (int) $ukupno) {
                    continue;
                }
                $headerKind = PredmerHeaderColumns::kind(PredmerHeaderColumns::scalarLabel($header));
                if (in_array($headerKind, ['cena', 'cena_rad', 'cena_materijal'], true)) {
                    $cena = (int) $index;
                    break;
                }
            }
        }

        return ['cena' => $cena, 'ukupno' => $ukupno, 'kolicina' => $kolicina];
    }

    /**
     * @param  array<string, mixed>  $choice
     * @param  list<mixed>  $headers
     */
    private function columnIndex(array $choice, string $choiceKey, mixed $fallback, array $headers, string $kind): ?int
    {
        if (isset($choice[$choiceKey]) && $choice[$choiceKey] !== '' && $choice[$choiceKey] !== null) {
            return (int) $choice[$choiceKey];
        }
        if ($fallback !== null && $fallback !== '') {
            return (int) $fallback;
        }
        foreach ($headers as $index => $header) {
            if (PredmerHeaderColumns::kind(PredmerHeaderColumns::scalarLabel($header)) === $kind) {
                return (int) $index;
            }
        }

        return null;
    }

    private function rewriteFormulaSheets(string $formula): string
    {
        $map = $this->titleMap;
        uksort($map, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        foreach ($map as $from => $to) {
            if ($from === '' || $from === $to) {
                continue;
            }
            $quotedTo = "'".str_replace("'", "''", $to)."'!";
            $formula = str_replace("'".str_replace("'", "''", $from)."'!", $quotedTo, $formula);
            $formula = preg_replace(
                '/(?<![\'\p{L}\p{N}_])'.preg_quote($from, '/').'!/u',
                $quotedTo,
                $formula
            ) ?? $formula;
        }

        return $formula;
    }

    /**
     * Formule sa vidljive kopije rekapitulacije ulaze u obračun i kad formula-grid nema tu ćeliju.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    private function mergeRecapCopyFormulas(OfferComparison $comparison, array $stored): array
    {
        $copies = [];
        foreach (['excel_sheet_grids', 'excel_recap_tables'] as $metaKey) {
            $grids = is_array($comparison->meta[$metaKey] ?? null) ? $comparison->meta[$metaKey] : [];
            foreach ($grids as $gridKey => $grid) {
                if (! is_array($grid)) {
                    continue;
                }
                $sheet = $this->sheetTitle((string) ($grid['sheet'] ?? ''));
                if ($sheet === '' && str_contains((string) $gridKey, '||')) {
                    $sheet = $this->sheetTitle((string) explode('||', (string) $gridKey, 2)[1]);
                }
                if ($sheet === '' || ! $this->sheetIsRecap($comparison, $sheet) || ! is_array($grid['rows'] ?? null)) {
                    continue;
                }
                $copies[$this->sheetKey($sheet)] = ['sheet' => $sheet, 'grid' => $grid];
            }
        }
        if ($copies === []) {
            return $stored;
        }

        $indexBySheet = [];
        foreach ($stored as $index => $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $sheet = $this->sheetTitle((string) ($grid['sheet'] ?? ''));
            if ($sheet === '') {
                continue;
            }
            $indexBySheet[$this->sheetKey($sheet)] ??= $index;
        }

        foreach ($copies as $key => $copy) {
            $cells = $this->formulaCellsFromCopy($copy['grid']);
            if ($cells === []) {
                continue;
            }
            if (! isset($indexBySheet[$key])) {
                $stored[] = ['sheet' => $copy['sheet'], 'cells' => $cells];
                $indexBySheet[$key] = array_key_last($stored);

                continue;
            }
            $gridIndex = $indexBySheet[$key];
            $existing = is_array($stored[$gridIndex]['cells'] ?? null) ? $stored[$gridIndex]['cells'] : [];
            foreach ($cells as $coord => $cell) {
                $current = is_array($existing[$coord] ?? null) ? $existing[$coord] : null;
                $currentFormula = is_string($current['f'] ?? null) ? ltrim($current['f']) : '';
                if (str_starts_with($currentFormula, '=')) {
                    continue;
                }
                $existing[$coord] = array_merge($current ?? [], $cell);
            }
            $stored[$gridIndex]['cells'] = $existing;
            if (trim((string) ($stored[$gridIndex]['sheet'] ?? '')) === '') {
                $stored[$gridIndex]['sheet'] = $copy['sheet'];
            }
        }

        return $stored;
    }

    /**
     * @param  array<string, mixed>  $grid
     * @return array<string, array<string, mixed>>
     */
    private function formulaCellsFromCopy(array $grid): array
    {
        $cells = [];
        foreach ($grid['rows'] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $excelRow = (int) ($row['excel_row'] ?? 0);
            foreach (is_array($row['cells'] ?? null) ? $row['cells'] : [] as $cell) {
                if (! is_array($cell) || ! empty($cell['skip'])) {
                    continue;
                }
                $formula = is_string($cell['formula'] ?? null) ? ltrim($cell['formula']) : '';
                if (! str_starts_with($formula, '=')) {
                    $formula = is_string($cell['f'] ?? null) ? ltrim($cell['f']) : '';
                }
                if (! str_starts_with($formula, '=')) {
                    continue;
                }
                $coord = is_string($cell['a'] ?? null) ? strtoupper($cell['a']) : '';
                $index = isset($cell['i']) ? (int) $cell['i'] : -1;
                if ($coord === '' && $excelRow > 0 && $index >= 0) {
                    try {
                        $coord = Coordinate::stringFromColumnIndex($index + 1).$excelRow;
                    } catch (\Throwable) {
                        $coord = '';
                    }
                }
                if ($coord === '') {
                    continue;
                }
                if ($index < 0) {
                    try {
                        [$column, $parsedRow] = Coordinate::indexesFromString($coord);
                        $index = (int) $column - 1;
                        if ($excelRow < 1) {
                            $excelRow = (int) $parsedRow;
                        }
                    } catch (\Throwable) {
                        continue;
                    }
                }
                $entry = ['i' => $index, 'r' => $excelRow > 0 ? $excelRow : (int) ($cell['r'] ?? 0), 'f' => $formula];
                $text = is_scalar($cell['t'] ?? null) ? trim((string) $cell['t']) : '';
                if ($text !== '') {
                    $entry['t'] = $text;
                }
                $cells[$coord] = $entry;
            }
        }

        return $cells;
    }

    private function sheetIsRecap(OfferComparison $comparison, string $sheet): bool
    {
        if (PredmerSheetClassifier::isRecapOrNonPositionSheet($sheet)) {
            return true;
        }

        return ExcelSheetCopy::isRecapSheet($comparison, '', $sheet);
    }

    private function sheetKey(string $sheet): string
    {
        $sheet = mb_strtolower($this->sheetTitle($sheet));
        $sheet = strtr($sheet, ['š' => 's', 'đ' => 'dj', 'č' => 'c', 'ć' => 'c', 'ž' => 'z']);

        return trim(preg_replace('/\s+/u', ' ', $sheet) ?? $sheet);
    }

    private function sheetTitle(string $sheet): string
    {
        $sheet = trim($sheet);
        if (preg_match('/^F\d+:\s*(.+)$/u', $sheet, $m)) {
            $sheet = trim($m[1]);
        }

        return $sheet;
    }

    /**
     * @param  array<string, true>  $usedTitles
     */
    private function uniqueTitle(string $title, array $usedTitles): string
    {
        $clean = str_replace([':', '\\', '/', '?', '*', '[', ']'], ' ', $title);
        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? '');
        if ($clean === '') {
            $clean = 'Sheet';
        }
        $clean = mb_substr($clean, 0, 31);
        $used = $usedTitles;
        $candidate = $clean;
        $n = 2;
        while (isset($used[$candidate])) {
            $suffix = ' '.$n;
            $candidate = mb_substr($clean, 0, 31 - mb_strlen($suffix)).$suffix;
            $n++;
        }

        return $candidate;
    }
}
