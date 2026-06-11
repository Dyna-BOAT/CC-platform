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
        $best = null;
        $bestScore = 0;
        foreach (array_slice($rows, 0, 30) as $i => $row) {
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

            if (in_array($slug, ['poz', 'poz_'], true) || preg_match('/^poz\.?$/u', $lower)) {
                $hasPoz = true;
            }
            if (str_contains($slug, 'opis') || str_contains($lower, 'opis radova')) {
                $hasOpis = true;
            }
            if (str_contains($slug, 'kolicina') || str_contains($lower, 'količina')) {
                $hasKolicina = true;
            }
            if (preg_match('/^(jed|jm|jedinica)/u', $slug) || (str_contains($lower, 'jed') && str_contains($lower, 'mere'))) {
                $hasJm = true;
            }
        }

        $score = ($hasPoz ? 1 : 0) + ($hasOpis ? 2 : 0) + ($hasKolicina ? 2 : 0) + ($hasJm ? 1 : 0);
        $line = implode(' ', array_map('strval', $row));
        if (mb_strlen(trim((string) ($row[0] ?? ''))) > 100) {
            $score -= 4;
        }
        if (preg_match('/predmer.*predračun|predmer.*predracun/ui', $line)) {
            $score -= 3;
        }

        return $score;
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
