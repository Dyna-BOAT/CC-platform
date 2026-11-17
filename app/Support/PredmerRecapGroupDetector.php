<?php

namespace App\Support;

use App\Models\OfferComparison;
use App\Models\OfferComparisonSheetBlob;
use App\Services\OfferComparison\OfferComparisonSheetBlobStore;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * Grupe radova iz rekapitulacije ispod predmera.
 * Ćelija ispod predmera može da bude SUM ili referenca na ćeliju koja sabira.
 * FI se ne čita iz tog bloka: opseg samo kaže koje pozicije ulaze u grupu.
 */
class PredmerRecapGroupDetector
{
    /**
     * @return array{
     *     sheets: array<string, array{groups: list<array{id: string, label: string, ranges: list<array{0: int, 1: int}>}>, nulla_label: string}>,
     *     rows: array<string, int>
     * }
     */
    public function forComparison(OfferComparison $comparison): array
    {
        $loaded = $this->load($comparison);
        $formulaGrids = $loaded['formulas'];
        $excelGrids = $loaded['grids'];
        $gridRows = $loaded['rows'];
        if ($formulaGrids === []) {
            return ['sheets' => [], 'rows' => []];
        }

        $predmerRows = [];
        $maxPredmer = [];
        $rowsByMatch = [];
        $sheetByKey = [];
        foreach ($comparison->lines as $line) {
            $matchKey = trim((string) ($line->match_key ?? ''));
            if ($matchKey === '') {
                continue;
            }
            $gridRow = is_array($gridRows[$matchKey] ?? null) ? $gridRows[$matchKey] : null;
            $excelRow = (int) ($gridRow['row'] ?? 0);
            if ($excelRow < 1) {
                continue;
            }
            $rowsByMatch[$matchKey] = $excelRow;
            $file = trim((string) ($line->source_file ?? ''));
            $sheet = trim((string) ($line->source_sheet ?? ''));
            $key = $file.'|'.$sheet;
            $sheetByKey[$key] = $this->sheetTitle($sheet);
            if (($gridRow['section'] ?? '') === 'recap') {
                continue;
            }
            $predmerRows[$key][$excelRow] = true;
            $maxPredmer[$key] = max($maxPredmer[$key] ?? 0, $excelRow);
        }

        $book = $this->cellsBySheet($formulaGrids);
        $sheets = [];
        foreach ($formulaGrids as $gridKey => $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $file = '';
            $sheet = trim((string) ($grid['sheet'] ?? ''));
            if (is_string($gridKey) && str_contains($gridKey, '||')) {
                [$file, $fromKey] = explode('||', $gridKey, 2);
                $file = trim($file);
                if ($sheet === '') {
                    $sheet = trim($fromKey);
                }
            }
            $bucketKey = $this->bucketKey($file, $sheet, $sheetByKey);
            if ($bucketKey === null) {
                continue;
            }
            $title = $sheetByKey[$bucketKey] ?? $this->sheetTitle($sheet);
            if (preg_match('/rekapitulac/iu', $title) === 1 && ($predmerRows[$bucketKey] ?? []) === []) {
                continue;
            }
            $ukupnoIndex = $this->ukupnoIndex($excelGrids, $file, $sheet, $bucketKey);
            $detected = $this->detectSheet(
                is_array($grid['cells'] ?? null) ? $grid['cells'] : [],
                $book,
                $title,
                $ukupnoIndex,
                $predmerRows[$bucketKey] ?? [],
                (int) ($maxPredmer[$bucketKey] ?? 0)
            );
            if ($detected['groups'] === []) {
                continue;
            }
            $sheets[$bucketKey] = $detected;
        }

        return ['sheets' => $sheets, 'rows' => $rowsByMatch];
    }

    /**
     * @param  list<array{id: string, label: string, ranges: list<array{0: int, 1: int}>}>  $groups
     */
    public function groupIdForRow(array $groups, int $excelRow): ?string
    {
        if ($excelRow < 1 || $groups === []) {
            return null;
        }
        $best = null;
        $bestSpan = PHP_INT_MAX;
        foreach ($groups as $group) {
            foreach ($group['ranges'] as $range) {
                $start = (int) ($range[0] ?? 0);
                $end = (int) ($range[1] ?? 0);
                if ($excelRow < $start || $excelRow > $end) {
                    continue;
                }
                $span = $end - $start;
                if ($span < $bestSpan) {
                    $bestSpan = $span;
                    $best = (string) $group['id'];
                }
            }
        }

        return $best;
    }

    /**
     * @param  array<string, array<string, mixed>>  $cells
     * @param  array<string, array<string, array<string, mixed>>>  $book
     * @param  array<int, true>  $predmerRows
     * @return array{groups: list<array{id: string, label: string, ranges: list<array{0: int, 1: int}>}>, nulla_label: string}
     */
    private function detectSheet(array $cells, array $book, string $sheetTitle, ?int $ukupnoIndex, array $predmerRows, int $maxPredmer): array
    {
        $empty = ['groups' => [], 'nulla_label' => 'NULLA'];
        if ($cells === [] || $predmerRows === [] || $maxPredmer < 1) {
            return $empty;
        }

        $byRow = [];
        foreach ($cells as $cell) {
            if (! is_array($cell)) {
                continue;
            }
            $row = (int) ($cell['r'] ?? 0);
            if ($row < 1) {
                continue;
            }
            $byRow[$row][] = $cell;
        }

        if ($ukupnoIndex === null) {
            $ukupnoIndex = $this->guessUkupnoIndex($cells, $sheetTitle);
        }
        if ($ukupnoIndex === null) {
            return $empty;
        }

        $candidates = [];
        foreach ($cells as $cell) {
            if (! is_array($cell)) {
                continue;
            }
            $formula = trim((string) ($cell['f'] ?? ''));
            $row = (int) ($cell['r'] ?? 0);
            if ($formula === '' || $row <= $maxPredmer) {
                continue;
            }
            $resolved = $this->resolveSum($book, $sheetTitle, $formula, $row);
            if ($resolved === null) {
                continue;
            }
            $covered = $this->coveredRows($resolved['formula'], $resolved['sheet'], $sheetTitle, $ukupnoIndex);
            if (count($covered) < 2) {
                continue;
            }
            $candidates[] = [
                'row' => $row,
                'rows' => $covered,
                'label' => $this->labelFor($byRow, $row, $ukupnoIndex),
                'source_row' => (int) $resolved['row'],
                'via_ref' => ! preg_match('/\bSUM(?:IF|IFS)?\s*\(/i', $formula),
            ];
        }
        if ($candidates === []) {
            return $empty;
        }
        usort($candidates, fn (array $a, array $b) => $a['row'] <=> $b['row']);

        $anchorRows = [];
        foreach ($candidates as $candidate) {
            $hits = 0;
            foreach ($candidate['rows'] as $coveredRow) {
                if (isset($predmerRows[$coveredRow])) {
                    $hits++;
                }
            }
            if ($hits < 2) {
                continue;
            }
            $anchorRows[$candidate['row']] = true;
            if ($candidate['source_row'] > 0) {
                $anchorRows[$candidate['source_row']] = true;
            }
        }

        $position = [];
        $nullaLabel = 'NULLA';
        $sawNulla = false;
        foreach ($candidates as $candidate) {
            $predmerHits = 0;
            $anchorHits = 0;
            foreach ($candidate['rows'] as $coveredRow) {
                if (isset($predmerRows[$coveredRow])) {
                    $predmerHits++;
                }
                if (isset($anchorRows[$coveredRow])) {
                    $anchorHits++;
                }
            }
            if ($predmerHits < 2 && $anchorHits >= 2) {
                $nullaLabel = $this->preferNullaLabel($candidate['label'], $nullaLabel, $sawNulla);
                $sawNulla = true;
                continue;
            }
            if ($predmerHits < 2) {
                if (! $sawNulla && preg_match('/\bnulla\b|\bnula\b/iu', $candidate['label']) === 1) {
                    $nullaLabel = $this->preferNullaLabel($candidate['label'], $nullaLabel, false);
                    $sawNulla = true;
                }
                continue;
            }
            $position[] = $candidate;
        }

        $groups = [];
        foreach ($position as $candidate) {
            $superset = false;
            foreach ($position as $other) {
                if ($other['row'] === $candidate['row'] && $other['rows'] === $candidate['rows']) {
                    continue;
                }
                if ($this->coversAll($candidate['rows'], $other['rows']) && count($candidate['rows']) > count($other['rows'])) {
                    $superset = true;
                    break;
                }
            }
            if ($superset) {
                if (! $sawNulla && preg_match('/\bnulla\b|\bnula\b|\bukupno\b/iu', $candidate['label']) === 1) {
                    $nullaLabel = $this->preferNullaLabel($candidate['label'], $nullaLabel, false);
                    $sawNulla = true;
                }
                continue;
            }
            $groups[] = $candidate;
        }

        $unique = [];
        $out = [];
        foreach ($groups as $candidate) {
            $signature = implode(',', $candidate['rows']);
            $label = trim((string) $candidate['label']);
            if (isset($unique[$signature])) {
                $index = $unique[$signature];
                $incomingVia = (bool) ($candidate['via_ref'] ?? false);
                if ($label !== '' && $incomingVia && ! ($out[$index]['via_ref'] ?? false)) {
                    $out[$index]['label'] = $label;
                    $out[$index]['via_ref'] = true;
                } elseif ($out[$index]['label'] === '' && $label !== '') {
                    $out[$index]['label'] = $label;
                }
                continue;
            }
            $unique[$signature] = count($out);
            $out[] = [
                'label' => $label,
                'via_ref' => (bool) ($candidate['via_ref'] ?? false),
                'ranges' => $this->compactRanges($candidate['rows']),
            ];
        }
        $groupsOut = [];
        foreach ($out as $row) {
            $groupsOut[] = [
                'id' => (string) count($groupsOut),
                'label' => $row['label'] !== '' ? $row['label'] : ('Grupa '.(count($groupsOut) + 1)),
                'ranges' => $row['ranges'],
            ];
        }

        return ['groups' => $groupsOut, 'nulla_label' => $nullaLabel];
    }

    /**
     * @param  array<string, mixed>  $metaGrids
     */
    private function ukupnoIndex(array $metaGrids, string $file, string $sheet, string $bucketKey): ?int
    {
        $keys = [
            trim($file).'||'.trim($sheet),
            trim($file).'||'.$this->sheetTitle($sheet),
        ];
        [$bucketFile, $bucketSheet] = array_pad(explode('|', $bucketKey, 2), 2, '');
        $keys[] = trim($bucketFile).'||'.trim($bucketSheet);
        foreach ($metaGrids as $gridKey => $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $gridSheet = $this->sheetTitle((string) ($grid['sheet'] ?? ''));
            if ($gridSheet !== '' && $gridSheet === $this->sheetTitle($bucketSheet)) {
                $keys[] = (string) $gridKey;
            }
        }
        foreach ($keys as $key) {
            $grid = $metaGrids[$key] ?? null;
            if (! is_array($grid) || ! isset($grid['ukupno_index']) || ! is_numeric($grid['ukupno_index'])) {
                continue;
            }

            return (int) $grid['ukupno_index'];
        }

        return null;
    }

    /**
     * @param  array<string, array<string, mixed>>  $cells
     */
    private function guessUkupnoIndex(array $cells, string $sheetTitle): ?int
    {
        $counts = [];
        foreach ($cells as $cell) {
            if (! is_array($cell)) {
                continue;
            }
            $formula = trim((string) ($cell['f'] ?? ''));
            if ($formula === '' || ! preg_match('/\bSUM(?:IF|IFS)?\s*\(/i', $formula)) {
                continue;
            }
            foreach ($this->rangesIn($formula, $sheetTitle) as $range) {
                if ($range['c1'] !== $range['c2']) {
                    continue;
                }
                $counts[$range['c1']] = ($counts[$range['c1']] ?? 0) + 1;
            }
        }
        if ($counts === []) {
            return null;
        }
        arsort($counts);
        $letter = (string) array_key_first($counts);

        try {
            return Coordinate::columnIndexFromString($letter) - 1;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Red ispod predmera može da bude =E41, a SUM stoji u E41.
     *
     * @param  array<string, array<string, array<string, mixed>>>  $book
     * @return array{formula: string, sheet: string, row: int}|null
     */
    private function resolveSum(array $book, string $sheetTitle, string $formula, int $ownRow, int $depth = 0, array $seen = []): ?array
    {
        $formula = trim($formula);
        if ($formula === '' || $depth > 6) {
            return null;
        }
        if (preg_match('/\bSUM(?:IF|IFS)?\s*\(/i', $formula) === 1) {
            return ['formula' => $formula, 'sheet' => $sheetTitle, 'row' => $ownRow];
        }
        $ref = $this->loneCellRef($formula, $sheetTitle);
        if ($ref === null) {
            return null;
        }
        $seenKey = $this->norm($ref['sheet']).'|'.$ref['coord'];
        if (isset($seen[$seenKey])) {
            return null;
        }
        $seen[$seenKey] = true;
        $cell = $book[$this->norm($this->sheetTitle($ref['sheet']))][$ref['coord']] ?? null;
        if (! is_array($cell)) {
            return null;
        }
        $next = trim((string) ($cell['f'] ?? ''));
        if ($next === '') {
            return null;
        }

        return $this->resolveSum(
            $book,
            $ref['sheet'],
            $next,
            (int) ($cell['r'] ?? 0),
            $depth + 1,
            $seen
        );
    }

    /**
     * @return array{sheet: string, coord: string}|null
     */
    private function loneCellRef(string $formula, string $currentSheet): ?array
    {
        $body = trim($formula);
        if (str_starts_with($body, '=')) {
            $body = trim(substr($body, 1));
        }
        $body = trim(ltrim($body, '+'));
        if (str_starts_with($body, '(') && str_ends_with($body, ')')) {
            $body = trim(substr($body, 1, -1));
        }
        $body = str_replace('$', '', $body);
        if (preg_match("/^(?:'([^']+)'|([^!]+))!([A-Z]{1,3}\d+)$/iu", $body, $m) === 1) {
            $sheet = trim((string) ($m[1] !== '' ? $m[1] : $m[2]));

            return ['sheet' => $this->sheetTitle($sheet), 'coord' => strtoupper($m[3])];
        }
        if (preg_match('/^([A-Z]{1,3}\d+)$/i', $body, $m) === 1) {
            return ['sheet' => $currentSheet, 'coord' => strtoupper($m[1])];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $formulaGrids
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function cellsBySheet(array $formulaGrids): array
    {
        $book = [];
        foreach ($formulaGrids as $gridKey => $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $title = trim((string) ($grid['sheet'] ?? ''));
            if ($title === '' && is_string($gridKey) && str_contains($gridKey, '||')) {
                $title = trim(explode('||', $gridKey, 2)[1] ?? '');
            }
            $title = $this->norm($this->sheetTitle($title));
            if ($title === '') {
                continue;
            }
            foreach (is_array($grid['cells'] ?? null) ? $grid['cells'] : [] as $coord => $cell) {
                if (! is_string($coord) || ! is_array($cell)) {
                    continue;
                }
                $book[$title][strtoupper($coord)] = $cell;
            }
        }

        return $book;
    }

    /**
     * @return list<int>
     */
    private function coveredRows(string $formula, string $formulaSheet, string $predmerSheet, int $ukupnoIndex): array
    {
        $rows = [];
        foreach ($this->rangesIn($formula, $formulaSheet, $predmerSheet) as $range) {
            if ($ukupnoIndex < $range['c1'] || $ukupnoIndex > $range['c2']) {
                continue;
            }
            $start = min($range['r1'], $range['r2']);
            $end = max($range['r1'], $range['r2']);
            if ($end - $start > 4000) {
                continue;
            }
            for ($row = $start; $row <= $end; $row++) {
                $rows[$row] = true;
            }
        }
        $list = array_keys($rows);
        sort($list);

        return $list;
    }

    /**
     * @return list<array{c1: int, c2: int, r1: int, r2: int}>
     */
    private function rangesIn(string $formula, string $formulaSheet, ?string $targetSheet = null): array
    {
        $targetSheet = $targetSheet ?? $formulaSheet;
        $ranges = [];
        if (! preg_match_all('/\bSUM(?:IF|IFS)?\s*\(\s*([^)]*)\)/i', $formula, $matches)) {
            return [];
        }
        foreach ($matches[0] as $i => $full) {
            $args = $this->splitArgs((string) ($matches[1][$i] ?? ''));
            $target = $args[0] ?? '';
            if (preg_match('/\bSUMIF/i', $full) === 1 && isset($args[2]) && trim($args[2]) !== '') {
                $target = $args[2];
            }
            foreach ($this->splitArgs($target) as $part) {
                $parsed = $this->parseRange($part, $formulaSheet, $targetSheet);
                if ($parsed !== null) {
                    $ranges[] = $parsed;
                }
            }
        }

        return $ranges;
    }

    /**
     * @return array{c1: int, c2: int, r1: int, r2: int}|null
     */
    private function parseRange(string $part, string $formulaSheet, string $targetSheet): ?array
    {
        $part = str_replace('$', '', trim($part));
        if ($part === '') {
            return null;
        }
        $rangeSheet = $formulaSheet;
        if (preg_match("/^(?:'([^']+)'|([^'!]+))!(.+)$/u", $part, $m) === 1) {
            $rangeSheet = trim((string) ($m[1] !== '' ? $m[1] : $m[2]));
            $part = trim((string) $m[3]);
        }
        if ($this->norm($this->sheetTitle($rangeSheet)) !== $this->norm($this->sheetTitle($targetSheet))) {
            return null;
        }
        if (preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/i', $part, $m) === 1) {
            return $this->rangeFrom($m[1], (int) $m[2], $m[3], (int) $m[4]);
        }
        if (preg_match('/^([A-Z]+)(\d+)$/i', $part, $m) === 1) {
            return $this->rangeFrom($m[1], (int) $m[2], $m[1], (int) $m[2]);
        }

        return null;
    }

    /**
     * @return array{c1: int, c2: int, r1: int, r2: int}|null
     */
    private function rangeFrom(string $colA, int $rowA, string $colB, int $rowB): ?array
    {
        try {
            $c1 = Coordinate::columnIndexFromString($colA) - 1;
            $c2 = Coordinate::columnIndexFromString($colB) - 1;
        } catch (\Throwable) {
            return null;
        }

        return [
            'c1' => min($c1, $c2),
            'c2' => max($c1, $c2),
            'r1' => $rowA,
            'r2' => $rowB,
        ];
    }

    /**
     * @return list<string>
     */
    private function splitArgs(string $args): array
    {
        $out = [];
        $buf = '';
        $depth = 0;
        $len = strlen($args);
        for ($i = 0; $i < $len; $i++) {
            $ch = $args[$i];
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth = max(0, $depth - 1);
            }
            if ($ch === ',' && $depth === 0) {
                $out[] = trim($buf);
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        if (trim($buf) !== '') {
            $out[] = trim($buf);
        }

        return $out;
    }

    /**
     * @param  array<int, list<array<string, mixed>>>  $byRow
     */
    private function labelFor(array $byRow, int $row, int $ukupnoIndex): string
    {
        $floor = max(1, $row - 3);
        for ($cursor = $row; $cursor >= $floor; $cursor--) {
            $text = $this->rowText($byRow[$cursor] ?? [], $ukupnoIndex);
            if ($text === '') {
                continue;
            }
            if ($cursor !== $row && preg_match('/rekapitulac/iu', $text) === 1) {
                continue;
            }

            return $text;
        }

        return '';
    }

    /**
     * @param  list<array<string, mixed>>  $cells
     */
    private function rowText(array $cells, int $ukupnoIndex): string
    {
        $parts = [];
        foreach ($cells as $cell) {
            $index = (int) ($cell['i'] ?? -1);
            if ($index < 0 || $index >= $ukupnoIndex) {
                continue;
            }
            if (trim((string) ($cell['f'] ?? '')) !== '') {
                continue;
            }
            $text = trim((string) ($cell['t'] ?? $cell['v'] ?? ''));
            if ($text === '' || is_numeric(str_replace([' ', ','], ['', '.'], $text))) {
                continue;
            }
            $parts[$index] = preg_replace('/\s+/u', ' ', $text) ?? $text;
        }
        if ($parts === []) {
            return '';
        }
        ksort($parts);
        $label = trim(implode(' ', $parts));
        if (mb_strlen($label) > 140) {
            $label = mb_substr($label, 0, 137).'…';
        }

        return $label;
    }

    /**
     * @param  list<int>  $rows
     * @return list<array{0: int, 1: int}>
     */
    private function compactRanges(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $ranges = [];
        $start = $rows[0];
        $prev = $rows[0];
        $count = count($rows);
        for ($i = 1; $i < $count; $i++) {
            $row = $rows[$i];
            if ($row === $prev + 1) {
                $prev = $row;
                continue;
            }
            $ranges[] = [$start, $prev];
            $start = $row;
            $prev = $row;
        }
        $ranges[] = [$start, $prev];

        return $ranges;
    }

    /**
     * @param  list<int>  $outer
     * @param  list<int>  $inner
     */
    private function coversAll(array $outer, array $inner): bool
    {
        if ($inner === []) {
            return false;
        }
        $flip = array_flip($outer);
        foreach ($inner as $row) {
            if (! isset($flip[$row])) {
                return false;
            }
        }

        return true;
    }

    private function preferNullaLabel(string $label, string $current, bool $already): string
    {
        $label = trim($label);
        if ($label === '') {
            return $current;
        }
        if (preg_match('/\bnulla\b|\bnula\b/iu', $label) === 1) {
            return $label;
        }
        if (! $already && preg_match('/\bukupno\b/iu', $label) === 1) {
            return $label;
        }

        return $current;
    }

    /**
     * @param  array<string, string>  $sheetByKey
     */
    private function bucketKey(string $file, string $sheet, array $sheetByKey): ?string
    {
        $direct = trim($file).'|'.trim($sheet);
        if (isset($sheetByKey[$direct])) {
            return $direct;
        }
        $title = $this->norm($this->sheetTitle($sheet));
        $found = null;
        foreach ($sheetByKey as $key => $known) {
            [$knownFile, $knownSheet] = array_pad(explode('|', $key, 2), 2, '');
            if ($file !== '' && $this->norm($knownFile) !== $this->norm($file)) {
                continue;
            }
            if ($this->norm($known) !== $title && $this->norm($this->sheetTitle($knownSheet)) !== $title) {
                continue;
            }
            if ($found !== null && $found !== $key) {
                return null;
            }
            $found = $key;
        }

        return $found;
    }

    private function sheetTitle(string $sheet): string
    {
        $sheet = trim($sheet);

        return preg_match('/^F\d+:\s*(.+)$/u', $sheet, $m) === 1 ? trim($m[1]) : $sheet;
    }

    private function norm(string $value): string
    {
        $value = mb_strtolower(trim($value));

        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }

    /**
     * @return array{formulas: array<string, mixed>, grids: array<string, mixed>, rows: array<string, mixed>}
     */
    private function load(OfferComparison $comparison): array
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $formulas = is_array($meta['excel_formula_grids'] ?? null) ? $meta['excel_formula_grids'] : [];
        $grids = is_array($meta['excel_grids'] ?? null) ? $meta['excel_grids'] : [];
        $rows = is_array($meta['excel_grid_rows'] ?? null) ? $meta['excel_grid_rows'] : [];
        if ($formulas !== [] && $rows !== []) {
            return ['formulas' => $formulas, 'grids' => $grids, 'rows' => $rows];
        }

        $store = app(OfferComparisonSheetBlobStore::class);
        if (! $store->tableReady()) {
            return ['formulas' => $formulas, 'grids' => $grids, 'rows' => $rows];
        }

        $needFormulas = $formulas === [];
        $needGrids = $grids === [];
        $needRows = $rows === [];
        $blobs = OfferComparisonSheetBlob::query()
            ->where('offer_comparison_id', $comparison->id)
            ->get(['source_file', 'source_sheet', 'payload']);
        foreach ($blobs as $blob) {
            $payload = is_array($blob->payload) ? $blob->payload : [];
            $key = OfferComparisonSheetBlob::packKey((string) $blob->source_file, (string) $blob->source_sheet);
            if ($needFormulas && is_array($payload['formula_grid'] ?? null)) {
                $formulas[$key] = $payload['formula_grid'];
            }
            if ($needGrids && is_array($payload['excel_grid'] ?? null)) {
                $grids[$key] = $payload['excel_grid'];
            }
            if ($needRows) {
                foreach (is_array($payload['grid_rows'] ?? null) ? $payload['grid_rows'] : [] as $matchKey => $row) {
                    $rows[(string) $matchKey] = $row;
                }
            }
        }

        return ['formulas' => $formulas, 'grids' => $grids, 'rows' => $rows];
    }
}
