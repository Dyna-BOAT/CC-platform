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
    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<string>>
     */
    public function values(OfferComparison $comparison, array $rows): array
    {
        $this->errors = [];
        $prepared = $this->prepare($comparison, $rows);
        if ($prepared === []) {
            return [];
        }

        return $this->calculate($prepared);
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
    public function responseCells(OfferComparison $comparison, array $sheets = []): array
    {
        $comparison->loadMissing('lines');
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
            $isRecap = PredmerSheetClassifier::isRecapOrNonPositionSheet($sheet);
            if ($limit !== [] && ! $isRecap && ! isset($limit[$sheet])) {
                continue;
            }
            $key = (string) ($row['match_key'] ?? '');
            $lineId = $lineIds[$key] ?? 0;
            if ($lineId <= 0) {
                continue;
            }
            $roles = $this->columnRoles($comparison, (string) ($row['source_file'] ?? ''), (string) ($row['source_sheet'] ?? ''));
            $cells = is_array($row['grid_cells'] ?? null) ? $row['grid_cells'] : [];
            foreach ($calculated[$key] ?? [] as $index => $raw) {
                if (! is_numeric($raw)) {
                    continue;
                }
                $role = $roles[(int) $index] ?? 'value';
                $original = trim((string) ($cells[$index] ?? $cells[(string) $index] ?? ''));
                if (in_array($role, ['sifra', 'label'], true) || ($role !== 'number' && PredmerSifra::isCellCode($original))) {
                    continue;
                }
                $out[] = [
                    'line_id' => $lineId,
                    'index' => (int) $index,
                    'formatted' => OfferPriceFormat::format((float) $raw, $format),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function prepare(OfferComparison $comparison, array $rows): array
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $pecat = is_array($meta['pecat_linije'] ?? null) ? $meta['pecat_linije'] : [];
        $izmena = is_array($meta['predmer_jc_izmena'] ?? null) ? $meta['predmer_jc_izmena'] : [];
        $chosen = $this->chosenPrices($comparison);
        $storedRows = is_array($meta['excel_grid_rows'] ?? null) ? $meta['excel_grid_rows'] : [];
        $columnRoles = [];
        $linesById = [];
        $comparison->loadMissing('lines');
        foreach ($comparison->lines as $line) {
            $linesById[(int) $line->id] = $line;
        }
        $prepared = [];
        $anyFormula = false;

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
            $stored = is_array($storedRows[(string) ($row['match_key'] ?? '')] ?? null) ? $storedRows[(string) ($row['match_key'] ?? '')] : [];
            $lineId = (int) ($row['line_id'] ?? 0);
            $overlay = $this->priceOverlay(
                $linesById[$lineId] ?? null,
                is_array($pecat[(string) $lineId] ?? null) ? $pecat[(string) $lineId] : null,
                is_array($izmena[(string) $lineId] ?? null) ? $izmena[(string) $lineId] : null,
                $chosen[$lineId] ?? null
            );
            $prepared[] = [
                'match_key' => (string) ($row['match_key'] ?? ''),
                'sheet' => $sheet,
                'excel_row' => $excelRow,
                'cells' => $cells,
                'raw' => is_array($stored['raw'] ?? null) ? array_values($stored['raw']) : [],
                'column_roles' => $columnRoles[$columnKey],
                'formulas' => $formulas,
                'cena_index' => $columns['cena'],
                'ukupno_index' => $columns['ukupno'],
                'cena' => is_array($overlay) && isset($overlay['cena']) && is_numeric($overlay['cena']) ? (float) $overlay['cena'] : null,
                'ukupno' => is_array($overlay) && isset($overlay['ukupno']) && is_numeric($overlay['ukupno']) ? (float) $overlay['ukupno'] : null,
            ];
        }

        return $anyFormula ? $prepared : [];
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
        $pecatBid = (int) ($pecat['bid_id'] ?? 0);
        $selected = $line instanceof OfferComparisonLine
            ? array_filter([
                (int) ($line->selected_bid_id ?? 0),
                (int) ($line->selected_rad_bid_id ?? 0),
                (int) ($line->selected_materijal_bid_id ?? 0),
            ])
            : [];
        if (is_array($pecat) && isset($pecat['cena']) && is_numeric($pecat['cena']) && $pecatBid > 0 && in_array($pecatBid, $selected, true)) {
            return $pecat;
        }
        if (is_array($chosen) && isset($chosen['cena']) && is_numeric($chosen['cena'])) {
            return $chosen;
        }

        return null;
    }

    /**
     * @return array<int, array{cena: float, ukupno: float|null}>
     */
    private function chosenPrices(OfferComparison $comparison): array
    {
        $factor = $this->marginFactor($comparison);
        if ($factor === null) {
            return [];
        }
        $comparison->loadMissing(['lines.values', 'bids']);
        $format = OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
        $out = [];
        foreach (app(OfferComparisonComposer::class)->compose($comparison)['lines'] as $row) {
            if (empty($row['source_bid_id']) || ! is_numeric($row['cena'] ?? null)) {
                continue;
            }
            $cena = OfferPriceFormat::round(((float) $row['cena']) * $factor, $format);
            if ($cena === null) {
                continue;
            }
            $qty = is_numeric($row['kolicina'] ?? null) ? (float) $row['kolicina'] : null;
            $out[(int) ($row['line_id'] ?? 0)] = [
                'cena' => $cena,
                'ukupno' => $qty !== null ? round($qty * $cena, 4) : null,
            ];
        }

        return $out;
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
        $ukupnoIndex = $sheetRow['ukupno_index'];
        foreach ($sheetRow['cells'] as $index => $value) {
            $formula = $sheetRow['formulas'][$index] ?? '';
            $formula = is_string($formula) ? ltrim($formula) : '';
            $hasFormula = str_starts_with($formula, '=');
            $coordinate = [(int) $index + 1, (int) $sheetRow['excel_row']];
            if ($cenaIndex !== null && (int) $index === (int) $cenaIndex && $sheetRow['cena'] !== null) {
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
            if ($ukupnoIndex !== null && (int) $index === (int) $ukupnoIndex && $sheetRow['ukupno'] !== null) {
                $worksheet->setCellValue($coordinate, $sheetRow['ukupno']);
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
            } elseif (in_array($field, ['kolicina', 'cena', 'ukupno'], true) || in_array($kind, ['kolicina', 'cena', 'ukupno'], true)) {
                $roles[(int) $index] = 'number';
            } elseif (in_array($field, ['opis', 'jm', 'isporuka'], true) || in_array($kind, ['opis', 'jm', 'isporuka'], true)) {
                $roles[(int) $index] = 'label';
            }
        }
        if ($headers !== [] && ! isset($roles[0])) {
            $firstKind = PredmerHeaderColumns::kind(PredmerHeaderColumns::scalarLabel($headers[0]));
            $firstField = PredmerHeaderColumns::field(PredmerHeaderColumns::scalarLabel($headers[0]));
            if ($firstField !== 'redni_broj' && ! in_array($firstKind, ['kolicina', 'cena', 'ukupno'], true)) {
                $roles[0] = 'sifra';
            }
        }

        return $roles;
    }

    /**
     * @param  array<string, mixed>  $sheetRow
     * @return list<string>
     */
    private function calculatedFormulas(Worksheet $worksheet, array $sheetRow): array
    {
        $values = [];
        $any = false;
        $cenaIndex = $sheetRow['cena_index'];
        foreach ($sheetRow['cells'] as $index => $value) {
            $formula = $sheetRow['formulas'][$index] ?? '';
            $formula = is_string($formula) ? ltrim($formula) : '';
            if (! str_starts_with($formula, '=') || ($cenaIndex !== null && (int) $index === (int) $cenaIndex && $sheetRow['cena'] !== null)) {
                $values[] = '';
                continue;
            }
            $address = $this->cellAddress($sheetRow, (int) $index);
            try {
                $calculated = $worksheet->getCell([(int) $index + 1, (int) $sheetRow['excel_row']])->getCalculatedValue();
            } catch (\Throwable $e) {
                $this->rememberError($address.': '.$e->getMessage().' — '.$formula);
                $values[] = '';
                continue;
            }
            if (is_int($calculated) || is_float($calculated) || (is_string($calculated) && is_numeric($calculated))) {
                $values[] = (string) $calculated;
                $any = true;
                continue;
            }
            if (is_string($calculated) && str_starts_with($calculated, '#')) {
                $this->rememberError($address.': '.$calculated.' — '.$formula);
            }
            $values[] = '';
        }

        return $any ? $values : [];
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
     * @return array{cena: ?int, ukupno: ?int}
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

        return ['cena' => $cena, 'ukupno' => $ukupno];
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
