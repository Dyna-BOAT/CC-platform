<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Calculation\Calculation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Rekapitulacija u gridu dobija broj iz Excel formule, a formula čita
 * već unete vrednosti sheetova predmera.
 */
class ExcelRecapFormulaLinker
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<string>>
     */
    public function valuesForRecapRows(array $rows): array
    {
        $bySheet = [];
        $hasRecapFormula = false;
        foreach ($rows as $row) {
            $sheet = $this->sheetTitle((string) ($row['source_sheet'] ?? ''));
            $excelRow = (int) ($row['excel_row'] ?? 0);
            $cells = is_array($row['grid_cells'] ?? null) ? array_values($row['grid_cells']) : [];
            if ($sheet === '' || $excelRow < 1 || $cells === []) {
                continue;
            }
            $formulas = is_array($row['grid_formulas'] ?? null) ? array_values($row['grid_formulas']) : [];
            $isRecap = PredmerSheetClassifier::isRecapOrNonPositionSheet($sheet);
            if ($isRecap) {
                foreach ($formulas as $formula) {
                    if (is_string($formula) && str_starts_with(ltrim($formula), '=')) {
                        $hasRecapFormula = true;
                        break;
                    }
                }
            }
            $bySheet[$sheet][] = [
                'match_key' => (string) ($row['match_key'] ?? ''),
                'excel_row' => $excelRow,
                'cells' => $cells,
                'formulas' => $formulas,
                'recap' => $isRecap,
            ];
        }
        if (! $hasRecapFormula) {
            return [];
        }

        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);
        $sheets = [];
        foreach ($bySheet as $title => $sheetRows) {
            $worksheet = $spreadsheet->createSheet();
            $safeTitle = $this->uniqueTitle($title, $sheets);
            $worksheet->setTitle($safeTitle);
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
                    if (! $sheetRow['recap'] || $sheetRow['match_key'] === '') {
                        continue;
                    }
                    $values = $this->calculatedFormulas($worksheet, $sheetRow);
                    if ($values !== []) {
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
     * @param  array{excel_row: int, cells: list<mixed>, formulas: list<mixed>, recap: bool}  $sheetRow
     */
    private function writeRow(Worksheet $worksheet, array $sheetRow): void
    {
        foreach ($sheetRow['cells'] as $index => $value) {
            $formula = $sheetRow['formulas'][$index] ?? '';
            $formula = is_string($formula) ? ltrim($formula) : '';
            $coordinate = [(int) $index + 1, (int) $sheetRow['excel_row']];
            if ($sheetRow['recap'] && str_starts_with($formula, '=')) {
                $worksheet->setCellValue($coordinate, $formula);
                continue;
            }
            $number = LocalizedNumber::parse($value);
            $worksheet->setCellValue($coordinate, $number !== null ? $number : (is_scalar($value) ? (string) $value : ''));
        }
    }

    /**
     * @param  array{excel_row: int, cells: list<mixed>, formulas: list<mixed>}  $sheetRow
     * @return list<string>
     */
    private function calculatedFormulas(Worksheet $worksheet, array $sheetRow): array
    {
        $values = [];
        $any = false;
        foreach ($sheetRow['cells'] as $index => $value) {
            $formula = $sheetRow['formulas'][$index] ?? '';
            $formula = is_string($formula) ? ltrim($formula) : '';
            if (! str_starts_with($formula, '=')) {
                $values[] = '';
                continue;
            }
            try {
                $calculated = $worksheet->getCell([(int) $index + 1, (int) $sheetRow['excel_row']])->getCalculatedValue();
            } catch (\Throwable) {
                $values[] = '';
                continue;
            }
            if (is_int($calculated) || is_float($calculated)) {
                $values[] = (string) $calculated;
                $any = true;
                continue;
            }
            if (is_string($calculated) && is_numeric($calculated)) {
                $values[] = $calculated;
                $any = true;
                continue;
            }
            $values[] = '';
        }

        return $any ? $values : [];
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
