<?php

namespace App\Services\OfferComparison;

use App\Models\OfferComparison;
use App\Models\OfferComparisonLine;
use App\Support\OfferPriceFormat;
use App\Support\SpreadsheetDefinedNameSanitizer;
use App\Services\Predmer\PredmerExcelReader;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use ZipArchive;

/**
 * Izlazna ponuda kao ZIP originalnih Excel fajlova predmera investitora.
 * Sheetovi i stil ostaju, a u izabrane kolone cene upisuju se cene sa procentom marže.
 */
class OfferComparisonStyledIzlaznaExporter
{
    public function __construct(
        private readonly OfferComparisonRunner $runner,
        private readonly OfferComparisonComposer $composer,
        private readonly PredmerExcelReader $reader,
    ) {}

    public function isReady(OfferComparison $comparison, bool $includeExtraPositions = true): bool
    {
        $comparison->loadMissing(['lines', 'bids']);
        $lines = $comparison->lines;
        if (! $includeExtraPositions) {
            $lines = $lines->reject(fn (OfferComparisonLine $line) => $line->isManualPredmerLine());
        }
        if ($lines->isEmpty()) {
            return false;
        }

        return $lines->every(
            fn (OfferComparisonLine $line) => $comparison->lineIsFullyCovered($line)
        );
    }

    public function buildZip(OfferComparison $comparison, bool $allowIncomplete = false, bool $includeExtraPositions = false, bool $includeNullaRecap = true): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new \RuntimeException('PHP nema ZipArchive, ZIP izlazne ponude nije moguć.');
        }
        if (! $allowIncomplete && ! $this->isReady($comparison, $includeExtraPositions)) {
            throw new \RuntimeException('Izlazna ponuda se preuzima kada je za svaku poziciju izabrana ponuda za rad i za materijal, ili jedna ponuda za rad i materijal.');
        }

        $sources = $this->runner->downloadPredmerFiles($comparison);
        $temps = array_map(fn (array $file) => $file['path'], $sources);

        try {
            $comparison->load(['bids.partner:id,naziv', 'lines.values', 'tender']);
            app(OfferComparisonSheetBlobStore::class)->hydrateAll($comparison);
            $columnChoices = is_array($comparison->meta['value_columns'] ?? null) ? $comparison->meta['value_columns'] : [];
            $tenderMargin = $comparison->tender?->tep0_marza_percent;
            $margin = $tenderMargin !== null && $tenderMargin !== ''
                ? round((float) $tenderMargin, 4)
                : round((float) ($comparison->meta['margin_percent'] ?? 0), 4);
            $factor = 1 + ($margin / 100);
            $priceFormat = OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
            $composed = $this->composer->compose($comparison);
            $priceByLine = [];
            foreach ($composed['lines'] ?? [] as $row) {
                $lineId = (int) ($row['line_id'] ?? 0);
                $lineFactor = \App\Support\NultaKalkulacija::factor(
                    \App\Support\NultaKalkulacija::percent($comparison, $lineId)
                );
                $base = $row['cena'] !== null && $row['cena'] !== '' ? (float) $row['cena'] : null;
                $priced = $base !== null ? OfferPriceFormat::round($base * $lineFactor, $priceFormat) : null;
                $qty = $row['kolicina'] !== null && $row['kolicina'] !== '' ? (float) $row['kolicina'] : null;
                $total = null;
                if ($qty !== null && $priced !== null) {
                    $total = OfferPriceFormat::round($qty * $priced, $priceFormat);
                } elseif ($row['ukupno'] !== null && $row['ukupno'] !== '') {
                    $total = OfferPriceFormat::round((float) $row['ukupno'] * $lineFactor, $priceFormat);
                }
                $row['cena'] = $priced;
                $row['ukupno'] = $total;
                $priceByLine[$lineId] = $row;
            }
            $linesByKey = [];
            foreach ($comparison->lines as $line) {
                $linesByKey[(string) $line->match_key] = $line;
            }
            $extraAfter = is_array($comparison->meta['manual_insert_after'] ?? null) ? $comparison->meta['manual_insert_after'] : [];
            $gridRows = is_array($comparison->meta['excel_grid_rows'] ?? null) ? $comparison->meta['excel_grid_rows'] : [];

            $zipPath = sys_get_temp_dir().'/izlazna_'.uniqid('', true).'.zip';
            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
                throw new \RuntimeException('ZIP izlazne ponude nije otvoren.');
            }

            $usedNames = [];
            $writtenFiles = 0;
            foreach ($sources as $source) {
                $ext = strtolower(pathinfo($source['path'], PATHINFO_EXTENSION) ?: '');
                if (! in_array($ext, ['xlsx', 'xls', 'xlsm'], true)) {
                    continue;
                }

                $filled = $this->fillWorkbook($source['path'], (string) $source['label'], $linesByKey, $priceByLine, $columnChoices, $priceFormat, $includeExtraPositions, $extraAfter, $gridRows, $includeNullaRecap);
                $entry = $this->uniqueZipName((string) ($source['name'] ?: $source['label']), $usedNames);
                $zip->addFile($filled, $entry);
                $temps[] = $filled;
                $writtenFiles++;
            }

            $zip->close();

            if ($writtenFiles === 0) {
                @unlink($zipPath);
                throw new \RuntimeException('Predmer investitora nema Excel fajl čiji stil može da se preuzme.');
            }

            return $zipPath;
        } finally {
            foreach ($temps as $path) {
                if (is_string($path) && is_file($path) && ! str_ends_with($path, '.zip')) {
                    @unlink($path);
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    public function entryNames(string $zipPath): array
    {
        if (! class_exists(ZipArchive::class) || ! is_file($zipPath)) {
            return [];
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            return [];
        }

        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (! is_string($name) || $name === '' || str_ends_with($name, '/')) {
                continue;
            }
            $names[] = basename(str_replace('\\', '/', $name));
        }
        $zip->close();

        return $names;
    }

    /**
     * Dodaj lokalne fajlove u postojeći ZIP (folder dokumentacija/), bez diranja Excel predmera.
     *
     * @param  list<array{path: string, name: string}>  $files
     */
    public function appendDokumentacija(string $zipPath, array $files): void
    {
        if ($files === [] || ! class_exists(ZipArchive::class) || ! is_file($zipPath)) {
            return;
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('ZIP nije otvoren za dodavanje dokumentacije.');
        }

        $used = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $existing = $zip->getNameIndex($i);
            if (is_string($existing) && $existing !== '') {
                $used[$existing] = true;
            }
        }

        foreach ($files as $file) {
            $path = (string) ($file['path'] ?? '');
            $name = trim((string) ($file['name'] ?? ''));
            if ($path === '' || ! is_file($path)) {
                continue;
            }
            if ($name === '') {
                $name = basename($path);
            }
            $name = str_replace(['\\', '/'], '-', $name);
            $entry = 'dokumentacija/'.$name;
            $candidate = $entry;
            $n = 2;
            while (isset($used[$candidate])) {
                $dot = strrpos($name, '.');
                if ($dot !== false) {
                    $candidate = 'dokumentacija/'.substr($name, 0, $dot).'-'.$n.substr($name, $dot);
                } else {
                    $candidate = 'dokumentacija/'.$name.'-'.$n;
                }
                $n++;
            }
            $used[$candidate] = true;
            if (! $zip->addFile($path, $candidate)) {
                $zip->close();
                throw new \RuntimeException('Fajl nije dodat u ZIP: '.$name);
            }
        }

        $zip->close();
    }

    /**
     * @param  array<string, OfferComparisonLine>  $linesByKey
     * @param  array<int, array<string, mixed>>  $priceByLine
     * @param  array<string, array<string, mixed>>  $columnChoices
     * @param  array<string, mixed>  $extraAfter
     * @param  array<string, mixed>  $gridRows
     */
    private function fillWorkbook(string $path, string $fileLabel, array $linesByKey, array $priceByLine, array $columnChoices = [], string $priceFormat = OfferPriceFormat::DEFAULT, bool $includeExtraPositions = false, array $extraAfter = [], array $gridRows = [], bool $includeNullaRecap = true): string
    {
        $columns = $this->reader->priceColumnsBySheet($path);
        $items = $this->runner->parseOfferItems($path, null, $fileLabel);
        $spreadsheet = IOFactory::load($path);

        foreach ($items as $item) {
            $line = $linesByKey[(string) ($item['match_key'] ?? '')] ?? null;
            $rowNumber = (int) ($item['row_number'] ?? 0);
            $sheetName = trim((string) ($item['source_sheet'] ?? ''));
            if (! $line || $rowNumber < 1 || $sheetName === '') {
                continue;
            }
            $lineFile = trim((string) ($line->source_file ?? ''));
            if ($lineFile !== '' && $lineFile !== $fileLabel) {
                continue;
            }
            $lineSheet = trim((string) ($line->source_sheet ?? ''));
            if ($lineSheet !== '' && $lineSheet !== $sheetName) {
                continue;
            }

            $sheet = $spreadsheet->getSheetByName($sheetName);
            $map = $columns[$sheetName] ?? ['cena' => null, 'ukupno' => null];
            $choiceKey = trim((string) ($line->source_file ?? $fileLabel)).'||'.$sheetName;
            $choice = $columnChoices[$choiceKey] ?? $columnChoices[$fileLabel.'||'.$sheetName] ?? null;
            $skipIndexes = [];
            if (is_array($choice)) {
                if (array_key_exists('kolicina', $choice) && $choice['kolicina'] !== null && $choice['kolicina'] !== '') {
                    $skipIndexes[] = (int) $choice['kolicina'];
                }
                if (array_key_exists('cena', $choice) && $choice['cena'] !== null && $choice['cena'] !== '') {
                    $map['cena'] = (int) $choice['cena'];
                }
                if (array_key_exists('ukupno', $choice) && $choice['ukupno'] !== null && $choice['ukupno'] !== '') {
                    $map['ukupno'] = (int) $choice['ukupno'];
                    $skipIndexes[] = (int) $choice['ukupno'];
                }
            }
            $cenaIndexes = [];
            if (($map['cena'] ?? null) !== null && ! in_array((int) $map['cena'], $skipIndexes, true)) {
                $cenaIndexes[] = (int) $map['cena'];
            }
            $price = $priceByLine[(int) $line->id] ?? null;
            if (! $sheet || ! is_array($price)) {
                continue;
            }

            foreach ($cenaIndexes as $cenaIndex) {
                $this->writePrice($sheet, $cenaIndex, $rowNumber, $price['cena'] ?? null, $priceFormat);
            }
            $this->writeTotal($sheet, $map['ukupno'] ?? null, $rowNumber, $price['ukupno'] ?? null, $priceFormat);
        }

        if (! $includeNullaRecap) {
            $this->stripNullaRecap($spreadsheet, $fileLabel, $items, $linesByKey, $gridRows);
        }

        if ($includeExtraPositions) {
            $this->insertExtraPositions($spreadsheet, $fileLabel, $items, $linesByKey, $priceByLine, $columnChoices, $priceFormat, $columns, $extraAfter, $gridRows);
        }

        SpreadsheetDefinedNameSanitizer::stripBroken($spreadsheet);

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: 'xlsx');
        $out = sys_get_temp_dir().'/izlazna_xlsx_'.uniqid('', true).'.'.$ext;
        $writerType = match ($ext) {
            'xls' => 'Xls',
            'xlsm' => 'Xlsx',
            default => 'Xlsx',
        };
        IOFactory::createWriter($spreadsheet, $writerType)->save($out);
        $spreadsheet->disconnectWorksheets();

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, OfferComparisonLine>  $linesByKey
     * @param  array<int, array<string, mixed>>  $priceByLine
     * @param  array<string, array<string, mixed>>  $columnChoices
     * @param  array<string, array<string, mixed>>  $columns
     * @param  array<string, mixed>  $extraAfter
     * @param  array<string, mixed>  $gridRows
     */
    private function insertExtraPositions(\PhpOffice\PhpSpreadsheet\Spreadsheet $spreadsheet, string $fileLabel, array $items, array $linesByKey, array $priceByLine, array $columnChoices, string $priceFormat, array $columns, array $extraAfter, array $gridRows): void
    {
        $rowByKey = [];
        $maxRowBySheet = [];
        foreach ($items as $item) {
            $key = (string) ($item['match_key'] ?? '');
            $row = (int) ($item['row_number'] ?? 0);
            $sheetName = trim((string) ($item['source_sheet'] ?? ''));
            if ($key === '' || $row < 1 || $sheetName === '') {
                continue;
            }
            $rowByKey[$sheetName.'|'.$key] = $row;
            $maxRowBySheet[$sheetName] = max($maxRowBySheet[$sheetName] ?? 0, $row);
        }

        $groups = [];
        foreach ($linesByKey as $line) {
            if (! $line->isManualPredmerLine()) {
                continue;
            }
            $lineFile = trim((string) ($line->source_file ?? ''));
            if ($lineFile !== '' && $lineFile !== $fileLabel) {
                continue;
            }
            $sheetName = trim((string) ($line->source_sheet ?? ''));
            if ($sheetName === '' || $spreadsheet->getSheetByName($sheetName) === null) {
                continue;
            }
            $anchorRow = $this->originalAnchorRow($sheetName, (string) $line->match_key, $extraAfter, $rowByKey, $maxRowBySheet[$sheetName] ?? 0);
            $groups[$sheetName][$anchorRow][] = $line;
        }

        foreach ($groups as $sheetName => $byAnchor) {
            $sheet = $spreadsheet->getSheetByName($sheetName);
            if ($sheet === null) {
                continue;
            }
            krsort($byAnchor);
            foreach ($byAnchor as $anchorRow => $lines) {
                usort($lines, function (OfferComparisonLine $a, OfferComparisonLine $b) {
                    $sort = ((int) $a->sort_order) <=> ((int) $b->sort_order);

                    return $sort !== 0 ? $sort : ((int) $a->id) <=> ((int) $b->id);
                });
                foreach (array_reverse($lines) as $line) {
                    $newRow = (int) $anchorRow + 1;
                    if ($newRow < 1) {
                        $newRow = $sheet->getHighestRow() + 1;
                    }
                    $sheet->insertNewRowBefore($newRow, 1);
                    $this->copyRowStyle($sheet, (int) $anchorRow, $newRow);
                    $this->writeExtraRow($sheet, $line, $newRow, $fileLabel, $sheetName, $priceByLine, $columnChoices, $columns, $gridRows, $priceFormat);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $extraAfter
     * @param  array<string, int>  $rowByKey
     */
    private function originalAnchorRow(string $sheetName, string $matchKey, array $extraAfter, array $rowByKey, int $fallback): int
    {
        $seen = [];
        $key = $matchKey;
        while (! isset($seen[$key]) && isset($extraAfter[$key]) && is_string($extraAfter[$key]) && $extraAfter[$key] !== '') {
            $seen[$key] = true;
            $parent = $extraAfter[$key];
            $row = $rowByKey[$sheetName.'|'.$parent] ?? 0;
            if ($row > 0) {
                return $row;
            }
            $key = $parent;
        }

        return $fallback;
    }

    /**
     * Skida blok nulte rekapitulacije ispod predmera. Poseban sheet „Rekapitulacija” ostaje.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, OfferComparisonLine>  $linesByKey
     * @param  array<string, mixed>  $gridRows
     */
    private function stripNullaRecap(\PhpOffice\PhpSpreadsheet\Spreadsheet $spreadsheet, string $fileLabel, array $items, array $linesByKey, array $gridRows): void
    {
        $lastPosition = [];
        foreach ($items as $item) {
            $sheetName = trim((string) ($item['source_sheet'] ?? ''));
            $row = (int) ($item['row_number'] ?? 0);
            $matchKey = (string) ($item['match_key'] ?? '');
            if ($sheetName === '' || $row < 1) {
                continue;
            }
            $grid = is_array($gridRows[$matchKey] ?? null) ? $gridRows[$matchKey] : null;
            if (is_array($grid) && ($grid['section'] ?? '') === 'recap') {
                continue;
            }
            $lastPosition[$sheetName] = max($lastPosition[$sheetName] ?? 0, $row);
        }

        $recapStart = [];
        foreach ($gridRows as $matchKey => $row) {
            if (! is_array($row) || ($row['section'] ?? '') !== 'recap') {
                continue;
            }
            $line = $linesByKey[(string) $matchKey] ?? null;
            if (! $line instanceof OfferComparisonLine) {
                continue;
            }
            $lineFile = trim((string) ($line->source_file ?? ''));
            if ($lineFile !== '' && $lineFile !== $fileLabel) {
                continue;
            }
            $sheetName = trim((string) ($line->source_sheet ?? ''));
            $excelRow = (int) ($row['row'] ?? 0);
            if ($sheetName === '' || $excelRow < 1) {
                continue;
            }
            $recapStart[$sheetName] = min($recapStart[$sheetName] ?? $excelRow, $excelRow);
        }

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $sheetName = $sheet->getTitle();
            $floor = (int) ($lastPosition[$sheetName] ?? 0);
            if ($floor < 1) {
                continue;
            }
            $start = $recapStart[$sheetName] ?? $this->nullaLabelRow($sheet, $floor);
            if ($start === null || $start <= $floor || $start < 2) {
                continue;
            }
            $highest = (int) $sheet->getHighestRow();
            if ($start > $highest) {
                continue;
            }
            foreach ($sheet->getMergeCells() as $range) {
                try {
                    [, $end] = Coordinate::rangeBoundaries($range);
                } catch (\Throwable) {
                    continue;
                }
                if ((int) $end[1] >= $start) {
                    $sheet->unmergeCells($range);
                }
            }
            $sheet->removeRow($start, $highest - $start + 1);
        }
    }

    private function nullaLabelRow(Worksheet $sheet, int $afterRow): ?int
    {
        $highest = min(5000, (int) $sheet->getHighestRow());
        $width = 12;
        try {
            $width = min(30, Coordinate::columnIndexFromString($sheet->getHighestColumn() ?: 'A'));
        } catch (\Throwable) {
            $width = 12;
        }
        for ($row = max(1, $afterRow + 1); $row <= $highest; $row++) {
            $parts = [];
            for ($col = 1; $col <= $width; $col++) {
                try {
                    $value = $sheet->getCell([$col, $row])->getValue();
                } catch (\Throwable) {
                    continue;
                }
                if ($value instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
                    $value = $value->getPlainText();
                }
                if (is_string($value) && trim($value) !== '') {
                    $parts[] = trim($value);
                }
            }
            $line = mb_strtolower(implode(' ', $parts));
            if ($line === '') {
                continue;
            }
            if (str_contains($line, 'rekapitulac') || preg_match('/\bnulla\b|\bnula\b/u', $line) === 1) {
                return $row;
            }
        }

        return null;
    }

    private function copyRowStyle(Worksheet $sheet, int $fromRow, int $toRow): void
    {
        if ($fromRow < 1) {
            return;
        }
        $highest = Coordinate::columnIndexFromString($sheet->getHighestColumn());
        for ($col = 1; $col <= $highest; $col++) {
            $sheet->duplicateStyle(
                $sheet->getStyle([$col, $fromRow]),
                Coordinate::stringFromColumnIndex($col).$toRow
            );
        }
        $height = $sheet->getRowDimension($fromRow)->getRowHeight();
        if ($height > 0) {
            $sheet->getRowDimension($toRow)->setRowHeight($height);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $priceByLine
     * @param  array<string, array<string, mixed>>  $columnChoices
     * @param  array<string, array<string, mixed>>  $columns
     * @param  array<string, mixed>  $gridRows
     */
    private function writeExtraRow(Worksheet $sheet, OfferComparisonLine $line, int $row, string $fileLabel, string $sheetName, array $priceByLine, array $columnChoices, array $columns, array $gridRows, string $priceFormat): void
    {
        $cells = $gridRows[(string) $line->match_key]['cells'] ?? [];
        if (is_array($cells)) {
            foreach (array_values($cells) as $index => $value) {
                $text = trim((string) $value);
                if ($text === '') {
                    continue;
                }
                $sheet->setCellValue([$index + 1, $row], $text);
            }
        }

        $choiceKey = trim((string) ($line->source_file ?? $fileLabel)).'||'.$sheetName;
        $choice = $columnChoices[$choiceKey] ?? $columnChoices[$fileLabel.'||'.$sheetName] ?? null;
        $map = $columns[$sheetName] ?? ['cena' => null, 'ukupno' => null];
        if (is_array($choice)) {
            if (array_key_exists('cena', $choice) && $choice['cena'] !== null && $choice['cena'] !== '') {
                $map['cena'] = (int) $choice['cena'];
            }
            if (array_key_exists('ukupno', $choice) && $choice['ukupno'] !== null && $choice['ukupno'] !== '') {
                $map['ukupno'] = (int) $choice['ukupno'];
            }
        }
        $price = $priceByLine[(int) $line->id] ?? null;
        if (! is_array($price)) {
            return;
        }
        $cenaCol = (is_array($map) && array_key_exists('cena', $map) && $map['cena'] !== null && $map['cena'] !== '')
            ? (int) $map['cena']
            : null;
        $ukupnoCol = (is_array($map) && array_key_exists('ukupno', $map) && $map['ukupno'] !== null && $map['ukupno'] !== '')
            ? (int) $map['ukupno']
            : null;
        $this->writePrice($sheet, $cenaCol, $row, $price['cena'] ?? null, $priceFormat);
        $this->writeTotal($sheet, $ukupnoCol, $row, $price['ukupno'] ?? null, $priceFormat);
    }

    private function writePrice(Worksheet $sheet, ?int $column, int $row, mixed $value, string $priceFormat): void
    {
        if ($column === null || $value === null || $value === '') {
            return;
        }
        $cell = $sheet->getCell([$column + 1, $row]);
        $cell->setValue((float) $value);
        $cell->getStyle()->getNumberFormat()->setFormatCode(OfferPriceFormat::excelCode($priceFormat));
    }

    private function writeTotal(Worksheet $sheet, ?int $column, int $row, mixed $value, string $priceFormat): void
    {
        if ($column === null || $value === null || $value === '') {
            return;
        }
        $cell = $sheet->getCell([$column + 1, $row]);
        if ($this->isFormula($cell)) {
            return;
        }
        $cell->setValue((float) $value);
        $cell->getStyle()->getNumberFormat()->setFormatCode(OfferPriceFormat::excelCode($priceFormat));
    }

    private function isFormula(Cell $cell): bool
    {
        $raw = $cell->getValue();

        return is_string($raw) && str_starts_with(trim($raw), '=');
    }

    /**
     * @param  array<string, true>  $used
     */
    private function uniqueZipName(string $name, array &$used): string
    {
        $name = trim(str_replace(['\\', '/'], '-', $name));
        if ($name === '') {
            $name = 'predmer.xlsx';
        }
        if (! preg_match('/\.(xlsx|xls|xlsm)$/i', $name)) {
            $name .= '.xlsx';
        }
        $candidate = $name;
        $i = 2;
        while (isset($used[$candidate])) {
            $candidate = preg_replace('/(\.[^.]+)$/', '-'.$i.'$1', $name) ?: ($name.'-'.$i);
            $i++;
        }
        $used[$candidate] = true;

        return $candidate;
    }
}
