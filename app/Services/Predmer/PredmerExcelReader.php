<?php

namespace App\Services\Predmer;

use App\Support\ExcelFormulaLinks;
use App\Support\ExcelSheetFormulaMap;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Settings as SpreadsheetSettings;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\BaseDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PredmerExcelReader
{
    /** @var array<int|string, array<string, mixed>> */
    private array $cellStyleByXf = [];

    /**
     * @param  list<string>|null  $onlySheets  null = svi sheet-ovi
     * @param  list<string>  $originalGridSheets  zadržano zbog poziva; ceo sheet se kopira uvek
     * @param  (callable(string): void)|null  $onProgress
     * @return list<array{sheet: string, row_number: int, cells: array<string, mixed>}>
     */
    /**
     * @param  array<string, array<string, int|null>>  $columnOverrides  sheet title => role => index
     */
    public function readFile(string $path, ?array $onlySheets = null, array $originalGridSheets = [], ?callable $onProgress = null, array $columnOverrides = []): array
    {
        if (str_ends_with(strtolower($path), '.csv')) {
            return $this->readCsv($path, $columnOverrides);
        }
        $out = [];
        $onProgress && $onProgress('Čitam mape formula iz Excela…');
        $formulaPack = ExcelSheetFormulaMap::read($path);
        $formulaMaps = $formulaPack['formulas'];
        $cachedMaps = $formulaPack['cached'];
        $onProgress && $onProgress('Učitavam Excel u memoriju…');
        $reader = IOFactory::createReaderForFile($path);
        if (method_exists($reader, 'setReadEmptyCells')) {
            $reader->setReadEmptyCells(false);
        }
        $ss = $this->loadSpreadsheet($path, $reader);
        unset($reader);
        try {
        $definedNames = $this->definedNames($path, $ss);
        $definedNamesAttached = false;
        $orphanGrids = [];
        $onProgress && $onProgress('Čitam slike iz Excela…');
        $inCellImages = $this->inCellImagesBySheet($path);
        // Kopija liste — posle svakog sheet-a disconnectCells (parent=null).
        $sheets = $ss->getAllSheets();
        $sheetTotal = count($sheets);
        $sheetOrdinal = 0;
        foreach ($sheets as $sheetIndex => $sheet) {
            $sheetOrdinal++;
            $title = (string) $sheet->getTitle();
            $this->cellStyleByXf = [];
            // Sheets outside the selected set still contribute formula grids so
            // rekapitulacija cross-sheet formulas can recalculate later.
            // Skip full toArray() (evaluates every formula) — formulaGrid reads
            // cells + formula/cached maps directly.
            if ($onlySheets !== null && ! $this->sheetMatches($title, $onlySheets)) {
                $onProgress && $onProgress('Formule (van izbora) '.$sheetOrdinal.'/'.$sheetTotal.': '.$title);
                $formulaByCell = $formulaMaps[trim($title)] ?? [];
                $cachedByCell = $cachedMaps[trim($title)] ?? [];
                $formulaGrid = $this->formulaGrid($sheet, [], $formulaByCell, $cachedByCell);
                if (($formulaGrid['cells'] ?? []) !== []) {
                    $orphanGrids[$title] = $formulaGrid;
                }
                $sheet->disconnectCells();
                unset($sheets[$sheetIndex], $sheet);

                continue;
            }
            $onProgress && $onProgress('Sheet '.$sheetOrdinal.'/'.$sheetTotal.': '.$title.' — vrednosti…');
            $formulaByCell = $formulaMaps[trim($title)] ?? [];
            $cachedByCell = $cachedMaps[trim($title)] ?? [];
            // Never evaluate formulas on import — only Excel cached <v> values.
            // Live recalc runs later on unit-price pick / stamp / predmer JC edit.
            $rows = $this->hydrateRowsWithCachedValues(
                $this->sheetValuesArray($sheet),
                $formulaByCell,
                $cachedByCell
            );
            $hi = $this->headerIndex($rows);
            if ($hi === null) {
                $width = max(
                    $this->usedWidth($sheet, 1, max(1, count($rows))),
                    $this->formulaWidth($formulaByCell, 1, max(1, count($rows)))
                );
                $onProgress && $onProgress('Sheet '.$sheetOrdinal.'/'.$sheetTotal.': '.$title.' — prikaz…');
                $sheetGrid = $rows !== [] ? $this->recapTable($sheet, $rows, 0, $width, $formulaByCell, $cachedByCell) : null;
                $formulaGrid = $this->formulaGrid($sheet, $rows, $formulaByCell, $cachedByCell);
                if ($sheetGrid !== null || ($formulaGrid['cells'] ?? []) !== []) {
                    $item = [
                        'sheet' => $sheet->getTitle(),
                        'row_number' => 1,
                        'grid_section' => 'predmer',
                        'cells' => [],
                        'grid_headers' => [],
                        'grid_values' => [' '],
                        'grid_formulas' => [],
                        'grid_raw' => [],
                        'grid_images' => [],
                        'layout_cells' => [],
                    ];
                    if ($sheetGrid !== null) {
                        $item['sheet_grid'] = $sheetGrid;
                    }
                    if (($formulaGrid['cells'] ?? []) !== []) {
                        $item['formula_grid'] = $formulaGrid;
                    }
                    $out[] = $item;
                }
                unset($rows, $sheetGrid, $formulaGrid);
                $sheet->disconnectCells();
                unset($sheets[$sheetIndex], $sheet);

                continue;
            }
            $headerRow = $rows[$hi] ?? [];
            $columnMap = $this->columnMapForSheet($headerRow, $columnOverrides[trim($title)] ?? null);
            $headers = $this->headers($headerRow);
            $gridHeaders = $this->gridHeaders($headerRow);
            $imagesByRow = $this->imagesByRow($sheet);
            $this->mergeRowImages($imagesByRow, $inCellImages[$title] ?? []);
            $gridCount = max(count($gridHeaders), $this->maxImageColumn($imagesByRow) + 1);
            for ($c = count($gridHeaders); $c < $gridCount; $c++) {
                $gridHeaders[] = 'Kolona '.($c + 1);
            }
            $headerHeightPx = $this->rowHeightPx($sheet, $hi + 1);
            $recapAt = $this->recapStartIndex($rows, $hi);
            $recapWidth = $gridCount;
            $recapTable = null;
            if ($recapAt !== null) {
                $recapWidth = max($gridCount, $this->usedWidth($sheet, $recapAt + 1, count($rows)));
                $recapWidth = max($recapWidth, $this->formulaWidth($formulaByCell, $recapAt + 1, count($rows)));
                $onProgress && $onProgress('Sheet '.$sheetOrdinal.'/'.$sheetTotal.': '.$title.' — rekapitulacija…');
                $recapTable = $this->recapTable($sheet, $rows, $recapAt, $recapWidth, $formulaByCell, $cachedByCell);
            }
            $formulaGrid = $this->formulaGrid($sheet, $rows, $formulaByCell, $cachedByCell);
            $formulaGridAttached = false;
            $sheetWidth = max(
                $gridCount,
                $this->usedWidth($sheet, 1, count($rows)),
                $this->formulaWidth($formulaByCell, 1, count($rows))
            );
            $onProgress && $onProgress('Sheet '.$sheetOrdinal.'/'.$sheetTotal.': '.$title.' — prikaz grida…');
            $sheetGrid = $rows !== [] ? $this->recapTable($sheet, $rows, 0, $sheetWidth, $formulaByCell, $cachedByCell) : null;
            $sheetGridAttached = false;
            $recapAttached = false;
            $sheetUsedWidth = max(
                $gridCount,
                $recapWidth,
                $this->usedWidth($sheet, 1, count($rows)),
                $this->formulaWidth($formulaByCell, 1, count($rows))
            );
            $layoutWidth = $sheetUsedWidth;
            $onProgress && $onProgress('Sheet '.$sheetOrdinal.'/'.$sheetTotal.': '.$title.' — redovi…');
            for ($i = $hi + 1, $n = count($rows); $i < $n; $i++) {
                $row = $rows[$i] ?? [];
                $isRecap = $recapAt !== null && $i >= $recapAt;
                $count = max($isRecap ? $recapWidth : $gridCount, $sheetUsedWidth);
                if ($sheetGrid !== null) {
                    $count = max($count, $sheetWidth);
                }
                $assoc = $this->assoc($headers, $headerRow, $row);
                $assoc = $this->applyColumnMap($assoc, $row, $columnMap);
                $gridValues = $this->gridValues($row, $count);
                $gridFormulas = $this->formulaValues($sheet, $i + 1, $count, $formulaByCell);
                $gridRaw = $this->rawValues($sheet, $i + 1, $count);
                $rowImages = $imagesByRow[$i + 1] ?? [];
                if (! $isRecap && $this->empty($assoc) && ! $this->gridHasText($gridValues) && $rowImages === [] && ! $this->rowHasFormula($formulaByCell, $i + 1)) {
                    continue;
                }
                if ($isRecap && ! $this->gridHasText($gridValues) && $gridFormulas === [] && $rowImages === []) {
                    continue;
                }
                $item = [
                    'sheet' => $sheet->getTitle(),
                    'row_number' => $i + 1,
                    'grid_section' => $isRecap ? 'recap' : 'predmer',
                    'cells' => $assoc,
                    'grid_headers' => $gridHeaders,
                    'grid_values' => $gridValues,
                    'grid_formulas' => $gridFormulas,
                    'grid_raw' => $gridRaw,
                    'grid_images' => $rowImages,
                    'grid_row_height_px' => $this->rowHeightPx($sheet, $i + 1),
                    'grid_header_height_px' => $headerHeightPx,
                    'grid_cena_index' => $columnMap['cena'] ?? null,
                    'grid_ukupno_index' => $columnMap['ukupno'] ?? null,
                    'layout_cells' => $this->layoutCells($sheet, $i + 1, max($count, $layoutWidth), $formulaByCell, $row, $cachedByCell),
                ];
                if ($recapTable !== null && ! $recapAttached) {
                    $item['recap_table'] = $recapTable;
                    $recapAttached = true;
                }
                if ($sheetGrid !== null && ! $sheetGridAttached) {
                    $item['sheet_grid'] = $sheetGrid;
                    $sheetGridAttached = true;
                }
                if (! $formulaGridAttached && ($formulaGrid['cells'] ?? []) !== []) {
                    $item['formula_grid'] = $formulaGrid;
                    $formulaGridAttached = true;
                }
                if (! $definedNamesAttached && $definedNames !== []) {
                    $item['defined_names'] = $definedNames;
                    $definedNamesAttached = true;
                }
                $out[] = $item;
            }
            unset($rows, $sheetGrid, $formulaGrid, $recapTable, $imagesByRow);
            $sheet->disconnectCells();
            unset($sheets[$sheetIndex], $sheet);
            if (function_exists('gc_collect_cycles')) {
                gc_collect_cycles();
            }
        }
        if ($out !== [] && $orphanGrids !== []) {
            $out[0]['extra_formula_grids'] = $orphanGrids;
        }
        } finally {
            $ss->disconnectWorksheets();
            unset($ss, $sheets, $formulaPack, $formulaMaps, $cachedMaps, $inCellImages, $orphanGrids);
            try {
                SpreadsheetSettings::getCache()->clear();
            } catch (\Throwable) {
                // ignore
            }
            if (function_exists('gc_collect_cycles')) {
                gc_collect_cycles();
            }
        }

        return $out;
    }

    /**
     * toArray() ide do getHighestRow/Column (često “ghost” opseg) → OOM.
     * Čitamo samo data opseg, sa hard cap-om.
     *
     * @return list<list<mixed>>
     */
    private function sheetValuesArray(Worksheet $sheet): array
    {
        $maxRow = min(5000, max(1, (int) $sheet->getHighestDataRow()));
        $maxColIndex = min(
            256,
            max(1, Coordinate::columnIndexFromString($sheet->getHighestDataColumn() ?: 'A'))
        );
        $maxCol = Coordinate::stringFromColumnIndex($maxColIndex);

        return $sheet->rangeToArray(
            "A1:{$maxCol}{$maxRow}",
            null,
            false,
            true,
            false
        );
    }

    /**
     * Kolone jedinične cene i ukupno, po sheetu, kako su prepoznate pri čitanju predmera.
     *
     * @return array<string, array{cena: ?int, ukupno: ?int}>
     */
    public function priceColumnsBySheet(string $path): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: '');
        if (in_array($ext, ['csv', 'pdf'], true)) {
            return [];
        }

        $ss = $this->loadSpreadsheet($path);
        $out = [];
        $formulaPack = ExcelSheetFormulaMap::read($path);
        $formulaMaps = $formulaPack['formulas'];
        $cachedMaps = $formulaPack['cached'];
        foreach ($ss->getAllSheets() as $sheet) {
            $title = trim((string) $sheet->getTitle());
            $rows = $this->hydrateRowsWithCachedValues(
                $this->sheetValuesArray($sheet),
                $formulaMaps[$title] ?? [],
                $cachedMaps[$title] ?? []
            );
            $hi = $this->headerIndex($rows);
            if ($hi === null) {
                continue;
            }
            $map = $this->buildColumnMap($rows[$hi] ?? []);
            $out[$sheet->getTitle()] = [
                'cena' => $map['cena'] ?? null,
                'ukupno' => $map['ukupno'] ?? null,
            ];
        }
        $ss->disconnectWorksheets();
        unset($ss);

        return $out;
    }

    /**
     * @return list<string>
     */
    public function listSheetNames(string $path): array
    {
        if (str_ends_with(strtolower($path), '.csv')) {
            return ['CSV'];
        }

        $fromZip = $this->listSheetNamesFromZip($path);
        if ($fromZip !== []) {
            return $fromZip;
        }

        try {
            $ss = $this->loadSpreadsheet($path);

            return array_map(fn ($sheet) => (string) $sheet->getTitle(), $ss->getAllSheets());
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Fast sheet titles from xlsx without PhpSpreadsheet load.
     *
     * @return list<string>
     */
    private function listSheetNamesFromZip(string $path): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: '');
        if (! in_array($ext, ['xlsx', 'xlsm'], true) || ! is_file($path)) {
            return [];
        }
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            return [];
        }
        $workbook = $zip->getFromName('xl/workbook.xml');
        $zip->close();
        if (! is_string($workbook) || $workbook === '') {
            return [];
        }
        $xml = @simplexml_load_string($workbook);
        if ($xml === false) {
            return [];
        }
        $xml->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $nodes = $xml->xpath('//m:sheets/m:sheet') ?: [];
        $names = [];
        foreach ($nodes as $node) {
            $name = trim((string) ($node['name'] ?? ''));
            if ($name !== '') {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Replace formula cells with Excel's cached numeric result so import stays
     * numeric without PhpSpreadsheet calculation.
     *
     * @param  list<list<mixed>>  $rows
     * @param  array<string, string>  $formulaByCell
     * @param  array<string, float|int>  $cachedByCell
     * @return list<list<mixed>>
     */
    private function hydrateRowsWithCachedValues(array $rows, array $formulaByCell, array $cachedByCell): array
    {
        foreach ($rows as $r => $row) {
            if (! is_array($row)) {
                continue;
            }
            foreach ($row as $c => $val) {
                $coord = Coordinate::stringFromColumnIndex(((int) $c) + 1).(((int) $r) + 1);
                $mapped = $formulaByCell[$coord] ?? '';
                $isFormula = (is_string($mapped) && str_starts_with($mapped, '='))
                    || (is_string($val) && str_starts_with(ltrim($val), '='));
                if (! $isFormula) {
                    continue;
                }
                $cached = $cachedByCell[$coord] ?? null;
                if (is_int($cached) || is_float($cached)) {
                    $rows[$r][$c] = $cached;
                }
            }
        }

        return $rows;
    }

    /**
     * @param  list<string>  $onlySheets
     */
    private function sheetMatches(string $title, array $onlySheets): bool
    {
        $normalized = mb_strtolower(trim($title));
        foreach ($onlySheets as $sheet) {
            if (mb_strtolower(trim((string) $sheet)) === $normalized) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, array<string, int|null>>  $columnOverrides
     */
    private function readCsv(string $path, array $columnOverrides = []): array
    {
        $rows = [];
        if (($h = fopen($path, 'r')) === false) {
            return [];
        }
        while (($d = fgetcsv($h, 0, ';')) !== false) {
            $rows[] = $d;
        }
        fclose($h);
        $hi = $this->headerIndex($rows) ?? 0;
        $headerRow = $rows[$hi] ?? [];
        $columnMap = $this->columnMapForSheet($headerRow, $columnOverrides['CSV'] ?? null);
        $headers = $this->headers($headerRow);
        $gridHeaders = $this->gridHeaders($headerRow);
        $gridCount = count($gridHeaders);
        $out = [];
        for ($i = $hi + 1, $n = count($rows); $i < $n; $i++) {
            $row = $rows[$i] ?? [];
            $assoc = $this->assoc($headers, $headerRow, $row);
            $assoc = $this->applyColumnMap($assoc, $row, $columnMap);
            $gridValues = $this->gridValues($row, $gridCount);
            if ($this->empty($assoc) && ! $this->gridHasText($gridValues)) {
                continue;
            }
            $out[] = [
                'sheet' => 'CSV',
                'row_number' => $i + 1,
                'cells' => $assoc,
                'grid_headers' => $gridHeaders,
                'grid_values' => $gridValues,
                'grid_cena_index' => $columnMap['cena'] ?? null,
                'grid_ukupno_index' => $columnMap['ukupno'] ?? null,
            ];
        }

        return $out;
    }

    private function headerIndex(array $rows): ?int
    {
        $best = null;
        $bestScore = 0;
        foreach (array_slice($rows, 0, 40) as $i => $row) {
            $score = $this->scoreHeaderRow($row);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $i;
            }
        }

        if ($best !== null && $bestScore >= 3) {
            return $best;
        }

        return isset($rows[0]) ? 0 : null;
    }

    /** @param list<mixed> $row */
    private function scoreHeaderRow(array $row): int
    {
        $hasPoz = false;
        $hasOpis = false;
        $hasKolicina = false;
        $hasJm = false;

        foreach ($row as $cell) {
            $raw = trim((string) $cell);
            if ($raw === '') {
                continue;
            }
            $slug = Str::slug($raw, '_');
            $lower = mb_strtolower($raw);

            if (
                in_array($slug, ['poz', 'poz_', 'r_br', 'rb', 'br', 'redni_broj', 'sifra'], true)
                || preg_match('/^poz\.?$/u', $lower)
                || str_contains($slug, 'sifra')
                || str_contains($lower, 'šifra')
            ) {
                $hasPoz = true;
            }
            if (str_contains($slug, 'opis') || str_contains($lower, 'opis radova') || $lower === 'naziv') {
                $hasOpis = true;
            }
            if (str_contains($slug, 'kolicina') || str_contains($lower, 'količina') || $slug === 'kol' || str_contains($lower, 'količ')) {
                $hasKolicina = true;
            }
            if (\App\Support\PredmerHeaderColumns::kind($raw) === 'jm') {
                $hasJm = true;
            }
        }

        $score = ($hasPoz ? 1 : 0) + ($hasOpis ? 2 : 0) + ($hasKolicina ? 2 : 0) + ($hasJm ? 2 : 0);
        $line = implode(' ', array_map('strval', $row));
        if (mb_strlen(trim((string) ($row[0] ?? ''))) > 100) {
            $score -= 4;
        }
        if (preg_match('/predmer.*predračun|predmer.*predracun/ui', $line)) {
            $score -= 3;
        }

        return $score;
    }

    /**
     * @param  list<mixed>  $headerRow
     * @return array{redni_broj: ?int, poz: ?int, sifra: ?int, opis: ?int, jm: ?int, kolicina: ?int, cena: ?int, ukupno: ?int}
     */
    private function buildColumnMap(array $headerRow): array
    {
        $map = [
            'redni_broj' => null,
            'poz' => null,
            'sifra' => null,
            'opis' => null,
            'jm' => null,
            'kolicina' => null,
            'cena' => null,
            'ukupno' => null,
        ];

        foreach ($headerRow as $i => $cell) {
            $raw = trim((string) $cell);
            if ($raw === '') {
                continue;
            }
            $slug = Str::slug($raw, '_');
            $lower = mb_strtolower($raw);

            if (in_array($slug, ['r_br', 'rb', 'br', 'redni_broj', 'redni_br', 'r_b'], true) || preg_match('/^r\.?\s*br\.?$/u', $lower)) {
                $map['redni_broj'] ??= (int) $i;
            } elseif (str_contains($slug, 'sifra') || str_contains($lower, 'šifra')) {
                $map['sifra'] ??= (int) $i;
            } elseif (preg_match('/^poz\.?$/u', $lower) || in_array($slug, ['poz', 'pozicija', 'pozicija_predmera'], true)) {
                $map['poz'] ??= (int) $i;
            } elseif (str_contains($slug, 'opis') || $slug === 'naziv' || str_contains($lower, 'opis radova')) {
                $map['opis'] = (int) $i;
            } elseif (\App\Support\PredmerHeaderColumns::kind($raw) === 'jm') {
                $map['jm'] = (int) $i;
            } elseif (str_contains($slug, 'kolicina') || $slug === 'kol' || str_contains($lower, 'količ')) {
                $map['kolicina'] = (int) $i;
            } elseif (str_contains($slug, 'ukupn') || str_contains($lower, 'ukupn') || in_array($slug, ['vrednost', 'iznos'], true)) {
                // „ukupna cena” sadrži i „cena” — ukupno ide pre jedinične.
                $map['ukupno'] = (int) $i;
            } elseif (str_contains($slug, 'cena') || str_contains($slug, 'jc') || str_contains($lower, 'jed_cena')) {
                // „jed. Cena” inače upadne u JM jer slug počinje sa „jed”.
                $map['cena'] = (int) $i;
            } elseif (preg_match('/j\.?\s*m\.?/u', $lower) || preg_match('/^(jed|jm|j_m)/u', $slug) || str_contains($lower, 'jedinica') || $lower === 'mere') {
                $map['jm'] = (int) $i;
            }
        }

        if (
            $map['redni_broj'] !== null
            && $map['opis'] !== null
            && $map['opis'] === $map['redni_broj'] + 2
            && $map['poz'] === null
            && $map['sifra'] === null
        ) {
            $map['poz'] = $map['redni_broj'] + 1;
        }

        return $map;
    }

    /**
     * Zaglavlja sheeta za dijalog izbora kolona. Predlog je samo po nazivu, bez pogađanja pored opisa.
     *
     * @param  list<string>|null  $onlySheets
     * @return list<array{sheet: string, headers: list<array{index: int, label: string}>, suggested: array<string, int|null>}>
     */
    public function previewColumnSheets(string $path, ?array $onlySheets = null): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: '');
        if ($ext === 'pdf' || ! is_file($path)) {
            return [];
        }
        if ($ext === 'csv') {
            $rows = $this->csvHead($path, 40);

            return [$this->previewFromRows('CSV', $rows)];
        }

        $reader = IOFactory::createReaderForFile($path);
        if (method_exists($reader, 'setReadDataOnly')) {
            $reader->setReadDataOnly(true);
        }
        if (method_exists($reader, 'setReadEmptyCells')) {
            $reader->setReadEmptyCells(false);
        }
        if (method_exists($reader, 'setReadFilter')) {
            $reader->setReadFilter(new class implements \PhpOffice\PhpSpreadsheet\Reader\IReadFilter
            {
                public function readCell($columnAddress, $row, $worksheetName = ''): bool
                {
                    if ((int) $row < 1 || (int) $row > 40) {
                        return false;
                    }

                    return Coordinate::columnIndexFromString((string) $columnAddress) <= 40;
                }
            });
        }
        $spreadsheet = $reader->load($path);
        $out = [];
        try {
            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $title = (string) $sheet->getTitle();
                if ($onlySheets !== null && ! $this->sheetMatches($title, $onlySheets)) {
                    continue;
                }
                $rows = $sheet->toArray(null, false, false, false);
                $out[] = $this->previewFromRows($title, $rows);
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }

        return $out;
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @return array{sheet: string, headers: list<array{index: int, label: string}>, suggested: array<string, int|null>}
     */
    private function previewFromRows(string $sheet, array $rows): array
    {
        $hi = $this->headerIndex($rows);
        $headerRow = is_array($rows[$hi ?? 0] ?? null) ? $rows[$hi ?? 0] : [];
        $labels = $this->gridHeaders($headerRow);
        $headers = [];
        foreach ($labels as $index => $label) {
            $headers[] = ['index' => (int) $index, 'label' => (string) $label];
        }

        return [
            'sheet' => $sheet,
            'headers' => $headers,
            'suggested' => $this->buildColumnMap($headerRow),
        ];
    }

    /**
     * @return list<list<mixed>>
     */
    private function csvHead(string $path, int $limit): array
    {
        $rows = [];
        if (($handle = fopen($path, 'r')) === false) {
            return [];
        }
        while (count($rows) < $limit && ($data = fgetcsv($handle, 0, ';')) !== false) {
            $rows[] = $data;
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @param  list<mixed>  $headerRow
     * @param  array<string, int|null>|null  $override
     * @return array{redni_broj: ?int, poz: ?int, sifra: ?int, opis: ?int, jm: ?int, kolicina: ?int, cena: ?int, ukupno: ?int}
     */
    private function columnMapForSheet(array $headerRow, ?array $override): array
    {
        if ($override === null) {
            return $this->buildColumnMap($headerRow);
        }

        $map = [
            'redni_broj' => null,
            'poz' => null,
            'sifra' => null,
            'opis' => null,
            'jm' => null,
            'kolicina' => null,
            'cena' => null,
            'ukupno' => null,
        ];
        foreach (array_keys($map) as $role) {
            if (! array_key_exists($role, $override) || $override[$role] === null || $override[$role] === '') {
                continue;
            }
            $map[$role] = (int) $override[$role];
        }

        return $map;
    }

    /**
     * @param  list<mixed>  $headerRow
     * @param  list<mixed>  $row
     */
    private function assoc(array $headers, array $headerRow, array $row): array
    {
        $a = [];
        foreach ($headers as $i => $slug) {
            if (! isset($row[$i]) || trim((string) $row[$i]) === '') {
                continue;
            }
            $rawHeader = trim((string) ($headerRow[$i] ?? ''));
            $canon = $this->canonicalKey($slug, $rawHeader) ?? $slug;
            if (! isset($a[$canon])) {
                $a[$canon] = $row[$i];
            }
        }

        return $a;
    }

    /**
     * @param  array<string, mixed>  $assoc
     * @param  list<mixed>  $row
     * @param  array{redni_broj: ?int, poz: ?int, sifra: ?int, opis: ?int, jm: ?int, kolicina: ?int, cena: ?int, ukupno: ?int}  $columnMap
     * @return array<string, mixed>
     */
    private function applyColumnMap(array $assoc, array $row, array $columnMap): array
    {
        $pick = function (?int $idx) use ($row): mixed {
            if ($idx === null || ! array_key_exists($idx, $row)) {
                return null;
            }
            $v = $row[$idx];
            if (trim((string) $v) === '') {
                return null;
            }

            return $v;
        };

        if (! isset($assoc['redni_broj']) && ! isset($assoc['rb']) && ! isset($assoc['r_br'])) {
            $v = $pick($columnMap['redni_broj'] ?? null);
            if ($v !== null) {
                $assoc['redni_broj'] = $v;
            }
        }
        if (! isset($assoc['poz']) && ! isset($assoc['pozicija_predmera'])) {
            $v = $pick($columnMap['poz'] ?? null);
            if ($v !== null) {
                $assoc['poz'] = $v;
            }
        }
        if (! isset($assoc['sifra'])) {
            $v = $pick($columnMap['sifra'] ?? null);
            if ($v !== null) {
                $assoc['sifra'] = $v;
            }
        }
        if (! isset($assoc['opis']) && ! isset($assoc['opis_aktivnosti'])) {
            $v = $pick($columnMap['opis']);
            if ($v !== null) {
                $assoc['opis'] = $v;
            }
        }
        if (! isset($assoc['jedinica_mere']) && ! isset($assoc['jm'])) {
            $v = $pick($columnMap['jm']);
            if ($v !== null && ! $this->looksNumeric($v)) {
                $assoc['jedinica_mere'] = $v;
            }
        }
        if (! isset($assoc['kolicina'])) {
            $v = $pick($columnMap['kolicina']);
            if ($v !== null && $this->looksNumeric($v)) {
                $assoc['kolicina'] = $v;
            } elseif ($v !== null && ! isset($assoc['jedinica_mere'])) {
                $assoc['jedinica_mere'] = $v;
            }
        }
        if (! isset($assoc['cena'])) {
            $v = $pick($columnMap['cena']);
            if ($v !== null && $this->looksNumeric($v)) {
                $assoc['cena'] = $v;
            }
        }
        if (! isset($assoc['ukupno']) && ! isset($assoc['vrednost'])) {
            $v = $pick($columnMap['ukupno']);
            if ($v !== null && $this->looksNumeric($v)) {
                $assoc['ukupno'] = $v;
            }
        }

        return $assoc;
    }

    private function canonicalKey(string $slug, string $rawHeader): ?string
    {
        $lower = mb_strtolower($rawHeader);
        if (in_array($slug, ['r_br', 'rb', 'br', 'redni_broj', 'redni_br', 'r_b'], true) || preg_match('/^r\.?\s*br\.?$/u', $lower)) {
            return 'redni_broj';
        }
        if (str_contains($slug, 'sifra') || str_contains($lower, 'šifra')) {
            return 'sifra';
        }
        if (preg_match('/^poz\.?$/u', $lower) || in_array($slug, ['poz', 'pozicija', 'pozicija_predmera'], true)) {
            return 'poz';
        }
        if (str_contains($slug, 'opis') || $slug === 'naziv') {
            return 'opis';
        }
        if (\App\Support\PredmerHeaderColumns::kind($rawHeader) === 'jm') {
            return 'jedinica_mere';
        }
        if (str_contains($slug, 'kolicina') || $slug === 'kol') {
            return 'kolicina';
        }
        if (str_contains($slug, 'ukupn') || str_contains($lower, 'ukupn') || in_array($slug, ['ukupno', 'vrednost', 'iznos'], true)) {
            return 'ukupno';
        }
        if (str_contains($slug, 'cena') || str_contains($slug, 'jc') || str_contains($lower, 'jed_cena')) {
            return 'cena';
        }
        if (preg_match('/j\.?\s*m\.?/u', $lower) || preg_match('/^(jed|jm|j_m)/', $slug) || str_contains($lower, 'jedinica')) {
            return 'jedinica_mere';
        }

        return null;
    }

    private function looksNumeric(mixed $v): bool
    {
        if (is_string($v) && str_contains($v, '=')) {
            return false;
        }
        if (is_numeric($v)) {
            return true;
        }
        $s = str_replace([' ', "\xc2\xa0"], '', (string) $v);
        $s = str_replace(',', '.', $s);

        return $s !== '' && is_numeric($s);
    }

    /**
     * Slike usidrene na ćeliju. Ključ je Excel red, unutra indeks kolone od 0.
     *
     * @return array<int, array<int, list<array{bytes: string, mime: string, width: int, height: int}>>>
     */
    private function imagesByRow(Worksheet $sheet): array
    {
        $byRow = [];
        foreach ($sheet->getDrawingCollection() as $drawing) {
            if (! $drawing instanceof BaseDrawing) {
                continue;
            }
            $coord = strtoupper(trim($drawing->getCoordinates()));
            if (! preg_match('/^([A-Z]+)(\d+)$/', $coord, $match)) {
                continue;
            }
            $image = $this->drawingImage($drawing);
            if ($image === null) {
                continue;
            }
            $col = Coordinate::columnIndexFromString($match[1]) - 1;
            $row = (int) $match[2];
            $byRow[$row][$col][] = $image;
        }

        return $byRow;
    }

    /**
     * Slike ubačene u ćeliju (noviji Excel i DISPIMG). Ključ je naziv sheeta.
     *
     * @return array<string, array<int, array<int, list<array{bytes: string, mime: string, width: int, height: int}>>>>
     */
    private function inCellImagesBySheet(string $path): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: '');
        if (! in_array($ext, ['xlsx', 'xlsm'], true) || ! class_exists(\ZipArchive::class)) {
            return [];
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return [];
        }

        $bySheet = [];
        $richImages = $this->zipImageMap($zip, 'xl/richData/_rels/richValueRel.xml.rels', 'xl/richData');
        $dispimgImages = $this->dispimgImageMap($zip);
        $sheets = $this->zipSheetPaths($zip);
        foreach ($sheets as $title => $sheetPath) {
            $xml = $zip->getFromName($sheetPath);
            if (! is_string($xml) || $xml === '') {
                continue;
            }
            if (preg_match_all('/<c\b([^>]*)>/', $xml, $cells, PREG_SET_ORDER)) {
                foreach ($cells as $cell) {
                    $attrs = $cell[1];
                    if (! preg_match('/\br="([A-Z]+)(\d+)"/i', $attrs, $ref) || ! preg_match('/\bvm="(\d+)"/', $attrs, $vm)) {
                        continue;
                    }
                    $media = $richImages[(int) $vm[1]] ?? null;
                    $image = $media ? $this->zipCellImage($zip, $media) : null;
                    if ($image === null) {
                        continue;
                    }
                    $col = Coordinate::columnIndexFromString(strtoupper($ref[1])) - 1;
                    $bySheet[$title][(int) $ref[2]][$col][] = $image;
                }
            }
            if ($dispimgImages !== [] && preg_match_all('/<c\b[^>]*\br="([A-Z]+)(\d+)"[^>]*>(?:(?!<\/c>)[\s\S])*?DISPIMG\(\s*(?:&quot;|")([^"&]+)/i', $xml, $disp, PREG_SET_ORDER)) {
                foreach ($disp as $hit) {
                    $media = $dispimgImages[$hit[3]] ?? null;
                    $image = $media ? $this->zipCellImage($zip, $media) : null;
                    if ($image === null) {
                        continue;
                    }
                    $col = Coordinate::columnIndexFromString(strtoupper($hit[1])) - 1;
                    $bySheet[$title][(int) $hit[2]][$col][] = $image;
                }
            }
        }
        $zip->close();

        return $bySheet;
    }

    /**
     * @param  array<int, array<int, list<array{bytes: string, mime: string, width: int, height: int}>>>  $into
     * @param  array<int, array<int, list<array{bytes: string, mime: string, width: int, height: int}>>>  $extra
     */
    private function mergeRowImages(array &$into, array $extra): void
    {
        foreach ($extra as $row => $cols) {
            foreach ($cols as $col => $images) {
                if (($into[$row][$col] ?? []) !== []) {
                    continue;
                }
                $into[$row][$col] = $images;
            }
        }
    }

    /**
     * @return array<int, string> 1-based redosled i broj iz rId
     */
    private function zipImageMap(\ZipArchive $zip, string $relsPath, string $baseDir): array
    {
        $xml = $zip->getFromName($relsPath);
        if (! is_string($xml) || $xml === '') {
            return [];
        }
        $map = [];
        $order = 0;
        if (! preg_match_all('/<Relationship\b([^>]*)\/?>/', $xml, $rels, PREG_SET_ORDER)) {
            return [];
        }
        foreach ($rels as $rel) {
            $attrs = $rel[1];
            if (! str_contains($attrs, 'image')) {
                continue;
            }
            if (! preg_match('/\bId="([^"]+)"/', $attrs, $id) || ! preg_match('/\bTarget="([^"]+)"/', $attrs, $target)) {
                continue;
            }
            $media = $this->zipResolve($baseDir, $target[1]);
            $order++;
            $map[$order] = $media;
            if (preg_match('/(\d+)$/', $id[1], $num)) {
                $map[(int) $num[1]] = $media;
            }
        }

        return $map;
    }

    /**
     * @return array<string, string>
     */
    private function dispimgImageMap(\ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/cellimages.xml');
        if (! is_string($xml) || $xml === '') {
            return [];
        }
        $mediaByRel = $this->zipImageMap($zip, 'xl/_rels/cellimages.xml.rels', 'xl');
        $relsXml = $zip->getFromName('xl/_rels/cellimages.xml.rels');
        $relToMedia = [];
        if (is_string($relsXml) && preg_match_all('/<Relationship\b([^>]*)\/?>/', $relsXml, $rels, PREG_SET_ORDER)) {
            $order = 0;
            foreach ($rels as $rel) {
                $attrs = $rel[1];
                if (! preg_match('/\bId="([^"]+)"/', $attrs, $id) || ! preg_match('/\bTarget="([^"]+)"/', $attrs, $target)) {
                    continue;
                }
                $order++;
                $relToMedia[$id[1]] = $this->zipResolve('xl', $target[1]);
                $relToMedia[(string) $order] = $relToMedia[$id[1]];
            }
        }
        $map = [];
        if (! preg_match_all('/name="(ID_[^"]+)"[\s\S]{0,800}?r:embed="([^"]+)"/', $xml, $pics, PREG_SET_ORDER)) {
            return [];
        }
        foreach ($pics as $pic) {
            $media = $relToMedia[$pic[2]] ?? null;
            if ($media === null && preg_match('/(\d+)$/', $pic[2], $num)) {
                $media = $mediaByRel[(int) $num[1]] ?? null;
            }
            if (is_string($media) && $media !== '') {
                $map[$pic[1]] = $media;
            }
        }

        return $map;
    }

    /**
     * @return array<string, string>
     */
    private function zipSheetPaths(\ZipArchive $zip): array
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (! is_string($workbook) || ! is_string($rels)) {
            return [];
        }
        $targets = [];
        if (preg_match_all('/<Relationship\b([^>]*)\/?>/', $rels, $items, PREG_SET_ORDER)) {
            foreach ($items as $item) {
                if (! preg_match('/\bId="([^"]+)"/', $item[1], $id) || ! preg_match('/\bTarget="([^"]+)"/', $item[1], $target)) {
                    continue;
                }
                if (! str_contains($target[1], 'worksheet')) {
                    continue;
                }
                $targets[$id[1]] = $this->zipResolve('xl', $target[1]);
            }
        }
        $sheets = [];
        if (preg_match_all('/<sheet\b([^>]*)\/?>/', $workbook, $items, PREG_SET_ORDER)) {
            foreach ($items as $item) {
                if (! preg_match('/\bname="([^"]+)"/', $item[1], $name) || ! preg_match('/r:id="([^"]+)"/', $item[1], $id)) {
                    continue;
                }
                $path = $targets[$id[1]] ?? null;
                if (is_string($path)) {
                    $sheets[html_entity_decode($name[1], ENT_QUOTES | ENT_XML1)] = $path;
                }
            }
        }

        return $sheets;
    }

    private function zipResolve(string $baseDir, string $target): string
    {
        $target = str_replace('\\', '/', $target);
        if (str_starts_with($target, '/')) {
            return ltrim($target, '/');
        }
        $parts = [];
        foreach (explode('/', trim($baseDir, '/').'/'.$target) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }

        return implode('/', $parts);
    }

    /**
     * @return array{bytes: string, mime: string, width: int, height: int}|null
     */
    private function zipCellImage(\ZipArchive $zip, string $mediaPath): ?array
    {
        $bytes = $zip->getFromName($mediaPath);
        if (! is_string($bytes) || $bytes === '') {
            return null;
        }
        $shrunk = $this->shrinkImage($bytes);
        if ($shrunk === null) {
            return null;
        }
        $info = @getimagesizefromstring($shrunk['bytes']);
        $width = is_array($info) ? (int) ($info[0] ?? 120) : 120;
        $height = is_array($info) ? (int) ($info[1] ?? 80) : 80;
        if ($width > 220 && $width > 0) {
            $height = max(1, (int) round($height * 220 / $width));
            $width = 220;
        }

        return [
            'bytes' => $shrunk['bytes'],
            'mime' => $shrunk['mime'],
            'width' => max(1, $width),
            'height' => max(1, $height),
        ];
    }

    /**
     * @param  array<int, array<int, list<array{bytes: string, mime: string, width: int, height: int}>>>  $imagesByRow
     */
    private function maxImageColumn(array $imagesByRow): int
    {
        $max = -1;
        foreach ($imagesByRow as $cols) {
            foreach (array_keys($cols) as $col) {
                $max = max($max, (int) $col);
            }
        }

        return $max;
    }

    /**
     * @return array{bytes: string, mime: string, width: int, height: int}|null
     */
    private function drawingImage(BaseDrawing $drawing): ?array
    {
        $bytes = null;
        if ($drawing instanceof MemoryDrawing) {
            $resource = $drawing->getImageResource();
            if ($resource) {
                $encoded = $this->encodeGdImage($resource);
                $bytes = $encoded['bytes'] ?? null;
            }
        } elseif ($drawing instanceof Drawing) {
            $path = $drawing->getPath();
            if ($path !== '') {
                $bytes = @file_get_contents($path);
            }
        }
        if (! is_string($bytes) || $bytes === '') {
            return null;
        }
        $shrunk = $this->shrinkImage($bytes);
        if ($shrunk === null) {
            return null;
        }

        return [
            'bytes' => $shrunk['bytes'],
            'mime' => $shrunk['mime'],
            'width' => max(1, (int) $drawing->getWidth()),
            'height' => max(1, (int) $drawing->getHeight()),
        ];
    }

    /**
     * @return array{bytes: string, mime: string}|null
     */
    private function shrinkImage(string $bytes): ?array
    {
        $info = @getimagesizefromstring($bytes);
        $mime = is_array($info) ? strtolower((string) ($info['mime'] ?? '')) : '';

        // JPEG se može prikazati bez ponovnog dekodiranja. To je važno na
        // workerima gde GD postoji, ali je napravljen bez JPEG codec-a.
        if ($mime === 'image/jpeg') {
            return ['bytes' => $bytes, 'mime' => $mime];
        }

        if (! function_exists('imagecreatefromstring')) {
            return is_array($info) ? ['bytes' => $bytes, 'mime' => $mime !== '' ? $mime : 'image/png'] : null;
        }

        // imagecreatefromstring() može postojati i bez JPEG codec-a u GD-u.
        // U tom slučaju ne pokušavaj dekodiranje — sačuvaj originalni binar.
        if ($mime === 'image/jpeg' && ! $this->gdSupportsJpeg()) {
            return ['bytes' => $bytes, 'mime' => $mime];
        }
        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return is_array($info) ? ['bytes' => $bytes, 'mime' => $mime !== '' ? $mime : 'image/png'] : null;
        }
        $width = imagesx($src);
        $height = imagesy($src);
        $max = 640;
        if ($width > $max && $height > 0) {
            $newHeight = max(1, (int) round($height * $max / $width));
            $dst = imagecreatetruecolor($max, $newHeight);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $max, $newHeight, $width, $height);
            imagedestroy($src);
            $src = $dst;
        }
        $encoded = $this->encodeGdImage($src);
        imagedestroy($src);

        return $encoded;
    }

    private function gdSupportsJpeg(): bool
    {
        if (function_exists('gd_info')) {
            $info = gd_info();
            if (array_key_exists('JPEG Support', $info)) {
                return (bool) $info['JPEG Support'];
            }
        }

        return defined('IMG_JPG') && function_exists('imagetypes')
            && (imagetypes() & IMG_JPG) === IMG_JPG;
    }

    /**
     * PhpSpreadsheet Xls reader direktno poziva imagecreatefromstring() za
     * ugrađene slike. Na PHP buildovima bez JPEG codec-a taj poziv emituje
     * warning pre nego što naš parser stigne do slike. Warning je bezbedno
     * ignorisati: Xls reader tada preskoči samo sliku, a ćelije ostaju čitljive.
     */
    private function loadSpreadsheet(string $path, ?object $reader = null): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $reader ??= IOFactory::createReaderForFile($path);
        $previous = set_error_handler(static function (int $severity, string $message): bool {
            if (stripos($message, 'No JPEG support in this PHP build') !== false) {
                return true;
            }

            return false;
        });

        try {
            return $reader->load($path);
        } finally {
            restore_error_handler();
            unset($previous);
        }
    }

    /**
     * JPEG ako ga GD ima, inače PNG. Bez toga imagejpeg() puca kad PHP nema JPEG podršku.
     *
     * @param  \GdImage|resource  $image
     * @return array{bytes: string, mime: string}|null
     */
    private function encodeGdImage($image): ?array
    {
        ob_start();
        $mime = null;
        $ok = false;
        if (function_exists('imagejpeg')) {
            $ok = @\imagejpeg($image, null, 75);
            $mime = 'image/jpeg';
        } elseif (function_exists('imagepng')) {
            $ok = @\imagepng($image);
            $mime = 'image/png';
        }
        $out = ob_get_clean();
        if (! $ok || ! is_string($out) || $out === '') {
            return null;
        }

        return ['bytes' => $out, 'mime' => $mime];
    }

    /**
     * Visina reda u px. Excel je u poenima (1 pt = 96/72 px). -1 znači podrazumevanih 15 pt.
     */
    private function rowHeightPx(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, int $excelRow): int
    {
        $dimension = $sheet->getRowDimension($excelRow);
        if ($dimension->getZeroHeight()) {
            return 0;
        }
        $points = $dimension->getRowHeight();
        if ($points === null || $points < 0) {
            $points = $sheet->getDefaultRowDimension()->getRowHeight();
        }
        if ($points === null || $points < 0) {
            $points = 15.0;
        }

        return max(0, min(600, (int) round($points * 96 / 72)));
    }

    /**
     * Zaglavlje sheeta onako kako piše u Excelu, do poslednje popunjene kolone.
     *
     * @param  list<mixed>  $headerRow
     * @return list<string>
     */
    private function gridHeaders(array $headerRow): array
    {
        $labels = [];
        $last = -1;
        foreach ($headerRow as $i => $cell) {
            $text = trim((string) preg_replace('/\s+/u', ' ', str_replace(["\r", "\n"], ' ', (string) $cell)));
            if ($text !== '') {
                $last = (int) $i;
            }
            $labels[(int) $i] = $text;
        }
        if ($last < 0) {
            return [];
        }
        $out = [];
        for ($i = 0; $i <= $last; $i++) {
            $out[] = ($labels[$i] ?? '') !== '' ? $labels[$i] : ('Kolona '.($i + 1));
        }

        return $out;
    }

    /**
     * Tekst formule (=...) po koloni. Prazan niz ako red nema nijednu formulu.
     *
     * @return list<string>
     */
    /**
     * @param  array<string, string>  $formulaByCell
     */
    private function formulaValues(Worksheet $sheet, int $excelRow, int $count, array $formulaByCell = []): array
    {
        $vals = [];
        $any = false;
        for ($c = 1; $c <= $count; $c++) {
            $coord = Coordinate::stringFromColumnIndex($c).$excelRow;
            if (isset($formulaByCell[$coord]) && str_starts_with($formulaByCell[$coord], '=')) {
                $vals[] = $formulaByCell[$coord];
                $any = true;
                continue;
            }
            try {
                $raw = $sheet->getCell([$c, $excelRow])->getValue();
            } catch (\Throwable) {
                $vals[] = '';
                continue;
            }
            if ($sheet->getCell([$c, $excelRow])->isFormula()) {
                $formula = ltrim((string) $raw);
                if ($formula !== '' && ! str_starts_with($formula, '=')) {
                    $formula = '='.$formula;
                }
                $vals[] = $formula;
                $any = true;
                continue;
            }
            $vals[] = '';
        }

        return $any ? $vals : [];
    }

    /**
     * Ćelije jednog reda onako kako stoje u Excelu, sa spajanjem. Nisu vezane za header predmera.
     *
     * @param  list<mixed>  $sourceRow
     * @param  array<string, string>  $formulaByCell
     * @return list<array<string, mixed>>
     */
    private function layoutCells(Worksheet $sheet, int $excelRow, int $width, array $formulaByCell, array $sourceRow, array $cachedByCell = []): array
    {
        $skip = [];
        $span = [];
        foreach ($sheet->getMergeCells() as $range) {
            try {
                [$start, $end] = Coordinate::rangeBoundaries($range);
            } catch (\Throwable) {
                continue;
            }
            $r1 = (int) $start[1];
            $r2 = (int) $end[1];
            $c1 = (int) $start[0];
            $c2 = (int) $end[0];
            if ($excelRow < $r1 || $excelRow > $r2 || $c1 > $width) {
                continue;
            }
            $c2 = min($width, $c2);
            if ($excelRow === $r1) {
                $span[$c1] = ['cs' => $c2 - $c1 + 1, 'rs' => $r2 - $r1 + 1];
            }
            for ($c = $c1; $c <= $c2; $c++) {
                if (! ($excelRow === $r1 && $c === $c1)) {
                    $skip[$c] = true;
                }
            }
        }
        $cells = [];
        for ($c = 1; $c <= $width; $c++) {
            if (isset($skip[$c])) {
                $cells[] = ['skip' => 1];
                continue;
            }
            $coord = Coordinate::stringFromColumnIndex($c).$excelRow;
            $formula = $formulaByCell[$coord] ?? '';
            if (! is_string($formula) || ! str_starts_with($formula, '=')) {
                $formula = '';
            }
            $text = $this->applyCachedText(trim((string) ($sourceRow[$c - 1] ?? '')), $coord, $cachedByCell, $formula);
            $entry = ['i' => $c - 1, 't' => $text, 'formula' => $formula];
            if (isset($span[$c])) {
                if ($span[$c]['cs'] > 1) {
                    $entry['cs'] = $span[$c]['cs'];
                }
                if ($span[$c]['rs'] > 1) {
                    $entry['rs'] = $span[$c]['rs'];
                }
            }
            $cells[] = $entry;
        }

        return $cells;
    }

    /**
     * @param  array<string, float|int>  $cachedByCell
     */
    private function applyCachedText(string $text, string $coord, array $cachedByCell, string $formula): string
    {
        if ($formula === '' || ! str_starts_with($formula, '=')) {
            return $text;
        }
        $cached = $cachedByCell[$coord] ?? null;
        if (! is_int($cached) && ! is_float($cached)) {
            return $text;
        }
        // Prefer Excel cached value when import skipped formula evaluation.
        if ($text === '' || str_starts_with(ltrim($text), '=') || $this->displayIsZero($text)) {
            return number_format((float) $cached, 2, ',', '.');
        }

        return $text;
    }

    private function displayIsZero(string $text): bool
    {
        $text = str_replace(["\xc2\xa0", "\u{00A0}", ' '], '', trim($text));

        return $text === '' || preg_match('/^0+(?:[.,]0+)?$/', $text) === 1;
    }

    /**
     * Ceo korišćeni opseg sheeta: adresa, tip, vrednost, formula i format.
     * Prazna ćelija se ne upisuje, pa je formula vidi kao praznu.
     *
     * @param  list<list<mixed>>  $rows
     * @param  array<string, string>  $formulaByCell
     * @param  array<string, float>  $cachedByCell
     * @return array{sheet: string, rows: int, cols: int, cells: array<string, array<string, mixed>>}
     */
    private function formulaGrid(Worksheet $sheet, array $rows, array $formulaByCell, array $cachedByCell = []): array
    {
        $highestRow = min(5000, max(1, (int) $sheet->getHighestRow()));
        $width = max(
            $this->usedWidth($sheet, 1, $highestRow),
            $this->formulaWidth($formulaByCell, 1, $highestRow)
        );
        $cells = [];
        for ($row = 1; $row <= $highestRow; $row++) {
            for ($col = 1; $col <= $width; $col++) {
                $coord = Coordinate::stringFromColumnIndex($col).$row;
                try {
                    $cell = $sheet->getCell([$col, $row]);
                } catch (\Throwable) {
                    continue;
                }
                $formula = $formulaByCell[$coord] ?? '';
                if (! is_string($formula) || ! str_starts_with($formula, '=')) {
                    $formula = '';
                    if ($cell->isFormula()) {
                        $formula = ltrim((string) $cell->getValue());
                        if ($formula !== '' && ! str_starts_with($formula, '=')) {
                            $formula = '='.$formula;
                        }
                    }
                }
                $dataType = (string) $cell->getDataType();
                $raw = $formula !== '' ? null : $cell->getValue();
                if ($raw instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
                    $raw = $raw->getPlainText();
                    $dataType = 's';
                }
                $text = $this->applyCachedText(trim((string) ($rows[$row - 1][$col - 1] ?? '')), $coord, $cachedByCell, $formula);
                $cached = $cachedByCell[$coord] ?? null;
                if ($formula === '' && ($raw === null || $raw === '') && $text === '') {
                    continue;
                }
                $entry = ['i' => $col - 1, 'r' => $row];
                if ($formula !== '') {
                    $entry['f'] = $formula;
                    if (is_int($cached) || is_float($cached)) {
                        $entry['ty'] = 'n';
                        $entry['v'] = (float) $cached;
                    }
                } elseif ($dataType === 'n' || is_int($raw) || is_float($raw)) {
                    $entry['ty'] = 'n';
                    $entry['v'] = (float) $raw;
                } elseif (is_string($raw) && $raw !== '') {
                    $entry['ty'] = 's';
                    $entry['v'] = $raw;
                } elseif ($text !== '') {
                    $entry['ty'] = 's';
                    $entry['v'] = $text;
                }
                if ($text !== '') {
                    $entry['t'] = $text;
                }
                try {
                    $format = (string) $cell->getStyle()->getNumberFormat()->getFormatCode();
                } catch (\Throwable) {
                    $format = '';
                }
                if ($format !== '' && $format !== 'General') {
                    $entry['nf'] = $format;
                }
                $cells[$coord] = $entry;
            }
        }

        $title = (string) $sheet->getTitle();

        return [
            'sheet' => $title,
            'rows' => $highestRow,
            'cols' => $width,
            'cells' => $cells,
            'links' => (new ExcelFormulaLinks)->linksForCells($cells, $title),
        ];
    }

    /**
     * @return list<array{n: string, v: string, local: bool, sheet: string}>
     */
    private function definedNames(string $path, \PhpOffice\PhpSpreadsheet\Spreadsheet $spreadsheet): array
    {
        $fromXml = $this->definedNamesFromXml($path);
        if ($fromXml !== []) {
            return $fromXml;
        }
        $out = [];
        foreach ($spreadsheet->getDefinedNames() as $defined) {
            $name = trim($defined->getName());
            $value = trim($defined->getValue());
            if ($name === '' || $value === '' || $value === '#REF!' || str_starts_with($name, '_xlnm.')) {
                continue;
            }
            $scope = $defined->getScope();
            $out[] = [
                'n' => $name,
                'v' => $value,
                'local' => $defined->getLocalOnly(),
                'sheet' => $scope instanceof Worksheet ? (string) $scope->getTitle() : '',
            ];
        }

        return $out;
    }

    /**
     * @return list<array{n: string, v: string, local: bool, sheet: string}>
     */
    private function definedNamesFromXml(string $path): array
    {
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if (! in_array($ext, ['xlsx', 'xlsm'], true) || ! is_file($path)) {
            return [];
        }
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            return [];
        }
        $workbook = $zip->getFromName('xl/workbook.xml');
        $zip->close();
        if (! is_string($workbook) || $workbook === '') {
            return [];
        }
        $xml = simplexml_load_string($workbook);
        if ($xml === false) {
            return [];
        }
        $xml->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $titles = [];
        foreach ($xml->xpath('//m:sheets/m:sheet') ?: [] as $sheet) {
            $titles[] = trim((string) $sheet['name']);
        }
        $out = [];
        foreach ($xml->xpath('//m:definedNames/m:definedName') ?: [] as $node) {
            $name = trim((string) $node['name']);
            $value = trim((string) $node);
            if ($name === '' || $value === '' || str_starts_with($name, '_xlnm.')) {
                continue;
            }
            $localId = trim((string) $node['localSheetId']);
            $out[] = [
                'n' => $name,
                'v' => $value,
                'local' => $localId !== '',
                'sheet' => $localId !== '' ? (string) ($titles[(int) $localId] ?? '') : '',
            ];
        }

        return $out;
    }

    /**
     * Sirova vrednost ćelije (broj ili tekst), bez prikaza. Formule ostaju prazne.
     *
     * @return list<int|float|string|null>
     */
    private function rawValues(Worksheet $sheet, int $excelRow, int $count): array
    {
        $vals = [];
        for ($c = 1; $c <= $count; $c++) {
            try {
                $cell = $sheet->getCell([$c, $excelRow]);
            } catch (\Throwable) {
                $vals[] = null;
                continue;
            }
            if ($cell->isFormula()) {
                $vals[] = null;
                continue;
            }
            $raw = $cell->getValue();
            if ($raw instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
                $vals[] = $raw->getPlainText();
                continue;
            }
            if (is_int($raw) || is_float($raw) || is_string($raw)) {
                $vals[] = $raw;
                continue;
            }
            $vals[] = null;
        }

        return $vals;
    }

    /**
     * @param  list<mixed>  $row
     * @return list<string>
     */
    private function gridValues(array $row, int $count): array
    {
        $vals = [];
        for ($i = 0; $i < $count; $i++) {
            $v = $row[$i] ?? '';
            if (is_int($v) || is_float($v)) {
                $vals[] = rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');
                continue;
            }
            $vals[] = trim((string) preg_replace('/\s+/u', ' ', str_replace(["\r", "\n"], ' ', (string) $v)));
        }

        return $vals;
    }

    /**
     * @param  list<string>  $values
     */
    private function gridHasText(array $values): bool
    {
        foreach ($values as $value) {
            if (trim($value) !== '') {
                return true;
            }
        }

        return false;
    }

    /** @param list<mixed> $row */
    private function headers(array $row): array
    {
        $h = [];
        foreach ($row as $i => $v) {
            $t = trim((string) $v);
            $h[$i] = $t === '' ? 'col_'.$i : Str::slug($t, '_');
        }

        return $h;
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function recapStartIndex(array $rows, int $headerIndex): ?int
    {
        $n = count($rows);
        for ($i = $headerIndex + 1; $i < $n; $i++) {
            if ($this->rowMentionsRecap($rows[$i] ?? [])) {
                return $i;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $formulaByCell
     */
    private function rowHasFormula(array $formulaByCell, int $excelRow): bool
    {
        foreach ($formulaByCell as $coord => $formula) {
            if (! is_string($formula) || ! str_starts_with($formula, '=')) {
                continue;
            }
            if (preg_match('/(\d+)$/', (string) $coord, $match) && (int) $match[1] === $excelRow) {
                return true;
            }
        }

        return false;
    }

    /** @param list<mixed> $row */
    private function rowMentionsRecap(array $row): bool
    {
        $line = mb_strtolower(implode(' ', array_map(static fn ($cell) => trim((string) $cell), $row)));

        return str_contains($line, 'rekapitulac') || preg_match('/\brekap\b/u', $line) === 1;
    }

    /** @param list<mixed> $row */
    private function rowIsBlank(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /** @param list<mixed> $row */
    private function looksLikeRecapBody(array $row): bool
    {
        $vals = [];
        foreach ($row as $cell) {
            $text = trim((string) $cell);
            if ($text === '') {
                continue;
            }
            $vals[] = $text;
            if (count($vals) >= 2) {
                break;
            }
        }
        if (count($vals) < 2) {
            return false;
        }

        return preg_match('/^\d{1,4}(?:[.,]\d{2,4})+/', $vals[0]) === 1
            && preg_match('/\p{L}/u', $vals[1]) === 1;
    }

    private function usedWidth(Worksheet $sheet, int $startExcelRow, int $lastExcelRow): int
    {
        $max = 1;
        $highest = min(256, Coordinate::columnIndexFromString($sheet->getHighestColumn() ?: 'A'));
        $mergeEnd = $startExcelRow;
        foreach ($sheet->getMergeCells() as $range) {
            [$start, $end] = Coordinate::rangeBoundaries($range);
            if ((int) $end[1] < $startExcelRow || (int) $start[1] > $lastExcelRow) {
                continue;
            }
            $max = max($max, (int) $end[0]);
            $mergeEnd = max($mergeEnd, (int) $end[1]);
        }
        $last = max($startExcelRow, min($lastExcelRow, max($mergeEnd, $lastExcelRow)));
        for ($r = $startExcelRow; $r <= $last; $r++) {
            for ($c = $highest; $c >= 1; $c--) {
                $value = $sheet->getCell([$c, $r])->getValue();
                if ($value !== null && $value !== '') {
                    $max = max($max, $c);
                    break;
                }
            }
        }

        return min(256, $max);
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @return array{cols: list<int>, merges: list<array{r: int, c: int, rs: int, cs: int}>, rows: list<array<string, mixed>>}|null
     */
    /**
     * @param  array<string, string>  $formulaByCell
     */
    private function formulaWidth(array $formulaByCell, int $startExcelRow, int $lastExcelRow): int
    {
        $max = 1;
        foreach ($formulaByCell as $coord => $formula) {
            if (! is_string($formula) || ! str_starts_with($formula, '=')) {
                continue;
            }
            try {
                [$col, $row] = Coordinate::indexesFromString($coord);
            } catch (\Throwable) {
                continue;
            }
            if ((int) $row < $startExcelRow || (int) $row > $lastExcelRow) {
                continue;
            }
            $max = max($max, (int) $col);
        }

        return min(256, $max);
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @param  array<string, string>  $formulaByCell
     * @return array{cols: list<int>, rows: list<array<string, mixed>>}|null
     */
    private function recapTable(Worksheet $sheet, array $rows, int $startIndex, int $width, array $formulaByCell = [], array $cachedByCell = []): ?array
    {
        $lastIndex = count($rows) - 1;
        while ($lastIndex > $startIndex && $this->rowIsBlank($rows[$lastIndex] ?? [])) {
            $lastIndex--;
        }
        if ($lastIndex < $startIndex) {
            return null;
        }
        $startExcel = $startIndex + 1;
        $endExcel = $lastIndex + 1;
        $fromCol = 1;
        $toCol = 1;
        for ($index = $startIndex; $index <= $lastIndex; $index++) {
            $excelRow = $index + 1;
            $source = $rows[$index] ?? [];
            for ($c = 1; $c <= $width; $c++) {
                $coord = Coordinate::stringFromColumnIndex($c).$excelRow;
                $hasFormula = isset($formulaByCell[$coord]) && is_string($formulaByCell[$coord]) && str_starts_with($formulaByCell[$coord], '=');
                $hasText = trim((string) ($source[$c - 1] ?? '')) !== '';
                if (! $hasFormula && ! $hasText) {
                    continue;
                }
                $toCol = max($toCol, $c);
            }
        }
        foreach ($sheet->getMergeCells() as $range) {
            [$start, $end] = Coordinate::rangeBoundaries($range);
            if ((int) $end[1] < $startExcel || (int) $start[1] > $endExcel) {
                continue;
            }
            $fromCol = min($fromCol, max(1, (int) $start[0]));
            $toCol = max($toCol, min($width, (int) $end[0]));
        }
        if ($fromCol > $toCol) {
            $fromCol = 1;
            $toCol = $width;
        }
        $skip = [];
        $origin = [];
        foreach ($sheet->getMergeCells() as $range) {
            [$start, $end] = Coordinate::rangeBoundaries($range);
            $r1 = (int) $start[1];
            $c1 = (int) $start[0];
            $r2 = (int) $end[1];
            $c2 = (int) $end[0];
            if ($r2 < $startExcel || $r1 > $endExcel || $c1 > $toCol || $c2 < $fromCol) {
                continue;
            }
            $r1 = max($r1, $startExcel);
            $c1 = max($c1, $fromCol);
            $r2 = min($r2, $endExcel);
            $c2 = min($c2, $toCol);
            $origin[$r1.':'.$c1] = ['rs' => $r2 - $r1 + 1, 'cs' => $c2 - $c1 + 1];
            for ($r = $r1; $r <= $r2; $r++) {
                for ($c = $c1; $c <= $c2; $c++) {
                    if ($r === $r1 && $c === $c1) {
                        continue;
                    }
                    $skip[$r.':'.$c] = true;
                }
            }
        }
        $tableRows = [];
        for ($index = $startIndex; $index <= $lastIndex; $index++) {
            $excelRow = $index + 1;
            $cells = [];
            $source = $rows[$index] ?? [];
            for ($c = $fromCol; $c <= $toCol; $c++) {
                if (isset($skip[$excelRow.':'.$c])) {
                    $cells[] = ['skip' => 1];
                    continue;
                }
                $coord = Coordinate::stringFromColumnIndex($c).$excelRow;
                $formula = $formulaByCell[$coord] ?? '';
                if (! is_string($formula) || ! str_starts_with($formula, '=')) {
                    $formula = '';
                    try {
                        $cell = $sheet->getCell([$c, $excelRow]);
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
                $text = $this->applyCachedText(trim((string) ($source[$c - 1] ?? '')), $coord, $cachedByCell, $formula);
                $entry = [
                    'a' => $coord,
                    'i' => $c - 1,
                    't' => $text,
                    'formula' => $formula,
                    'style' => $this->cellStyle($sheet, $c, $excelRow),
                ];
                if (isset($origin[$excelRow.':'.$c])) {
                    $entry['rs'] = $origin[$excelRow.':'.$c]['rs'];
                    $entry['cs'] = $origin[$excelRow.':'.$c]['cs'];
                }
                $cells[] = $entry;
            }
            $tableRows[] = [
                'excel_row' => $excelRow,
                'h' => $this->rowHeightPx($sheet, $excelRow),
                'cells' => $cells,
            ];
        }
        if ($tableRows === []) {
            return null;
        }
        $cols = [];
        for ($c = $fromCol; $c <= $toCol; $c++) {
            $widthPx = 72;
            try {
                $excelWidth = $sheet->getColumnDimensionByColumn($c)->getWidth();
                if (is_numeric($excelWidth) && (float) $excelWidth > 0) {
                    $widthPx = max(28, (int) round(((float) $excelWidth) * 8));
                }
            } catch (\Throwable) {
                $widthPx = 72;
            }
            $cols[] = [
                'letter' => Coordinate::stringFromColumnIndex($c),
                'w' => $widthPx,
            ];
        }

        return [
            'cols' => $cols,
            'rows' => $tableRows,
        ];
    }

    /**
     * @return array<string, int|string>
     */
    private function cellStyle(Worksheet $sheet, int $column, int $row): array
    {
        $xfKey = null;
        try {
            $xfKey = $sheet->getCell([$column, $row])->getXfIndex();
        } catch (\Throwable) {
            $xfKey = null;
        }
        if ($xfKey !== null && array_key_exists($xfKey, $this->cellStyleByXf)) {
            return $this->cellStyleByXf[$xfKey];
        }

        try {
            $style = $sheet->getStyle([$column, $row]);
        } catch (\Throwable) {
            $empty = [];
            if ($xfKey !== null) {
                $this->cellStyleByXf[$xfKey] = $empty;
            }

            return $empty;
        }
        $out = [];
        $font = $style->getFont();
        if ($font->getBold()) {
            $out['b'] = 1;
        }
        if ($font->getItalic()) {
            $out['i'] = 1;
        }
        $size = $font->getSize();
        if (is_numeric($size) && abs(((float) $size) - 11) > 0.1) {
            $out['sz'] = (float) $size;
        }
        $fg = $this->rgb($font->getColor()->getRGB());
        if ($fg !== null && $fg !== '000000') {
            $out['fg'] = $fg;
        }
        $fill = $style->getFill();
        $fillType = (string) $fill->getFillType();
        if ($fillType !== '' && $fillType !== Fill::FILL_NONE) {
            $bg = $this->rgb($fill->getStartColor()->getRGB());
            if ($bg !== null && $bg !== 'FFFFFF') {
                $out['bg'] = $bg;
            }
        }
        $align = $style->getAlignment();
        $horizontal = (string) $align->getHorizontal();
        if ($horizontal !== '' && $horizontal !== Alignment::HORIZONTAL_GENERAL) {
            $out['h'] = $horizontal;
        }
        $vertical = (string) $align->getVertical();
        if ($vertical !== '' && $vertical !== Alignment::VERTICAL_BOTTOM) {
            $out['v'] = $vertical;
        }
        if ($align->getWrapText()) {
            $out['wrap'] = 1;
        }
        $borders = $style->getBorders();
        foreach ([$borders->getLeft(), $borders->getRight(), $borders->getTop(), $borders->getBottom()] as $border) {
            $borderStyle = (string) $border->getBorderStyle();
            if ($borderStyle !== '' && $borderStyle !== Border::BORDER_NONE) {
                $out['bd'] = 1;
                break;
            }
        }
        $format = (string) $style->getNumberFormat()->getFormatCode();
        if ($format !== '' && $format !== 'General' && $format !== '@') {
            $out['nf'] = $format;
        }

        if ($xfKey !== null) {
            $this->cellStyleByXf[$xfKey] = $out;
        }

        return $out;
    }

    private function rgb(mixed $rgb): ?string
    {
        $hex = strtoupper(preg_replace('/[^0-9A-F]/', '', (string) $rgb) ?? '');
        if (strlen($hex) === 8) {
            $hex = substr($hex, 2);
        }
        if (strlen($hex) !== 6) {
            return null;
        }

        return $hex;
    }

    private function empty(array $a): bool
    {
        foreach ($a as $v) {
            if (trim((string) $v) !== '') {
                return false;
            }
        }

        return true;
    }
}
