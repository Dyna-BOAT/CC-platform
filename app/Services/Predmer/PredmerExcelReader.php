<?php

namespace App\Services\Predmer;

use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class PredmerExcelReader
{
    public function readFile(string $path): array
    {
        if (str_ends_with(strtolower($path), '.csv')) {
            return $this->readCsv($path);
        }
        $out = [];
        $ss = IOFactory::load($path);
        foreach ($ss->getAllSheets() as $sheet) {
            $rows = $sheet->toArray(null, true, true, false);
            $hi = $this->headerIndex($rows);
            if ($hi === null) {
                continue;
            }
            $headers = $this->headers($rows[$hi]);
            for ($i = $hi + 1, $n = count($rows); $i < $n; $i++) {
                $assoc = $this->assoc($headers, $rows[$i] ?? []);
                if ($this->empty($assoc)) {
                    continue;
                }
                $out[] = ['sheet' => $sheet->getTitle(), 'row_number' => $i + 1, 'cells' => $assoc];
            }
        }
        return $out;
    }

    private function readCsv(string $path): array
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
        $headers = $this->headers($rows[$hi]);
        $out = [];
        for ($i = $hi + 1, $n = count($rows); $i < $n; $i++) {
            $assoc = $this->assoc($headers, $rows[$i] ?? []);
            if (!$this->empty($assoc)) {
                $out[] = ['sheet' => 'CSV', 'row_number' => $i + 1, 'cells' => $assoc];
            }
        }
        return $out;
    }

    private function headerIndex(array $rows): ?int
    {
        foreach (array_slice($rows, 0, 15) as $i => $row) {
            $line = mb_strtolower(implode(' ', array_map('strval', $row)));
            if (preg_match('/(predmer|sifra|rb|redni|red_br|r_br|br_predmera|opis|kolicin)/u', $line)) {
                return $i;
            }
        }
        return isset($rows[0]) ? 0 : null;
    }

    private function headers(array $row): array
    {
        $h = [];
        foreach ($row as $i => $v) {
            $t = trim((string) $v);
            $h[$i] = $t === '' ? 'col_' . $i : Str::slug($t, '_');
        }
        return $h;
    }

    private function assoc(array $headers, array $row): array
    {
        $a = [];
        foreach ($headers as $i => $key) {
            if (isset($row[$i]) && trim((string) $row[$i]) !== '') {
                $a[$key] = $row[$i];
            }
        }
        return $a;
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
