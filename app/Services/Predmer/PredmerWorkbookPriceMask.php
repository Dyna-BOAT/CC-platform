<?php

namespace App\Services\Predmer;

use App\Support\PredmerHeaderColumns;
use App\Support\SpreadsheetDefinedNameSanitizer;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ZipArchive;

/** Skida jedinične cene i ukupno iz Excel predmera (i iz ZIP-a sa tim fajlovima). */
class PredmerWorkbookPriceMask
{
    public function maskPath(string $path): void
    {
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'zip') {
            $this->maskZip($path);

            return;
        }

        $this->maskWorkbook($path);
    }

    public function maskWorkbook(string $path): void
    {
        $spreadsheet = IOFactory::load($path);
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $highestColumn = Coordinate::columnIndexFromString($sheet->getHighestColumn());
            $highestRow = (int) $sheet->getHighestRow();
            $priceColumns = [];
            $headerRow = null;
            $scanUntil = min(20, $highestRow);
            for ($row = 1; $row <= $scanUntil; $row++) {
                $found = [];
                for ($col = 1; $col <= $highestColumn; $col++) {
                    $label = trim((string) $sheet->getCell([$col, $row])->getValue());
                    $kind = PredmerHeaderColumns::kind($label);
                    if (PredmerHeaderColumns::isUnitPriceKind($kind) || $kind === 'ukupno') {
                        $found[] = $col;
                    }
                }
                if ($found !== []) {
                    $priceColumns = $found;
                    $headerRow = $row;
                    break;
                }
            }
            if ($headerRow === null) {
                continue;
            }
            for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
                foreach ($priceColumns as $col) {
                    $sheet->getCell([$col, $row])->setValue(null);
                }
            }
        }

        SpreadsheetDefinedNameSanitizer::stripBroken($spreadsheet);
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
    }

    private function maskZip(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return;
        }

        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('/\.xlsx$/i', $name) && ! str_contains($name, '..')) {
                $names[] = $name;
            }
        }

        foreach ($names as $name) {
            $bytes = $zip->getFromName($name);
            if (! is_string($bytes) || $bytes === '') {
                continue;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'pmx');
            if ($tmp === false) {
                continue;
            }
            $xlsx = $tmp.'.xlsx';
            @unlink($tmp);
            file_put_contents($xlsx, $bytes);
            try {
                $this->maskWorkbook($xlsx);
                $masked = file_get_contents($xlsx);
                if (is_string($masked)) {
                    $zip->addFromString($name, $masked);
                }
            } finally {
                @unlink($xlsx);
            }
        }

        $zip->close();
    }
}
