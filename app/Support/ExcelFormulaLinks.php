<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * Veze formula snimljene iz uvezenog grida.
 * Izmena izvršava formule istog reda i samo ćelije do kojih te veze vode.
 */
class ExcelFormulaLinks
{
    /**
     * @param  array<string, array<string, mixed>>  $cells
     * @return array<string, list<array{sheet: string, c1: int, r1: int, c2: int, r2: int}>>
     */
    public function linksForCells(array $cells, string $sheet): array
    {
        $links = [];
        foreach ($cells as $coord => $cell) {
            if (! is_string($coord) || ! is_array($cell)) {
                continue;
            }
            $formula = trim((string) ($cell['f'] ?? ''));
            if ($formula === '' || ! str_starts_with(ltrim($formula), '=')) {
                continue;
            }
            $refs = $this->precedents($formula, $sheet);
            if ($refs === []) {
                continue;
            }
            $links[strtoupper($coord)] = $refs;
        }

        return $links;
    }

    /**
     * @param  array<string, mixed>  $storedGrids
     * @param  array<string, array<int, array<int, string>>>  $formulaIndex
     * @param  list<array{sheet?: string, addr?: string}>  $origins
     * @return array<string, array<int, array<int, true>>>
     */
    public function closure(array $storedGrids, array $formulaIndex, array $origins): array
    {
        $formulas = [];
        foreach ($storedGrids as $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $sheet = $this->sheetTitle((string) ($grid['sheet'] ?? ''));
            if ($sheet === '') {
                continue;
            }
            $storedLinks = is_array($grid['links'] ?? null) ? $grid['links'] : null;
            foreach ($formulaIndex[$sheet] ?? [] as $row => $byCol) {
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
                    $stored = is_array($storedLinks[$coord] ?? null) ? $storedLinks[$coord] : null;
                    // Zbir (SUM) uvek čitamo iz same formule, da opseg koji pokriva izmenu uđe u prolaz.
                    $refs = (is_array($stored) && preg_match('/\bSUM(?:IF)?\s*\(/i', $formula) !== 1)
                        ? $this->normalizeStored($stored, $sheet)
                        : $this->precedents($formula, $sheet);
                    $formulas[] = [
                        'sheet' => $sheet,
                        'row' => (int) $row,
                        'col' => (int) $col,
                        'coord' => $coord,
                        'refs' => $refs,
                    ];
                }
            }
        }
        if ($formulas === [] || $origins === []) {
            return [];
        }

        $active = [];
        $only = [];
        $include = function (string $sheet, int $row, int $col, string $coord) use (&$active, &$only): void {
            $only[$sheet][$row][$col] = true;
            $active[$this->norm($sheet).'|'.$coord] = [
                'sheet' => $sheet,
                'col' => $col,
                'row' => $row,
            ];
        };

        foreach ($origins as $origin) {
            if (! is_array($origin)) {
                continue;
            }
            $parsed = $this->parseAddr((string) ($origin['addr'] ?? ''));
            if ($parsed === null) {
                continue;
            }
            $wanted = $this->norm($this->sheetTitle((string) ($origin['sheet'] ?? '')));
            foreach ($formulas as $formula) {
                if ($wanted !== '' && $this->norm($formula['sheet']) !== $wanted) {
                    continue;
                }
                if ($formula['row'] !== $parsed['row']) {
                    continue;
                }
                $include($formula['sheet'], $formula['row'], $formula['col'], $formula['coord']);
            }
            if ($wanted !== '') {
                $active[$wanted.'|'.$parsed['coord']] = [
                    'sheet' => $this->sheetTitle((string) ($origin['sheet'] ?? '')),
                    'col' => $parsed['col'],
                    'row' => $parsed['row'],
                ];
            }
        }

        $guard = 0;
        do {
            $added = false;
            $guard++;
            foreach ($formulas as $formula) {
                if (isset($only[$formula['sheet']][$formula['row']][$formula['col']])) {
                    continue;
                }
                foreach ($formula['refs'] as $ref) {
                    if (! $this->hits($ref, $active)) {
                        continue;
                    }
                    $include($formula['sheet'], $formula['row'], $formula['col'], $formula['coord']);
                    $added = true;
                    break;
                }
            }
        } while ($added && $guard < 30);

        return $only;
    }

    /**
     * @return list<array{sheet: string, c1: int, r1: int, c2: int, r2: int}>
     */
    public function precedents(string $formula, string $sheet): array
    {
        $formula = preg_replace('/"[^"]*"/', '', $formula) ?? $formula;
        $formula = str_replace('$', '', $formula);
        $refs = [];
        $pattern = "/(?:(?:'([^']+)'|([A-Za-z0-9_ ]+))!)?([A-Z]{1,3})(\\d+)(?::([A-Z]{1,3})(\\d+))?/i";
        if (preg_match_all($pattern, $formula, $matches, PREG_SET_ORDER) !== false) {
            foreach ($matches as $match) {
                $refSheet = trim((string) (($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? '')));
                $refSheet = $refSheet !== '' ? $this->sheetTitle($refSheet) : $sheet;
                $range = $this->rangeFrom($match[3], (int) $match[4], ($match[5] ?? '') !== '' ? $match[5] : $match[3], (int) (($match[6] ?? '') !== '' ? $match[6] : $match[4]), $refSheet);
                if ($range !== null) {
                    $refs[] = $range;
                }
            }
        }

        return $refs;
    }

    /**
     * @param  list<mixed>  $stored
     * @return list<array{sheet: string, c1: int, r1: int, c2: int, r2: int}>
     */
    private function normalizeStored(array $stored, string $sheet): array
    {
        $refs = [];
        foreach ($stored as $ref) {
            if (! is_array($ref)) {
                continue;
            }
            $refSheet = trim((string) ($ref['sheet'] ?? ''));
            $refs[] = [
                'sheet' => $refSheet !== '' ? $this->sheetTitle($refSheet) : $sheet,
                'c1' => (int) ($ref['c1'] ?? 0),
                'r1' => (int) ($ref['r1'] ?? 0),
                'c2' => (int) ($ref['c2'] ?? 0),
                'r2' => (int) ($ref['r2'] ?? 0),
            ];
        }

        return $refs;
    }

    /**
     * @param  array{sheet: string, c1: int, r1: int, c2: int, r2: int}  $ref
     * @param  array<string, array{sheet: string, col: int, row: int}>  $active
     */
    private function hits(array $ref, array $active): bool
    {
        foreach ($active as $cell) {
            if ($this->norm($cell['sheet']) !== $this->norm($ref['sheet'])) {
                continue;
            }
            if ($cell['col'] < $ref['c1'] || $cell['col'] > $ref['c2']) {
                continue;
            }
            if ($cell['row'] < $ref['r1'] || $cell['row'] > $ref['r2']) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * @return array{coord: string, col: int, row: int}|null
     */
    private function parseAddr(string $addr): ?array
    {
        $addr = strtoupper(str_replace('$', '', trim($addr)));
        if (preg_match('/^([A-Z]{1,3})(\d+)$/', $addr, $match) !== 1) {
            return null;
        }
        try {
            $col = Coordinate::columnIndexFromString($match[1]) - 1;
        } catch (\Throwable) {
            return null;
        }

        return ['coord' => $match[1].$match[2], 'col' => $col, 'row' => (int) $match[2]];
    }

    /**
     * @return array{sheet: string, c1: int, r1: int, c2: int, r2: int}|null
     */
    private function rangeFrom(string $colA, int $rowA, string $colB, int $rowB, string $sheet): ?array
    {
        if ($rowA < 1 || $rowB < 1) {
            return null;
        }
        try {
            $c1 = Coordinate::columnIndexFromString($colA) - 1;
            $c2 = Coordinate::columnIndexFromString($colB) - 1;
        } catch (\Throwable) {
            return null;
        }

        return [
            'sheet' => $sheet,
            'c1' => min($c1, $c2),
            'r1' => min($rowA, $rowB),
            'c2' => max($c1, $c2),
            'r2' => max($rowA, $rowB),
        ];
    }

    private function sheetTitle(string $sheet): string
    {
        $sheet = trim($sheet);

        return preg_match('/^F\d+:\s*(.+)$/u', $sheet, $match) === 1 ? trim($match[1]) : $sheet;
    }

    private function norm(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
