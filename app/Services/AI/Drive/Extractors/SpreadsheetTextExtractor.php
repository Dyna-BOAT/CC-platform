<?php

namespace App\Services\AI\Drive\Extractors;

use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetIOFactory;

class SpreadsheetTextExtractor
{
    public function supports(string $extension): bool
    {
        return in_array(strtolower($extension), ['xls', 'xlsx', 'xlsm', 'csv', 'ods'], true);
    }

    public function extract(string $path): string
    {
        if (str_ends_with(strtolower($path), '.csv')) {
            return $this->extractCsv($path);
        }

        $spreadsheet = SpreadsheetIOFactory::load($path);
        $parts = [];

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $parts[] = '[Sheet: '.$sheet->getTitle().']';
            $rows = $sheet->toArray(null, true, true, false);
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $cells = [];
                foreach ($row as $cell) {
                    if ($cell === null || $cell === '') {
                        continue;
                    }
                    $cells[] = trim((string) $cell);
                }
                if ($cells !== []) {
                    $parts[] = implode(' | ', $cells);
                }
            }
            $parts[] = '';
        }

        return trim(implode("\n", $parts));
    }

    private function extractCsv(string $path): string
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('CSV fajl nije moguće otvoriti.');
        }

        $parts = ['[Sheet: CSV]'];
        try {
            while (($row = fgetcsv($handle)) !== false) {
                $cells = array_values(array_filter(
                    array_map(fn ($v) => trim((string) $v), $row),
                    fn ($v) => $v !== ''
                ));
                if ($cells !== []) {
                    $parts[] = implode(' | ', $cells);
                }
            }
        } finally {
            fclose($handle);
        }

        return trim(implode("\n", $parts));
    }
}
