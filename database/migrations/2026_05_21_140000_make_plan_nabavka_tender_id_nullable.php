<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('plan_nabavkas') || !Schema::hasColumn('plan_nabavkas', 'tender_id')) {
            return;
        }

        if ($this->columnIsNullable('plan_nabavkas', 'tender_id')) {
            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            Schema::table('plan_nabavkas', function (Blueprint $table) {
                $table->unsignedBigInteger('tender_id')->nullable()->change();
            });

            return;
        }

        $this->dropForeignKeysOnColumn('plan_nabavkas', 'tender_id');

        DB::statement('ALTER TABLE `plan_nabavkas` MODIFY `tender_id` BIGINT UNSIGNED NULL');

        if (!$this->foreignKeyExists('plan_nabavkas', 'tender_id')) {
            DB::statement(
                'ALTER TABLE `plan_nabavkas` ADD CONSTRAINT `plan_nabavkas_tender_id_foreign` '
                . 'FOREIGN KEY (`tender_id`) REFERENCES `tenders` (`id`) ON DELETE SET NULL'
            );
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('plan_nabavkas') || !Schema::hasColumn('plan_nabavkas', 'tender_id')) {
            return;
        }

        if (!$this->columnIsNullable('plan_nabavkas', 'tender_id')) {
            return;
        }

        $this->dropForeignKeysOnColumn('plan_nabavkas', 'tender_id');

        // Samo ako nema NULL vrednosti — inače rollback ne može proći
        $nullCount = (int) DB::table('plan_nabavkas')->whereNull('tender_id')->count();
        if ($nullCount > 0) {
            return;
        }

        DB::statement('ALTER TABLE `plan_nabavkas` MODIFY `tender_id` BIGINT UNSIGNED NOT NULL');

        if (!$this->foreignKeyExists('plan_nabavkas', 'tender_id')) {
            DB::statement(
                'ALTER TABLE `plan_nabavkas` ADD CONSTRAINT `plan_nabavkas_tender_id_foreign` '
                . 'FOREIGN KEY (`tender_id`) REFERENCES `tenders` (`id`) ON DELETE CASCADE'
            );
        }
    }

    private function columnIsNullable(string $table, string $column): bool
    {
        if (DB::getDriverName() === 'sqlite') {
            $row = collect(DB::select('PRAGMA table_info('.$table.')'))
                ->first(fn ($columnInfo) => $columnInfo->name === $column);

            return $row !== null && (int) $row->notnull === 0;
        }

        $row = DB::selectOne(
            'SELECT IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );

        return $row && strtoupper((string) $row->IS_NULLABLE) === 'YES';
    }

    private function foreignKeyExists(string $table, string $column): bool
    {
        return count($this->foreignKeyNames($table, $column)) > 0;
    }

    /** @return list<string> */
    private function foreignKeyNames(string $table, string $column): array
    {
        $rows = DB::select(
            'SELECT CONSTRAINT_NAME AS name
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
               AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table, $column]
        );

        return array_map(fn ($r) => (string) $r->name, $rows);
    }

    private function dropForeignKeysOnColumn(string $table, string $column): void
    {
        foreach ($this->foreignKeyNames($table, $column) as $constraint) {
            DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$constraint}`");
        }
    }
};
