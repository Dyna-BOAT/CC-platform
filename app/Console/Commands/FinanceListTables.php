<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FinanceListTables extends Command
{
    protected $signature = 'finance:tables {--connection=sqlsrv_finance : Laravel connection name}';

    protected $description = 'Test SQL Server connection and list all tables';

    public function handle(): int
    {
        $connectionName = (string) $this->option('connection');

        try {
            // Basic ping
            $dbNameRow = DB::connection($connectionName)->selectOne('SELECT DB_NAME() AS db_name');
            $dbName = $dbNameRow->db_name ?? null;

            $rows = DB::connection($connectionName)->select("
                SELECT
                    TABLE_CATALOG,
                    TABLE_SCHEMA,
                    TABLE_NAME,
                    TABLE_TYPE
                FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_TYPE IN ('BASE TABLE', 'VIEW')
                ORDER BY TABLE_SCHEMA, TABLE_NAME
            ");

            $this->info("Connected OK. DB: " . ($dbName ?: '(unknown)'));
            $this->line("Total: " . count($rows));

            $this->table(
                ['catalog', 'schema', 'name', 'type'],
                collect($rows)->map(function ($r) {
                    return [
                        'catalog' => $r->TABLE_CATALOG ?? '',
                        'schema' => $r->TABLE_SCHEMA ?? '',
                        'name' => $r->TABLE_NAME ?? '',
                        'type' => $r->TABLE_TYPE ?? '',
                    ];
                })->all()
            );

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error("Connection failed ({$connectionName}): " . $e->getMessage());
            return self::FAILURE;
        }
    }
}

