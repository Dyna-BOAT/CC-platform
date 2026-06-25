<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$conn = DB::connection('sqlsrv_finance');

$tables = $conn->select("
    SELECT TOP 150 TABLE_NAME
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = 'dbo'
      AND (
        TABLE_NAME LIKE '%fd_%'
        OR TABLE_NAME LIKE '%stavk%'
        OR TABLE_NAME LIKE '%artik%'
        OR TABLE_NAME LIKE '%rob%'
        OR TABLE_NAME LIKE '%kalk%'
      )
    ORDER BY TABLE_NAME
");

echo "== TABLES ==\n";
foreach ($tables as $row) {
    echo $row->TABLE_NAME . "\n";
}

echo "\n== COLUMNS ==\n";
$columns = $conn->select("
    SELECT TOP 300 TABLE_NAME, COLUMN_NAME
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'dbo'
      AND (
        COLUMN_NAME LIKE '%artik%'
        OR COLUMN_NAME LIKE '%kolic%'
        OR COLUMN_NAME LIKE '%jedin%'
        OR COLUMN_NAME LIKE '%sifra%'
        OR COLUMN_NAME LIKE '%partner%'
        OR COLUMN_NAME LIKE '%promet%'
        OR COLUMN_NAME LIKE '%plac%'
        OR COLUMN_NAME LIKE '%pdv%'
        OR COLUMN_NAME LIKE '%naziv%'
      )
    ORDER BY TABLE_NAME, COLUMN_NAME
");

foreach ($columns as $row) {
    echo $row->TABLE_NAME . ' | ' . $row->COLUMN_NAME . "\n";
}
