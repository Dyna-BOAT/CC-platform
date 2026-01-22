<?php

$csvFile = config_path('folders/struktura.csv'); // proveri ime fajla

$struktura = [];
if (file_exists($csvFile)) {
    $lines = file($csvFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $struktura[] = trim($line);
    }
}

return [
    'struktura' => $struktura,
];