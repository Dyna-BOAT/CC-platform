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

    public static function sameSheet(string $fileA, string $sheetA, string $fileB, string $sheetB): bool
    {
        $fileA = trim($fileA);
        $fileB = trim($fileB);
        if ($fileA !== '' && $fileB !== '' && $fileA !== $fileB) {
            return false;
        }
        $sheetA = trim($sheetA);
        $sheetB = trim($sheetB);
        $shortA = self::shortSheet($sheetA);
        $shortB = self::shortSheet($sheetB);

        return $sheetA === $sheetB
            || ($shortB !== '' && $sheetA === $shortB)
            || ($shortA !== '' && $shortA === $sheetB)
            || ($shortA !== '' && $shortA === $shortB);
    }

    /**
     * Sheetovi označeni kao rekapitulacija, i njihove sačuvane kopije, i kad nema redova poređenja.
     *
     * @return list<array{file: string, sheet: string, role: string}>
     */
    public static function listedSheets(OfferComparison $comparison): array
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $candidates = [];
        $roles = is_array($meta['sheet_roles'] ?? null) ? $meta['sheet_roles'] : [];
        foreach ($roles as $key => $role) {
            if ($role !== 'rekapitulacija') {
                continue;
            }
            $parts = explode('||', (string) $key, 2);
            $candidates[] = [trim((string) ($parts[0] ?? '')), trim((string) ($parts[1] ?? ''))];
        }
        foreach (['excel_sheet_grids', 'excel_formula_grids'] as $metaKey) {
            $grids = is_array($meta[$metaKey] ?? null) ? $meta[$metaKey] : [];
            foreach ($grids as $key => $grid) {
                if (! is_array($grid)) {
                    continue;
                }
                $parts = explode('||', (string) $key, 2);
                $file = trim((string) ($parts[0] ?? ''));
                $sheet = trim((string) ($parts[1] ?? ''));
                if ($sheet === '') {
                    $sheet = trim((string) ($grid['sheet'] ?? ''));
                }
                $candidates[] = [$file, $sheet];
            }
        }

        $listed = [];
        foreach ($candidates as [$file, $sheet]) {
            if (($file === '' && $sheet === '') || ! self::isRecapSheet($comparison, $file, $sheet)) {
                continue;
            }
            $duplicate = false;
            foreach ($listed as $row) {
                if (self::sameSheet($row['file'], $row['sheet'], $file, $sheet)) {
                    $duplicate = true;
                    break;
                }
            }
            if ($duplicate) {
                continue;
            }
            $listed[] = [
                'file' => $file,
                'sheet' => $sheet,
                'role' => 'rekapitulacija',
            ];
        }

        return $listed;
    }

    /**
     * Puna kopija sheeta, pa formula grid, pa uvezeni redovi.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{cols: list<array{letter: string, w: int}>, rows: list<array<string, mixed>>}|null
     */
    public static function resolve(OfferComparison $comparison, string $file, string $sheet, array $rows = []): ?array
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $sheetGrids = is_array($meta['excel_sheet_grids'] ?? null) ? $meta['excel_sheet_grids'] : [];
        $formulaGrids = is_array($meta['excel_formula_grids'] ?? null) ? $meta['excel_formula_grids'] : [];
        foreach (self::fileTries($file) as $fileTry) {
            $found = self::find($sheetGrids, $fileTry, $sheet);
            if (is_array($found) && self::hasContent($found)) {
                return self::overlayFormulaCache($found, self::formulaGridFor($formulaGrids, $file, $sheet));
            }
        }
        foreach (self::fileTries($file) as $fileTry) {
            $formulaGrid = self::find($formulaGrids, $fileTry, $sheet);
            $table = is_array($formulaGrid) ? self::fromFormulaGrid($formulaGrid) : null;
            if (is_array($table) && self::hasContent($table)) {
                return $table;
            }
        }
        $fromRows = self::fromComparisonRows($rows);
        if (is_array($fromRows) && self::hasContent($fromRows)) {
            return $fromRows;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function fileTries(string $file): array
    {
        $file = trim($file);

        return $file === '' ? [''] : [$file, ''];
    }

    public static function sameFormulaSheet(string $left, string $right): bool
    {
        $normalize = static function (string $name): string {
            $name = mb_strtolower(trim($name));
            $name = preg_replace('/^f\d+:\s*/u', '', $name) ?? $name;

            return trim($name);
        };
        $leftName = $normalize($left);
        $rightName = $normalize($right);
        if ($leftName === '' || $rightName === '') {
            return false;
        }
        if ($leftName === $rightName) {
            return true;
        }
        $core = static function (string $name): string {
            $name = preg_replace('/^\d+(?:[.\-]\d+)*[\s.\-_]*/u', '', $name) ?? $name;

            return trim($name);
        };
        $leftCore = $core($leftName);
        $rightCore = $core($rightName);

        return $leftCore !== '' && $rightCore !== '' && mb_strlen($leftCore) >= 4 && $leftCore === $rightCore;
    }

    /**
     * @param  array<string, mixed>  $grids
     * @return array<string, mixed>|null
     */
    private static function formulaGridFor(array $grids, string $file, string $sheet): ?array
    {
        foreach (self::fileTries($file) as $fileTry) {
            $found = self::find($grids, $fileTry, $sheet);
            if (is_array($found)) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Keš iz formula-grida popunjava praznu ili nultu ćeliju kopije, i formulu ako kopija nema tekst formule.
     *
     * @param  array<string, mixed>  $table
     * @param  array<string, mixed>|null  $formulaGrid
     * @return array<string, mixed>
     */
    private static function overlayFormulaCache(array $table, ?array $formulaGrid): array
    {
        $sources = is_array($formulaGrid['cells'] ?? null) ? $formulaGrid['cells'] : [];
        if ($sources === [] || ! is_array($table['rows'] ?? null)) {
            return $table;
        }
        $byCoord = [];
        foreach ($sources as $coord => $cell) {
            if (is_array($cell)) {
                $byCoord[strtoupper((string) $coord)] = $cell;
            }
        }
        foreach ($table['rows'] as $rowIndex => $row) {
            if (! is_array($row) || ! is_array($row['cells'] ?? null)) {
                continue;
            }
            $excelRow = (int) ($row['excel_row'] ?? 0);
            foreach ($row['cells'] as $cellIndex => $cell) {
                if (! is_array($cell) || ! empty($cell['skip'])) {
                    continue;
                }
                $coord = strtoupper(trim((string) ($cell['a'] ?? '')));
                if ($coord === '' && $excelRow > 0 && isset($cell['i'])) {
                    try {
                        $coord = Coordinate::stringFromColumnIndex(((int) $cell['i']) + 1).$excelRow;
                    } catch (\Throwable) {
                        $coord = '';
                    }
                }
                $source = $byCoord[$coord] ?? null;
                if (! is_array($source)) {
                    continue;
                }
                $formula = is_string($cell['formula'] ?? null) ? ltrim($cell['formula']) : '';
                $sourceFormula = is_string($source['f'] ?? null) ? ltrim($source['f']) : '';
                if (! str_starts_with($formula, '=') && str_starts_with($sourceFormula, '=')) {
                    $cell['formula'] = $sourceFormula;
                }
                $cached = null;
                if ((is_int($source['v'] ?? null) || is_float($source['v'] ?? null)) && abs((float) $source['v']) >= 0.0000001) {
                    $cached = (float) $source['v'];
                }
                $current = is_scalar($cell['t'] ?? null) ? trim((string) $cell['t']) : '';
                $currentBlank = $current === '' || preg_match('/^0+(?:[.,]0+)?$/', str_replace(["\xc2\xa0", ' '], '', $current)) === 1;
                if ($cached !== null && $currentBlank) {
                    $cell['t'] = number_format($cached, 2, ',', '.');
                }
                $table['rows'][$rowIndex]['cells'][$cellIndex] = $cell;
            }
        }

        return $table;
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
                $excelRow = (int) ($row['row_number'] ?? 0);
            }
            if ($excelRow < 1) {
                $excelRow = (int) ($row['sort_order'] ?? 0);
            }
            if ($excelRow < 1) {
                $excelRow = count($byRow) + 1;
            }
            while (isset($byRow[$excelRow])) {
                $excelRow++;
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

    public static function shortSheet(string $sheet): string
    {
        $sheet = trim($sheet);

        return preg_match('/^F\d+:\s*(.+)$/u', $sheet, $match) ? trim($match[1]) : $sheet;
    }

    /**
     * Prazna ćelija rekapitulacije dobija iznos koji izvorni sheet već prikazuje na adresi iz formule.
     *
     * @param  array<string, mixed>  $table
     * @param  array<string, mixed>  $sheetGrids
     * @param  array<string, mixed>  $formulaGrids
     * @param  array<string, mixed>  $calculated
     * @return array<string, mixed>
     */
    public static function fillDisplayedCrossSheets(array $table, string $file, string $sheet, array $sheetGrids, array $formulaGrids, array $calculated): array
    {
        if (! is_array($table['rows'] ?? null)) {
            return $table;
        }
        $pattern = '/^=\s*(?:\'((?:[^\']|\'\')*)\'|([^!]+))!(\$?[A-Z]{1,3}\$?\d+(?::\$?[A-Z]{1,3}\$?\d+)?)\s*$/iu';
        foreach ($table['rows'] as $rowIndex => $row) {
            if (! is_array($row) || ! is_array($row['cells'] ?? null)) {
                continue;
            }
            $excelRow = (int) ($row['excel_row'] ?? 0);
            foreach ($row['cells'] as $cellIndex => $cell) {
                if (! is_array($cell) || ! empty($cell['skip']) || ! self::displayIsBlank($cell)) {
                    continue;
                }
                $formula = self::cellFormula($cell);
                if (! preg_match($pattern, $formula, $match)) {
                    continue;
                }
                $token = ($match[1] ?? '') !== '' ? str_replace("''", "'", $match[1]) : trim((string) ($match[2] ?? ''));
                $amount = self::amountAtFormulaRange($file, $token, (string) $match[3], self::cellColumn($cell, $excelRow), $sheetGrids, $formulaGrids, $calculated);
                if ($amount === null) {
                    continue;
                }
                $table['rows'][$rowIndex]['cells'][$cellIndex]['t'] = number_format($amount, 2, ',', '.');
            }
        }

        $known = self::knownAmounts($table, $sheet, $calculated);
        foreach ($table['rows'] as $rowIndex => $row) {
            if (! is_array($row) || ! is_array($row['cells'] ?? null)) {
                continue;
            }
            $excelRow = (int) ($row['excel_row'] ?? 0);
            foreach ($row['cells'] as $cellIndex => $cell) {
                if (! is_array($cell) || ! empty($cell['skip']) || ! self::displayIsBlank($cell)) {
                    continue;
                }
                $formula = self::cellFormula($cell);
                $amount = self::localFormulaAmount($formula, $known);
                if ($amount === null) {
                    continue;
                }
                $table['rows'][$rowIndex]['cells'][$cellIndex]['t'] = number_format($amount, 2, ',', '.');
                $column = self::cellColumn($cell, $excelRow);
                if ($excelRow > 0 && $column > 0) {
                    try {
                        $known[Coordinate::stringFromColumnIndex($column).$excelRow] = $amount;
                    } catch (\Throwable) {
                    }
                }
            }
        }

        return $table;
    }

    /**
     * @param  array<string, mixed>  $cell
     */
    private static function cellFormula(array $cell): string
    {
        $formula = is_string($cell['formula'] ?? null) ? ltrim($cell['formula']) : '';
        if ($formula === '' && is_string($cell['f'] ?? null)) {
            $formula = ltrim($cell['f']);
        }
        if ($formula !== '' && ! str_starts_with($formula, '=')) {
            $formula = '='.$formula;
        }

        return $formula;
    }

    /**
     * @param  array<string, mixed>  $cell
     */
    private static function displayIsBlank(array $cell): bool
    {
        $text = trim(self::cellText($cell['t'] ?? ''));
        if ($text === '' || $text === '-') {
            return true;
        }

        return preg_match('/^0+(?:[.,]0+)?$/', str_replace(["\xc2\xa0", ' '], '', $text)) === 1;
    }

    /**
     * @param  array<string, mixed>  $cell
     */
    private static function cellColumn(array $cell, int $excelRow): int
    {
        $address = strtoupper(trim((string) ($cell['a'] ?? '')));
        if ($address !== '' && preg_match('/^([A-Z]+)\d+$/', $address, $match) === 1) {
            try {
                return Coordinate::columnIndexFromString($match[1]);
            } catch (\Throwable) {
                return 0;
            }
        }
        if (isset($cell['i']) && is_numeric($cell['i'])) {
            return ((int) $cell['i']) + 1;
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $sheetGrids
     * @param  array<string, mixed>  $formulaGrids
     * @param  array<string, mixed>  $calculated
     */
    private static function amountAtFormulaRange(string $file, string $sheetToken, string $range, int $formulaColumn, array $sheetGrids, array $formulaGrids, array $calculated): ?float
    {
        $range = str_replace('$', '', $range);
        if (preg_match('/^([A-Z]{1,3})(\d+)(?::([A-Z]{1,3})(\d+))?/i', $range, $match) !== 1) {
            return null;
        }
        try {
            $startColumn = Coordinate::columnIndexFromString(strtoupper($match[1]));
            $endColumn = isset($match[3]) && $match[3] !== ''
                ? Coordinate::columnIndexFromString(strtoupper($match[3]))
                : $startColumn;
            $column = ($formulaColumn >= $startColumn && $formulaColumn <= $endColumn) ? $formulaColumn : $startColumn;
            $coord = Coordinate::stringFromColumnIndex($column).((int) $match[2]);
        } catch (\Throwable) {
            return null;
        }
        $row = (int) $match[2];
        $fromGrid = self::amountInStoredGrids($file, $sheetToken, $coord, $row, $column - 1, $sheetGrids, $formulaGrids);
        if ($fromGrid !== null) {
            return $fromGrid;
        }
        foreach ($calculated as $title => $rows) {
            if (! is_array($rows) || ! self::sameFormulaSheet($sheetToken, (string) $title)) {
                continue;
            }
            $raw = $rows[$row][$column - 1] ?? null;
            if (is_numeric($raw) && abs((float) $raw) >= 0.0000001) {
                return (float) $raw;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $sheetGrids
     * @param  array<string, mixed>  $formulaGrids
     */
    private static function amountInStoredGrids(string $file, string $sheetToken, string $coord, int $row, int $columnIndex, array $sheetGrids, array $formulaGrids): ?float
    {
        foreach ($formulaGrids as $key => $grid) {
            if (! is_array($grid) || ! self::gridMatchesSheet($file, $sheetToken, (string) $key, $grid)) {
                continue;
            }
            $cells = is_array($grid['cells'] ?? null) ? $grid['cells'] : [];
            $cell = $cells[$coord] ?? $cells[strtoupper($coord)] ?? null;
            $amount = is_array($cell) ? self::shownAmount($cell['t'] ?? null, $cell['v'] ?? null) : null;
            if ($amount !== null) {
                return $amount;
            }
        }
        foreach ($sheetGrids as $key => $grid) {
            if (! is_array($grid) || ! self::gridMatchesSheet($file, $sheetToken, (string) $key, $grid)) {
                continue;
            }
            foreach (is_array($grid['rows'] ?? null) ? $grid['rows'] : [] as $gridRow) {
                if (! is_array($gridRow) || (int) ($gridRow['excel_row'] ?? 0) !== $row) {
                    continue;
                }
                foreach (is_array($gridRow['cells'] ?? null) ? $gridRow['cells'] : [] as $cell) {
                    if (! is_array($cell) || ! empty($cell['skip'])) {
                        continue;
                    }
                    $address = strtoupper(trim((string) ($cell['a'] ?? '')));
                    $index = isset($cell['i']) ? (int) $cell['i'] : -1;
                    if ($address !== $coord && $index !== $columnIndex) {
                        continue;
                    }
                    $amount = self::shownAmount($cell['t'] ?? null, $cell['v'] ?? null);
                    if ($amount !== null) {
                        return $amount;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $grid
     */
    private static function gridMatchesSheet(string $file, string $sheetToken, string $key, array $grid): bool
    {
        $parts = explode('||', $key, 2);
        $storedSheet = trim((string) ($parts[1] ?? ''));
        if ($storedSheet === '') {
            $storedSheet = trim((string) ($grid['sheet'] ?? ''));
        }
        return $storedSheet !== '' && self::sameFormulaSheet($sheetToken, $storedSheet);
    }

    /**
     * @param  array<string, mixed>  $sheetGrids
     * @param  array<string, mixed>  $formulaGrids
     * @param  array<string, mixed>  $calculated
     */
    public static function amountForFormula(string $formula, int $formulaColumn, string $file, array $sheetGrids, array $formulaGrids, array $calculated): ?float
    {
        $pattern = '/^=\s*(?:\'((?:[^\']|\'\')*)\'|([^!]+))!(\$?[A-Z]{1,3}\$?\d+(?::\$?[A-Z]{1,3}\$?\d+)?)\s*$/iu';
        if (preg_match($pattern, ltrim($formula), $match) !== 1) {
            return null;
        }
        $token = ($match[1] ?? '') !== '' ? str_replace("''", "'", $match[1]) : trim((string) ($match[2] ?? ''));

        return self::amountAtFormulaRange($file, $token, (string) $match[3], $formulaColumn, $sheetGrids, $formulaGrids, $calculated);
    }

    private static function shownAmount(mixed $text, mixed $value): ?float
    {
        $visible = self::cellText($text);
        if ($visible === '' && is_string($value)) {
            $visible = trim($value);
        }
        $compact = str_replace(["\xc2\xa0", "\u{00A0}", ' '], '', $visible);
        $money = preg_match('/^\d{1,3}(?:\.\d{3})*,\d{1,2}$/', $compact) === 1
            || preg_match('/^\d{1,3}(?:,\d{3})*\.\d{1,2}$/', $compact) === 1
            || preg_match('/^\d+,\d{1,2}$/', $compact) === 1
            || preg_match('/^\d+\.\d{2}$/', $compact) === 1;
        if (! $money && self::isCodeLabel($visible)) {
            return null;
        }
        $parsed = LocalizedNumber::parse($visible);
        if ($parsed !== null && abs($parsed) >= 0.0000001) {
            return $parsed;
        }
        if ((is_int($value) || is_float($value)) && abs((float) $value) >= 0.0000001) {
            $raw = (float) $value;
            if (abs($raw - round($raw, 2)) > 0.0001) {
                return null;
            }

            return $raw;
        }

        return null;
    }

    private static function isCodeLabel(string $text): bool
    {
        $text = trim($text);

        return $text !== '' && (
            PredmerSifra::isCellCode($text)
            || PredmerSifra::isSpacedCode($text)
            || preg_match('/^\d{1,2}(?:\.\d{1,2})?(?:\s+\d{1,4})+$/u', $text) === 1
        );
    }

    /**
     * @param  array<string, mixed>  $table
     * @param  array<string, mixed>  $calculated
     * @return array<string, float>
     */
    private static function knownAmounts(array $table, string $sheet, array $calculated): array
    {
        $known = [];
        foreach ($calculated as $title => $rows) {
            if (! is_array($rows) || ! self::sameFormulaSheet($sheet, (string) $title)) {
                continue;
            }
            foreach ($rows as $rowNo => $cols) {
                if (! is_array($cols)) {
                    continue;
                }
                foreach ($cols as $index => $raw) {
                    if (! is_numeric($raw) || abs((float) $raw) < 0.0000001) {
                        continue;
                    }
                    try {
                        $known[Coordinate::stringFromColumnIndex(((int) $index) + 1).((int) $rowNo)] = (float) $raw;
                    } catch (\Throwable) {
                    }
                }
            }
        }
        foreach (is_array($table['rows'] ?? null) ? $table['rows'] : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $excelRow = (int) ($row['excel_row'] ?? 0);
            foreach (is_array($row['cells'] ?? null) ? $row['cells'] : [] as $cell) {
                if (! is_array($cell) || $excelRow < 1) {
                    continue;
                }
                $amount = self::shownAmount($cell['t'] ?? null, null);
                if ($amount === null && preg_match('/^=\s*(-?\d+(?:\.\d+)?)\s*$/', self::cellFormula($cell), $match) === 1) {
                    $amount = (float) $match[1];
                }
                if ($amount === null) {
                    continue;
                }
                $column = self::cellColumn($cell, $excelRow);
                if ($column < 1) {
                    continue;
                }
                try {
                    $known[Coordinate::stringFromColumnIndex($column).$excelRow] = $amount;
                } catch (\Throwable) {
                }
            }
        }

        return $known;
    }

    /**
     * @param  array<string, float>  $known
     */
    private static function localFormulaAmount(string $formula, array $known): ?float
    {
        if (preg_match('/^=\s*([A-Z]{1,3})(\d+)\s*\/\s*([A-Z]{1,3})(\d+)\s*$/i', $formula, $match) === 1) {
            $left = $known[strtoupper($match[1].$match[2])] ?? null;
            $right = $known[strtoupper($match[3].$match[4])] ?? null;
            if ($left === null || $right === null || abs($right) < 0.0000001) {
                return null;
            }

            return $left / $right;
        }
        if (preg_match('/^=\s*SUM\(\s*([A-Z]{1,3})(\d+)\s*:\s*([A-Z]{1,3})(\d+)\s*\)\s*$/i', $formula, $match) !== 1) {
            return null;
        }
        try {
            $c1 = Coordinate::columnIndexFromString(strtoupper($match[1]));
            $c2 = Coordinate::columnIndexFromString(strtoupper($match[3]));
        } catch (\Throwable) {
            return null;
        }
        $r1 = (int) $match[2];
        $r2 = (int) $match[4];
        if ($c2 < $c1 || $r2 < $r1 || ($r2 - $r1 + 1) * ($c2 - $c1 + 1) > 40) {
            return null;
        }
        $sum = 0.0;
        $found = false;
        for ($row = $r1; $row <= $r2; $row++) {
            for ($column = $c1; $column <= $c2; $column++) {
                try {
                    $coord = Coordinate::stringFromColumnIndex($column).$row;
                } catch (\Throwable) {
                    continue;
                }
                if (! isset($known[$coord])) {
                    continue;
                }
                $sum += $known[$coord];
                $found = true;
            }
        }

        return $found ? $sum : null;
    }
}
