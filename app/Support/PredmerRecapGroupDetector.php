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
        $positionRows = [];
        $maxPredmer = [];
        $qtyPredmer = [];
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
            if ($line->isObradaPosition()) {
                $positionRows[$key][$excelRow] = true;
            }
            $qty = $line->predmer_kolicina;
            if ($qty !== null && $qty !== '') {
                $qtyPredmer[$key] = max($qtyPredmer[$key] ?? 0, $excelRow);
            }
        }
        foreach ($qtyPredmer as $key => $qtyRow) {
            if ($qtyRow > 0) {
                $maxPredmer[$key] = $qtyRow;
            }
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
            if (preg_match('/rekapitulac/iu', $title) === 1) {
                continue;
            }
            $ukupnoIndex = $this->ukupnoIndex($excelGrids, $file, $sheet, $bucketKey);
            $detected = $this->detectSheet(
                is_array($grid['cells'] ?? null) ? $grid['cells'] : [],
                $book,
                $title,
                $ukupnoIndex,
                $predmerRows[$bucketKey] ?? [],
                (int) ($maxPredmer[$bucketKey] ?? 0),
                $positionRows[$bucketKey] ?? []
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
     * Jedna pozicija ide u tačno jednu, najužu grupu.
     * Zbir međuzbirova time ostaje isti kao zbir sheeta.
     *
     * @param  list<array{id: string, label: string, ranges: list<array{0: int, 1: int}>}>  $groups
     * @return list<string>
     */
    public function groupIdsForRow(array $groups, int $excelRow): array
    {
        $leafId = $this->groupIdForRow($groups, $excelRow);
        if ($leafId === null || $leafId === '' || $leafId === '_other') {
            return [];
        }

        return [$leafId];
    }

    /**
     * @param  array<string, array<string, mixed>>  $cells
     * @param  array<string, array<string, array<string, mixed>>>  $book
     * @param  array<int, true>  $predmerRows
     * @param  array<int, true>  $positionRows
     * @return array{groups: list<array{id: string, label: string, ranges: list<array{0: int, 1: int}>}>, nulla_label: string}
     */
    private function detectSheet(array $cells, array $book, string $sheetTitle, ?int $ukupnoIndex, array $predmerRows, int $maxPredmer, array $positionRows = []): array
    {
        $empty = ['groups' => [], 'nulla_label' => 'NULLA'];
        if ($cells === [] || $predmerRows === [] || $maxPredmer < 1) {
            return $empty;
        }

        $byRow = [];
        foreach ($cells as $coord => $cell) {
            if (! is_array($cell)) {
                continue;
            }
            $row = (int) ($cell['r'] ?? 0);
            if ($row < 1) {
                continue;
            }
            if (is_string($coord) && preg_match('/^[A-Z]+\d+$/i', $coord) === 1) {
                $cell['_coord'] = strtoupper($coord);
            }
            $byRow[$row][] = $cell;
        }

        $guessedUkupno = $this->guessUkupnoIndex($cells, $sheetTitle);
        if ($ukupnoIndex === null) {
            $ukupnoIndex = $guessedUkupno;
        } elseif (
            $guessedUkupno !== null
            && $guessedUkupno !== $ukupnoIndex
            && ! $this->columnHasAggregateSum($cells, $ukupnoIndex)
            && $this->columnHasAggregateSum($cells, $guessedUkupno)
        ) {
            // Sačuvan indeks nije kolona u kojoj stoje =SUM zbirovi (npr. F na šipovima).
            $ukupnoIndex = $guessedUkupno;
        }
        if ($ukupnoIndex === null) {
            return $empty;
        }

        $floor = $this->recapFloor($byRow, $maxPredmer, $ukupnoIndex, $book, $sheetTitle);
        $coverageLimit = max($maxPredmer, $floor);
        $candidates = [];
        foreach ($byRow as $row => $rowCells) {
            if (isset($positionRows[(int) $row])) {
                continue;
            }
            $label = $this->descriptionOnRow($rowCells, $book, $sheetTitle);
            if ($label === '' || $this->isGrandTotalLabel($label)) {
                continue;
            }
            $covered = [];
            $seen = [];
            foreach ($rowCells as $cell) {
                if (! is_array($cell)) {
                    continue;
                }
                $formula = trim((string) ($cell['f'] ?? $cell['formula'] ?? ''));
                if (! $this->isAggregateFormula($formula)) {
                    continue;
                }
                foreach ($this->totalCoverage($book, $sheetTitle, $formula, $ukupnoIndex, $predmerRows, 0, $seen) as $coveredRow) {
                    $covered[$coveredRow] = true;
                }
            }
            if ($covered === []) {
                continue;
            }
            $rows = array_keys($covered);
            sort($rows);
            $onPredmer = [];
            $touchesWork = false;
            foreach ($rows as $coveredRow) {
                if ($coveredRow === (int) $row) {
                    continue;
                }
                if ($coveredRow <= $coverageLimit || isset($predmerRows[$coveredRow])) {
                    $touchesWork = true;
                }
                $onPredmer[] = $coveredRow;
            }
            if ($onPredmer === [] || ! $touchesWork) {
                continue;
            }
            $rows = $onPredmer;
            $candidates[] = [
                'row' => (int) $row,
                'rows' => $rows,
                'label' => $label,
            ];
        }
        $candidates = $this->withoutRollupGroups($candidates);
        if ($candidates === []) {
            return $empty;
        }
        usort($candidates, fn (array $a, array $b) => $a['row'] <=> $b['row']);

        $groupsOut = [];
        foreach ($candidates as $candidate) {
            $groupsOut[] = [
                'id' => (string) count($groupsOut),
                'label' => $candidate['label'],
                'ranges' => $this->compactRanges($candidate['rows']),
            ];
        }

        return ['groups' => $groupsOut, 'nulla_label' => 'NULLA'];
    }

    /**
     * Poslednja pozicija predmera. Ukupno nalepjeno odmah ispod nje još je predmer.
     * Imenovana podgrupa (npr. „O1 Deo B _šipovi”) ostaje međuzbir, i kad nema naslova „rekapitulacija”.
     *
     * @param  array<int, list<array<string, mixed>>>  $byRow
     * @param  array<string, array<string, array<string, mixed>>>  $book
     */
    private function recapFloor(array $byRow, int $maxPredmer, int $ukupnoIndex, array $book = [], string $sheetTitle = ''): int
    {
        $floor = $maxPredmer;
        if ($floor < 1) {
            return 0;
        }
        $amountRow = $this->recapAmountRow($byRow, $maxPredmer, $ukupnoIndex);
        if ($amountRow > $floor && ! $this->namedSubgroupBefore($byRow, $floor, $amountRow, $ukupnoIndex, $book, $sheetTitle)) {
            return $amountRow - 1;
        }
        $heading = $this->recapHeadingRow($byRow, $maxPredmer);
        if ($heading > $floor) {
            return $heading;
        }
        $contentRows = [];
        foreach ($byRow as $row => $rowCells) {
            if ($this->rowHasUkupnoFormula($rowCells, $ukupnoIndex)) {
                $contentRows[] = (int) $row;
            }
        }
        sort($contentRows);
        $absorbed = 0;
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($contentRows as $contentRow) {
                if ($contentRow <= $floor) {
                    continue;
                }
                if ($contentRow > $floor + 3) {
                    break;
                }
                $label = $this->descriptionOnRow($byRow[$contentRow] ?? [], $book, $sheetTitle);
                if ($label !== '' && ! $this->isGrandTotalLabel($label)) {
                    break 2;
                }
                if ($label === '' && $absorbed >= 1) {
                    break 2;
                }
                $floor = (int) $contentRow;
                $absorbed++;
                $changed = true;
                break;
            }
        }

        return $floor;
    }

    /**
     * Završni zbir („Zbir svega ukupno”, „UKUPNO”, „SVEGA”). Podgrupa „Ukupno šipovi” nije.
     */
    private function isGrandTotalLabel(string $label): bool
    {
        $n = mb_strtolower(trim($label));
        $n = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $n) ?? $n;
        $words = preg_split('/\s+/u', trim($n)) ?: [];
        $rest = [];
        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }
            if (in_array($word, ['ukupno', 'укупно', 'zbir', 'збир', 'svega', 'свега', 'sve', 'све', 'suma', 'сума', 'rekapitulacija', 'рекапитулација', 'total', 'totale', 'totalno', 'za', 'i'], true)) {
                continue;
            }
            if (preg_match('/^(ukupn|zbir|sveg|sum[ae]|rekapitulac|total)/u', $word) === 1) {
                continue;
            }
            $rest[] = $word;
        }

        return $words !== [] && $rest === [];
    }

    /**
     * Zbir drugih redova. Proizvod količine i cene je pozicija.
     */
    private function isAggregateFormula(string $formula): bool
    {
        $formula = trim($formula);
        if ($formula === '' || ! str_starts_with(ltrim($formula), '=')) {
            return false;
        }
        if (preg_match('/\bSUM(?:IF|IFS)?\s*\(/i', $formula) === 1) {
            return true;
        }

        return ! str_contains($formula, '*');
    }

    /**
     * Imenovan međuzbir između poslednje pozicije i završnog zbira.
     *
     * @param  array<int, list<array<string, mixed>>>  $byRow
     * @param  array<string, array<string, array<string, mixed>>>  $book
     */
    private function namedSubgroupBefore(array $byRow, int $floor, int $beforeRow, int $ukupnoIndex, array $book, string $sheetTitle): bool
    {
        foreach ($byRow as $row => $rowCells) {
            $row = (int) $row;
            if ($row <= $floor || $row >= $beforeRow || ! $this->rowHasUkupnoFormula($rowCells, $ukupnoIndex)) {
                continue;
            }
            $label = $this->descriptionOnRow($rowCells, $book, $sheetTitle);
            if ($label !== '' && ! $this->isGrandTotalLabel($label)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Širi zbir koji već pokrivaju uže grupe nije poseban međuzbir.
     *
     * @param  list<array{row: int, rows: list<int>, label: string}>  $candidates
     * @return list<array{row: int, rows: list<int>, label: string}>
     */
    private function withoutRollupGroups(array $candidates): array
    {
        $kept = [];
        foreach ($candidates as $candidate) {
            $rollup = false;
            foreach ($candidates as $other) {
                if ($other['row'] === $candidate['row']) {
                    continue;
                }
                if (count($candidate['rows']) > count($other['rows']) && $this->coversAll($candidate['rows'], $other['rows'])) {
                    $rollup = true;
                    break;
                }
            }
            if (! $rollup) {
                $kept[] = $candidate;
            }
        }

        return $kept;
    }

    /**
     * Prvi iznos rekapitulacije: formula van kolone ukupno koja pokazuje na tu kolonu, npr. =G37.
     *
     * @param  array<int, list<array<string, mixed>>>  $byRow
     */
    private function recapAmountRow(array $byRow, int $maxPredmer, int $ukupnoIndex): int
    {
        $rows = array_keys($byRow);
        sort($rows);
        foreach ($rows as $row) {
            if ((int) $row <= $maxPredmer) {
                continue;
            }
            foreach ($byRow[$row] as $cell) {
                if (! is_array($cell)) {
                    continue;
                }
                $column = $this->coordColumn((string) ($cell['_coord'] ?? ''));
                if ($column === null || $column === $ukupnoIndex) {
                    continue;
                }
                $formula = trim((string) ($cell['f'] ?? $cell['formula'] ?? ''));
                if ($formula === '' || ! str_starts_with(ltrim($formula), '=')) {
                    continue;
                }
                foreach ($this->cellRefs($formula, '') as $ref) {
                    if ($this->coordColumn($ref['coord']) === $ukupnoIndex) {
                        return (int) $row;
                    }
                }
            }
        }

        return 0;
    }

    /**
     * Naslov rekapitulacije ispod predmera. Taj red i sve iznad njega nisu podgrupe.
     *
     * @param  array<int, list<array<string, mixed>>>  $byRow
     */
    private function recapHeadingRow(array $byRow, int $maxPredmer): int
    {
        $rows = array_keys($byRow);
        sort($rows);
        foreach ($rows as $row) {
            if ((int) $row <= $maxPredmer) {
                continue;
            }
            foreach ($byRow[$row] as $cell) {
                if (! is_array($cell)) {
                    continue;
                }
                $text = trim((string) ($cell['t'] ?? ''));
                if ($text === '' && isset($cell['v']) && (is_string($cell['v']) || is_numeric($cell['v']))) {
                    $text = trim((string) $cell['v']);
                }
                if ($text === '' || str_starts_with($text, '=')) {
                    continue;
                }
                if (preg_match('/rekapitulac/iu', $text) === 1) {
                    return (int) $row;
                }
            }
        }

        return 0;
    }

    /**
     * Zbir u koloni ukupno predmera. To je još predmer, ne podgrupa ispod njega.
     *
     * @param  list<array<string, mixed>>  $rowCells
     */
    private function rowHasUkupnoFormula(array $rowCells, int $ukupnoIndex): bool
    {
        foreach ($rowCells as $cell) {
            if (! is_array($cell)) {
                continue;
            }
            $formula = trim((string) ($cell['f'] ?? $cell['formula'] ?? ''));
            if ($formula === '' || ! str_starts_with(ltrim($formula), '=')) {
                continue;
            }
            $column = $this->coordColumn((string) ($cell['_coord'] ?? ''));
            if ($column === $ukupnoIndex) {
                return true;
            }
        }

        return false;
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
    private function columnHasAggregateSum(array $cells, int $index): bool
    {
        foreach ($cells as $coord => $cell) {
            if (! is_array($cell) || ! is_string($coord)) {
                continue;
            }
            $formula = trim((string) ($cell['f'] ?? $cell['formula'] ?? ''));
            if (preg_match('/\bSUM(?:IF|IFS)?\s*\(/i', $formula) !== 1) {
                continue;
            }
            if ($this->coordColumn($coord) === $index) {
                return true;
            }
        }

        return false;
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
            $formula = trim((string) ($cell['f'] ?? $cell['formula'] ?? ''));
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

        // Ključ je već indeks kolone (A = 0), ne slovo.
        return (int) array_key_first($counts);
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
            if ($range['c1'] !== $ukupnoIndex || $range['c2'] !== $ukupnoIndex) {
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
     * Opis na redu ispod predmera. =C83 nije naziv: naziv je tekst koji u C83 piše.
     *
     * @param  list<array<string, mixed>>  $cells
     * @param  array<string, array<string, array<string, mixed>>>  $book
     */
    private function descriptionOnRow(array $cells, array $book, string $sheetTitle): string
    {
        $best = '';
        foreach ($cells as $cell) {
            if (! is_array($cell)) {
                continue;
            }
            $text = $this->writtenDescription($cell, $book, $sheetTitle);
            if (! $this->isDescription($text) || mb_strlen($text) <= mb_strlen($best)) {
                continue;
            }
            $best = $text;
        }

        return $this->clip($best);
    }

    /**
     * @param  array<string, mixed>  $cell
     * @param  array<string, array<string, array<string, mixed>>>  $book
     */
    private function writtenDescription(array $cell, array $book, string $sheetTitle, int $depth = 0): string
    {
        $text = trim((string) ($cell['t'] ?? ''));
        if ($text === '' && isset($cell['v']) && (is_string($cell['v']) || is_numeric($cell['v']))) {
            $text = trim((string) $cell['v']);
        }
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        if ($this->isDescription($text)) {
            return $text;
        }
        if ($depth >= 2) {
            return '';
        }
        $formula = trim((string) ($cell['f'] ?? $cell['formula'] ?? ''));
        if ($formula === '' && str_starts_with($text, '=')) {
            $formula = $text;
        }
        $ref = $formula !== '' ? $this->loneCellRef($formula, $sheetTitle) : null;
        if ($ref === null || $this->norm($this->sheetTitle($ref['sheet'])) !== $this->norm($this->sheetTitle($sheetTitle))) {
            return '';
        }
        $target = $book[$this->norm($this->sheetTitle($ref['sheet']))][$ref['coord']] ?? null;
        if (! is_array($target)) {
            return '';
        }

        return $this->writtenDescription($target, $book, $ref['sheet'], $depth + 1);
    }

    private function isDescription(string $text): bool
    {
        $text = trim($text);
        if ($text === '' || str_starts_with($text, '=')) {
            return false;
        }
        if (preg_match('/\p{L}/u', $text) !== 1) {
            return false;
        }
        if (preg_match('/^\d{2}(?:[\s.\-]+\d{2,3}){1,4}$/u', $text) === 1) {
            return false;
        }
        if (preg_match('/^\[?\s*(kom|m|m2|m3|kg|l|rsd|din)\.?\s*\]?$/iu', $text) === 1) {
            return false;
        }

        return true;
    }

    /**
     * Redovi predmera koje formula ukupno sabira, uključujući =G177+G180 i referencu na SUM.
     *
     * @param  array<string, array<string, array<string, mixed>>>  $book
     * @param  array<int, true>  $predmerRows
     * @param  array<string, true>  $seen
     * @return list<int>
     */
    private function totalCoverage(array $book, string $sheetTitle, string $formula, int $ukupnoIndex, array $predmerRows, int $depth, array &$seen): array
    {
        $formula = trim($formula);
        if ($formula === '' || $depth > 8) {
            return [];
        }
        $seenKey = $this->norm($sheetTitle).'|'.$formula;
        if (isset($seen[$seenKey])) {
            return [];
        }
        $seen[$seenKey] = true;
        $rows = [];
        if (preg_match('/\bSUM(?:IF|IFS)?\s*\(/i', $formula) === 1) {
            foreach ($this->coveredRows($formula, $sheetTitle, $sheetTitle, $ukupnoIndex) as $row) {
                $rows[$row] = true;
            }
            $sheetKey = $this->norm($this->sheetTitle($sheetTitle));
            foreach ($this->rangesIn($formula, $sheetTitle) as $range) {
                if ($ukupnoIndex >= $range['c1'] && $ukupnoIndex <= $range['c2']) {
                    continue;
                }
                $r1 = min($range['r1'], $range['r2']);
                $r2 = max($range['r1'], $range['r2']);
                if ($r2 - $r1 > 80 || $range['c2'] - $range['c1'] > 6) {
                    continue;
                }
                for ($row = $r1; $row <= $r2; $row++) {
                    for ($col = $range['c1']; $col <= $range['c2']; $col++) {
                        try {
                            $coord = strtoupper(Coordinate::stringFromColumnIndex($col + 1)).$row;
                        } catch (\Throwable) {
                            continue;
                        }
                        $target = $book[$sheetKey][$coord] ?? null;
                        if (! is_array($target)) {
                            continue;
                        }
                        $next = trim((string) ($target['f'] ?? $target['formula'] ?? ''));
                        if ($next === '') {
                            continue;
                        }
                        foreach ($this->totalCoverage($book, $sheetTitle, $next, $ukupnoIndex, $predmerRows, $depth + 1, $seen) as $coveredRow) {
                            $rows[$coveredRow] = true;
                        }
                    }
                }
            }
        }
        foreach ($this->cellRefs($formula, $sheetTitle) as $ref) {
            if ($this->norm($this->sheetTitle($ref['sheet'])) !== $this->norm($this->sheetTitle($sheetTitle))) {
                continue;
            }
            $refRow = $this->coordRow($ref['coord']);
            $refCol = $this->coordColumn($ref['coord']);
            if ($refRow > 0 && $refCol === $ukupnoIndex && isset($predmerRows[$refRow])) {
                $rows[$refRow] = true;
            }
            $target = $book[$this->norm($this->sheetTitle($ref['sheet']))][$ref['coord']] ?? null;
            if (! is_array($target)) {
                continue;
            }
            $next = trim((string) ($target['f'] ?? $target['formula'] ?? ''));
            if ($next === '') {
                continue;
            }
            foreach ($this->totalCoverage($book, $ref['sheet'], $next, $ukupnoIndex, $predmerRows, $depth + 1, $seen) as $row) {
                $rows[$row] = true;
            }
        }
        $list = array_keys($rows);
        sort($list);

        return $list;
    }

    /**
     * @return list<array{sheet: string, coord: string}>
     */
    private function cellRefs(string $formula, string $sheetTitle): array
    {
        $body = preg_replace('/"[^"]*"/', '', $formula) ?? $formula;
        $body = str_replace('$', '', $body);
        if (preg_match_all('/(?:(?:\'([^\']+)\'|([A-Za-z0-9_ ]+))!)?([A-Z]{1,3}\d+)/iu', $body, $matches, PREG_SET_ORDER) < 1) {
            return [];
        }
        $refs = [];
        foreach ($matches as $match) {
            $sheet = trim((string) (($match[1] ?? '') !== '' ? $match[1] : (($match[2] ?? '') !== '' ? $match[2] : $sheetTitle)));
            $refs[] = [
                'sheet' => $this->sheetTitle($sheet),
                'coord' => strtoupper((string) $match[3]),
            ];
        }

        return $refs;
    }

    private function coordRow(string $coord): int
    {
        if (preg_match('/(\d+)$/', $coord, $match) !== 1) {
            return 0;
        }

        return (int) $match[1];
    }

    private function coordColumn(string $coord): ?int
    {
        if (preg_match('/^([A-Z]+)/i', $coord, $match) !== 1) {
            return null;
        }
        try {
            return Coordinate::columnIndexFromString($match[1]) - 1;
        } catch (\Throwable) {
            return null;
        }
    }

    private function clip(string $text): string
    {
        $text = trim($text);
        if (mb_strlen($text) > 140) {
            return mb_substr($text, 0, 137).'…';
        }

        return $text;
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
        $sheetGrids = is_array($meta['excel_sheet_grids'] ?? null) ? $meta['excel_sheet_grids'] : [];
        $recapTables = is_array($meta['excel_recap_tables'] ?? null) ? $meta['excel_recap_tables'] : [];

        $store = app(OfferComparisonSheetBlobStore::class);
        if ($store->tableReady() && ($formulas === [] || $rows === [] || $sheetGrids === [] || $recapTables === [])) {
            $needFormulas = $formulas === [];
            $needGrids = $grids === [];
            $needRows = $rows === [];
            $needSheets = $sheetGrids === [];
            $needRecap = $recapTables === [];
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
                if ($needSheets && is_array($payload['sheet_grid'] ?? null)) {
                    $sheetGrids[$key] = $payload['sheet_grid'];
                }
                if ($needRecap && is_array($payload['recap_table'] ?? null)) {
                    $recapTables[$key] = $payload['recap_table'];
                }
                if ($needRows) {
                    foreach (is_array($payload['grid_rows'] ?? null) ? $payload['grid_rows'] : [] as $matchKey => $row) {
                        $rows[(string) $matchKey] = $row;
                    }
                }
            }
        }

        $formulas = $this->mergeVisualFormulas($formulas, $sheetGrids);
        $formulas = $this->mergeVisualFormulas($formulas, $recapTables);

        return ['formulas' => $formulas, 'grids' => $grids, 'rows' => $rows];
    }

    /**
     * sheet_grid i recap_table drže formulu u "formula", formula_grid u "f".
     * Rekapitulacija ispod predmera je često samo u vizuelnoj mreži.
     *
     * @param  array<string, mixed>  $formulas
     * @param  array<string, mixed>  $visuals
     * @return array<string, mixed>
     */
    private function mergeVisualFormulas(array $formulas, array $visuals): array
    {
        foreach ($visuals as $key => $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $existing = is_array($formulas[$key] ?? null) ? $formulas[$key] : [];
            $cells = is_array($existing['cells'] ?? null) ? $existing['cells'] : [];
            $sheet = trim((string) ($existing['sheet'] ?? $grid['sheet'] ?? ''));
            if ($sheet === '' && is_string($key) && str_contains($key, '||')) {
                $sheet = trim(explode('||', $key, 2)[1] ?? '');
            }
            foreach (is_array($grid['rows'] ?? null) ? $grid['rows'] : [] as $visualRow) {
                if (! is_array($visualRow)) {
                    continue;
                }
                $excelRow = (int) ($visualRow['excel_row'] ?? 0);
                foreach (is_array($visualRow['cells'] ?? null) ? $visualRow['cells'] : [] as $cell) {
                    if (! is_array($cell) || ! empty($cell['skip'])) {
                        continue;
                    }
                    $coord = strtoupper(trim((string) ($cell['a'] ?? '')));
                    $index = isset($cell['i']) && is_numeric($cell['i']) ? (int) $cell['i'] : null;
                    if ($coord === '' && $index !== null && $excelRow > 0) {
                        try {
                            $coord = Coordinate::stringFromColumnIndex($index + 1).$excelRow;
                        } catch (\Throwable) {
                            $coord = '';
                        }
                    }
                    if ($coord === '') {
                        continue;
                    }
                    $prior = is_array($cells[$coord] ?? null) ? $cells[$coord] : [];
                    $formula = trim((string) ($cell['formula'] ?? $cell['f'] ?? ''));
                    if ($formula !== '' && trim((string) ($prior['f'] ?? '')) === '') {
                        $prior['f'] = $formula;
                    }
                    if ($excelRow > 0 && (int) ($prior['r'] ?? 0) < 1) {
                        $prior['r'] = $excelRow;
                    }
                    if ($index !== null && ! isset($prior['i'])) {
                        $prior['i'] = $index;
                    }
                    $text = trim((string) ($cell['t'] ?? ''));
                    if ($text !== '' && trim((string) ($prior['t'] ?? '')) === '') {
                        $prior['t'] = $text;
                    }
                    $cells[$coord] = $prior;
                }
            }
            if ($cells === []) {
                continue;
            }
            $existing['sheet'] = $sheet;
            $existing['cells'] = $cells;
            $formulas[$key] = $existing;
        }

        return $formulas;
    }
}
