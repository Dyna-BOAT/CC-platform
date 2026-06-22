<?php

$path = __DIR__ . '/1. VII privremena situacija 181-26_Structura Concept _Gosper_05.06.2026 (1).xls';
$out = __DIR__ . '/tmp_xls_analysis.txt';

if (! is_readable($path)) {
    fwrite(STDERR, "File not found: {$path}\n");
    exit(1);
}

$autoload = __DIR__ . '/vendor/autoload.php';
if (! is_readable($autoload)) {
    fwrite(STDERR, "Nema vendor/autoload.php — pokreni: composer install\n");
    exit(1);
}

require $autoload;

if (! class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
    fwrite(STDERR, "PhpSpreadsheet nije instaliran u vendor/.\n");
    fwrite(STDERR, "Jednokratno: sudo apt install -y php8.3-gd python3-pip\n");
    fwrite(STDERR, "Zatim: bash analyze_situacija_xls.sh\n");
    fwrite(STDERR, "Ili ručno: composer update phpoffice/phpspreadsheet maatwebsite/excel --no-interaction --ignore-platform-req=ext-gd\n");
    exit(1);
}

$reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
$reader->setReadDataOnly(false);
$wb = $reader->load($path);

$lines = [];
$lines[] = 'FILE: ' . basename($path);
$lines[] = 'SHEETS: ' . implode(', ', $wb->getSheetNames());

foreach ($wb->getSheetNames() as $name) {
    $sh = $wb->getSheetByName($name);
    $maxRow = min((int) $sh->getHighestRow(), 200);
    $maxCol = min(
        \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sh->getHighestColumn()),
        35
    );
    $lines[] = "\n=== SHEET: {$name} ({$maxRow} rows x col {$maxCol}) ===";

    for ($r = 1; $r <= $maxRow; $r++) {
        $parts = [];
        for ($c = 1; $c <= $maxCol; $c++) {
            $cell = $sh->getCellByColumnAndRow($c, $r);
            $val = $cell->getValue();
            if ($val === null || $val === '') {
                continue;
            }
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $display = is_string($val) && str_starts_with($val, '=')
                ? 'FORMULA:' . $val . ' => ' . json_encode($cell->getCalculatedValue())
                : json_encode($val, JSON_UNESCAPED_UNICODE);
            $parts[] = "{$col}{$r}={$display}";
        }
        if ($parts) {
            $lines[] = "R{$r}: " . implode(' | ', $parts);
        }
    }
}

file_put_contents($out, implode("\n", $lines));
echo 'Wrote ' . strlen(implode("\n", $lines)) . " bytes to tmp_xls_analysis.txt\n";
