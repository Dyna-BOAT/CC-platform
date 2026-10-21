<?php

namespace App\Support;

use App\Models\OfferComparison;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * Kopija Excel sheeta za prikaz, nezavisno od kolona predmera.
 */
class ExcelSheetCopy
{
    public static function isRecapSheet(OfferComparison $comparison, string $file, string $sheet): bool
    {
        if ($comparison->sheetRole($file, $sheet) === 'rekapitulacija') {
            return true;
        }
        $roles = is_array($comparison->meta['sheet_roles'] ?? null) ? $comparison->meta['sheet_roles'] : [];
        $short = self::shortSheet($sheet);
        foreach ($roles as $key => $role) {
            if ($role !== 'rekapitulacija') {
                continue;
            }
            $parts = explode('||', (string) $key, 2);
            $storedSheet = trim((string) ($parts[1] ?? ''));
            $storedShort = self::shortSheet($storedSheet);
            if ($storedSheet === $sheet || $storedSheet === $short || $storedShort === $sheet || $storedShort === $short) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $grids
     * @return array<string, mixed>|null
     */
    public static function find(array $grids, string $file, string $sheet): ?array
    {
        $file = trim($file);
        $sheet = trim($sheet);
        $short = self::shortSheet($sheet);
        foreach ([$file.'||'.$sheet, $file.'||'.$short] as $exact) {
            if (is_array($grids[$exact] ?? null)) {
                return $grids[$exact];
            }
        }
        foreach ($grids as $key => $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $parts = explode('||', (string) $key, 2);
            $storedFile = trim((string) ($parts[0] ?? ''));
            $storedSheet = trim((string) ($parts[1] ?? ''));
            if ($storedFile !== '' && $file !== '' && $storedFile !== $file) {
                continue;
            }
            $storedShort = self::shortSheet($storedSheet);
            $title = trim((string) ($grid['sheet'] ?? ''));
            $titleShort = self::shortSheet($title);
            $sheetHit = $storedSheet === $sheet || $storedSheet === $short || $storedShort === $sheet || $storedShort === $short;
            $titleHit = $title !== '' && ($title === $sheet || $title === $short || $titleShort === $sheet || $titleShort === $short);
            if ($sheetHit || $titleHit) {
                return $grid;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $table
     */
    public static function hasContent(array $table): bool
    {
        foreach (is_array($table['rows'] ?? null) ? $table['rows'] : [] as $row) {
            foreach (is_array($row['cells'] ?? null) ? $row['cells'] : [] as $cell) {
                if (! is_array($cell) || ! empty($cell['skip'])) {
                    continue;
                }
                foreach (['t', 'formula', 'f', 'v', 'text'] as $key) {
                    if (trim((string) ($cell[$key] ?? '')) !== '') {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $grid
     * @return array{cols: list<array{letter: string, w: int}>, rows: list<array<string, mixed>>}|null
     */
    public static function fromFormulaGrid(array $grid): ?array
    {
        $cells = is_array($grid['cells'] ?? null) ? $grid['cells'] : [];
        if ($cells === []) {
            return null;
        }
        $byRow = [];
        $maxCol = 0;
        foreach ($cells as $coord => $cell) {
            if (! is_array($cell)) {
                continue;
            }
            $row = (int) ($cell['r'] ?? 0);
            $index = (int) ($cell['i'] ?? -1);
            if ($row < 1 || $index < 0) {
                try {
                    [$column, $row] = Coordinate::indexesFromString((string) $coord);
                    $index = $column - 1;
                } catch (\Throwable) {
                    continue;
                }
            }
            if ($row < 1 || $index < 0) {
                continue;
            }
            $formula = is_string($cell['f'] ?? null) ? ltrim($cell['f']) : '';
            if ($formula !== '' && ! str_starts_with($formula, '=')) {
                $formula = '='.$formula;
            }
            $text = is_scalar($cell['t'] ?? null) ? trim((string) $cell['t']) : '';
            if ($text === '' && is_scalar($cell['v'] ?? null)) {
                $text = trim((string) $cell['v']);
            }
            $style = [];
            if (is_string($cell['nf'] ?? null) && $cell['nf'] !== '' && $cell['nf'] !== 'General') {
                $style['nf'] = $cell['nf'];
            }
            $byRow[$row][$index] = [
                'a' => is_string($coord) ? (string) $coord : '',
                'i' => $index,
                't' => $text,
                'formula' => str_starts_with($formula, '=') ? $formula : '',
                'style' => $style,
            ];
            $maxCol = max($maxCol, $index + 1);
        }
        if ($byRow === [] || $maxCol < 1) {
            return null;
        }
        ksort($byRow);
        $rows = [];
        foreach ($byRow as $excelRow => $cols) {
            $line = [];
            for ($index = 0; $index < $maxCol; $index++) {
                $line[] = $cols[$index] ?? ['i' => $index, 't' => '', 'formula' => '', 'style' => []];
            }
            $rows[] = [
                'excel_row' => (int) $excelRow,
                'cells' => $line,
            ];
        }
        $colMeta = [];
        for ($column = 1; $column <= $maxCol; $column++) {
            try {
                $letter = Coordinate::stringFromColumnIndex($column);
            } catch (\Throwable) {
                $letter = '';
            }
            $colMeta[] = ['letter' => $letter, 'w' => 72];
        }

        return ['cols' => $colMeta, 'rows' => $rows];
    }

    /**
     * Kad puna kopija sheeta nije sačuvana, složi prikaz iz već uvezenih redova.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{cols: list<array{letter: string, w: int}>, rows: list<array<string, mixed>>}|null
     */
    public static function fromComparisonRows(array $rows): ?array
    {
        $byRow = [];
        $maxCol = 0;
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $excelRow = (int) ($row['excel_row'] ?? 0);
            if ($excelRow < 1) {
                continue;
            }
            $layout = is_array($row['layout_cells'] ?? null) ? $row['layout_cells'] : [];
            $cells = [];
            if ($layout !== []) {
                foreach ($layout as $cell) {
                    if (! is_array($cell)) {
                        continue;
                    }
                    if (! empty($cell['skip'])) {
                        $cells[] = ['skip' => 1];
                        continue;
                    }
                    $index = (int) ($cell['i'] ?? count($cells));
                    $formula = is_string($cell['formula'] ?? null) ? ltrim($cell['formula']) : '';
                    $cells[] = [
                        'i' => $index,
                        't' => self::cellText($cell['t'] ?? ''),
                        'formula' => str_starts_with($formula, '=') ? $formula : '',
                        'cs' => $cell['cs'] ?? null,
                        'rs' => $cell['rs'] ?? null,
                    ];
                    $maxCol = max($maxCol, $index + 1);
                }
            } else {
                $values = is_array($row['grid_cells'] ?? null) ? array_values($row['grid_cells']) : [];
                $formulas = is_array($row['grid_formulas'] ?? null) ? array_values($row['grid_formulas']) : [];
                $count = max(count($values), count($formulas));
                for ($index = 0; $index < $count; $index++) {
                    $formula = is_string($formulas[$index] ?? null) ? ltrim($formulas[$index]) : '';
                    $cells[] = [
                        'i' => $index,
                        't' => self::cellText($values[$index] ?? ''),
                        'formula' => str_starts_with($formula, '=') ? $formula : '',
                    ];
                }
                $maxCol = max($maxCol, $count);
            }
            if ($cells !== []) {
                $byRow[$excelRow] = $cells;
            }
        }
        if ($byRow === [] || $maxCol < 1) {
            return null;
        }
        ksort($byRow);
        $tableRows = [];
        foreach ($byRow as $excelRow => $cells) {
            $tableRows[] = [
                'excel_row' => (int) $excelRow,
                'cells' => $cells,
            ];
        }
        $cols = [];
        for ($column = 1; $column <= $maxCol; $column++) {
            try {
                $letter = Coordinate::stringFromColumnIndex($column);
            } catch (\Throwable) {
                $letter = '';
            }
            $cols[] = ['letter' => $letter, 'w' => 88];
        }

        return ['cols' => $cols, 'rows' => $tableRows];
    }

    private static function cellText(mixed $value): string
    {
        if (is_array($value)) {
            $parts = [];
            array_walk_recursive($value, function ($item) use (&$parts) {
                if (is_string($item) || is_numeric($item)) {
                    $text = trim((string) $item);
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                }
            });

            return trim(implode(' ', $parts));
        }

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function shortSheet(string $sheet): string
    {
        $sheet = trim($sheet);

        return preg_match('/^F\d+:\s*(.+)$/u', $sheet, $match) ? trim($match[1]) : $sheet;
    }
}
