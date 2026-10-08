<?php

namespace App\Services\OfferComparison;

use App\Models\OfferComparison;
use App\Models\OfferComparisonLine;
use App\Support\OfferPriceFormat;
use App\Services\Predmer\PredmerExcelReader;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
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

    public function isReady(OfferComparison $comparison): bool
    {
        $comparison->loadMissing(['lines', 'bids']);
        if ($comparison->lines->isEmpty()) {
            return false;
        }

        return $comparison->lines->every(
            fn (OfferComparisonLine $line) => $comparison->lineIsFullyCovered($line)
        );
    }

    public function buildZip(OfferComparison $comparison, bool $allowIncomplete = false): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new \RuntimeException('PHP nema ZipArchive, ZIP izlazne ponude nije moguć.');
        }
        if (! $allowIncomplete && ! $this->isReady($comparison)) {
            throw new \RuntimeException('Izlazna ponuda se preuzima kada je za svaku poziciju izabrana ponuda za rad i za materijal, ili jedna ponuda za rad i materijal.');
        }

        $sources = $this->runner->downloadPredmerFiles($comparison);
        $temps = array_map(fn (array $file) => $file['path'], $sources);

        try {
            $comparison->load(['bids.partner:id,naziv', 'lines.values', 'tender']);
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
                $base = $row['cena'] !== null && $row['cena'] !== '' ? (float) $row['cena'] : null;
                $priced = $base !== null ? OfferPriceFormat::round($base * $factor, $priceFormat) : null;
                $qty = $row['kolicina'] !== null && $row['kolicina'] !== '' ? (float) $row['kolicina'] : null;
                $total = null;
                if ($qty !== null && $priced !== null) {
                    $total = OfferPriceFormat::round($qty * $priced, $priceFormat);
                } elseif ($row['ukupno'] !== null && $row['ukupno'] !== '') {
                    $total = OfferPriceFormat::round((float) $row['ukupno'] * $factor, $priceFormat);
                }
                $row['cena'] = $priced;
                $row['ukupno'] = $total;
                $priceByLine[$lineId] = $row;
            }
            $linesByKey = [];
            foreach ($comparison->lines as $line) {
                $linesByKey[(string) $line->match_key] = $line;
            }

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

                $filled = $this->fillWorkbook($source['path'], (string) $source['label'], $linesByKey, $priceByLine, $columnChoices, $priceFormat);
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
     * @param  array<string, OfferComparisonLine>  $linesByKey
     * @param  array<int, array<string, mixed>>  $priceByLine
     * @param  array<string, array<string, mixed>>  $columnChoices
     */
    private function fillWorkbook(string $path, string $fileLabel, array $linesByKey, array $priceByLine, array $columnChoices = [], string $priceFormat = OfferPriceFormat::DEFAULT): string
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
            $cenaIndexes = [];
            if (is_array($choice)) {
                if (isset($choice['cena_indexes']) && is_array($choice['cena_indexes'])) {
                    foreach ($choice['cena_indexes'] as $index) {
                        $cenaIndexes[] = (int) $index;
                    }
                }
                if (array_key_exists('cena', $choice) && $choice['cena'] !== null && $choice['cena'] !== '') {
                    $map['cena'] = (int) $choice['cena'];
                    $cenaIndexes[] = (int) $choice['cena'];
                }
                if (array_key_exists('ukupno', $choice) && $choice['ukupno'] !== null && $choice['ukupno'] !== '') {
                    $map['ukupno'] = (int) $choice['ukupno'];
                }
            }
            if ($cenaIndexes === [] && ($map['cena'] ?? null) !== null) {
                $cenaIndexes[] = (int) $map['cena'];
            }
            $cenaIndexes = array_values(array_unique($cenaIndexes));
            $price = $priceByLine[(int) $line->id] ?? null;
            if (! $sheet || ! is_array($price)) {
                continue;
            }

            foreach ($cenaIndexes as $cenaIndex) {
                $this->writePrice($sheet, $cenaIndex, $rowNumber, $price['cena'] ?? null, $priceFormat);
            }
            $this->writeTotal($sheet, $map['ukupno'] ?? null, $rowNumber, $price['ukupno'] ?? null, $priceFormat);
        }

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
