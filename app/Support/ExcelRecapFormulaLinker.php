<?php

namespace App\Support;

use App\Models\OfferComparison;
use PhpOffice\PhpSpreadsheet\Calculation\Calculation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Posle izmene cene ili pečata prolazi formule na sheetu predmera i na rekapitulaciji.
 * Ulazne cene su nove, ostale ćelije sa formulom dobijaju izračunat broj.
 */
class ExcelRecapFormulaLinker
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<string>>
     */
    public function values(OfferComparison $comparison, array $rows): array
    {
        $prepared = $this->prepare($comparison, $rows);
        if ($prepared === []) {
            return [];
        }

        return $this->calculate($prepared);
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
            foreach ($calculated[$key] ?? [] as $index => $raw) {
                if (! is_numeric($raw)) {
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
            $columns = $this->priceColumns($comparison, (string) ($row['source_file'] ?? ''), (string) ($row['source_sheet'] ?? ''));
            $lineId = (int) ($row['line_id'] ?? 0);
            $overlay = is_array($pecat[(string) $lineId] ?? null) ? $pecat[(string) $lineId] : null;
            if (! is_array($overlay) || ! isset($overlay['cena']) || ! is_numeric($overlay['cena'])) {
                $overlay = is_array($izmena[(string) $lineId] ?? null) ? $izmena[(string) $lineId] : null;
            }
            $prepared[] = [
                'match_key' => (string) ($row['match_key'] ?? ''),
                'sheet' => $sheet,
                'excel_row' => $excelRow,
                'cells' => $cells,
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
        $sheets = [];
        foreach ($bySheet as $title => $sheetRows) {
            $worksheet = $spreadsheet->createSheet();
            $worksheet->setTitle($this->uniqueTitle($title, $sheets));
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
        } catch (\Throwable) {
            return [];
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
                $worksheet->setCellValue($coordinate, $formula);
                continue;
            }
            if ($ukupnoIndex !== null && (int) $index === (int) $ukupnoIndex && $sheetRow['ukupno'] !== null) {
                $worksheet->setCellValue($coordinate, $sheetRow['ukupno']);
                continue;
            }
            $number = LocalizedNumber::parse($value);
            $worksheet->setCellValue($coordinate, $number !== null ? $number : (is_scalar($value) ? (string) $value : ''));
        }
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
            try {
                $calculated = $worksheet->getCell([(int) $index + 1, (int) $sheetRow['excel_row']])->getCalculatedValue();
            } catch (\Throwable) {
                $values[] = '';
                continue;
            }
            if (is_int($calculated) || is_float($calculated) || (is_string($calculated) && is_numeric($calculated))) {
                $values[] = (string) $calculated;
                $any = true;
                continue;
            }
            $values[] = '';
        }

        return $any ? $values : [];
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

    private function sheetTitle(string $sheet): string
    {
        $sheet = trim($sheet);
        if (preg_match('/^F\d+:\s*(.+)$/u', $sheet, $m)) {
            $sheet = trim($m[1]);
        }

        return $sheet;
    }

    /**
     * @param  array<string, Worksheet>  $existing
     */
    private function uniqueTitle(string $title, array $existing): string
    {
        $clean = str_replace([':', '\\', '/', '?', '*', '[', ']'], ' ', $title);
        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? '');
        if ($clean === '') {
            $clean = 'Sheet';
        }
        $clean = mb_substr($clean, 0, 31);
        $used = [];
        foreach ($existing as $worksheet) {
            $used[$worksheet->getTitle()] = true;
        }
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
