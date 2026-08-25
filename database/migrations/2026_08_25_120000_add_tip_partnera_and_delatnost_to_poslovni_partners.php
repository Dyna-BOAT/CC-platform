<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('poslovni_partners')) {
            return;
        }

        Schema::table('poslovni_partners', function (Blueprint $table) {
            $addingTipPartnera = ! Schema::hasColumn('poslovni_partners', 'tip_partnera');

            if ($addingTipPartnera) {
                if (Schema::hasColumn('poslovni_partners', 'tip')) {
                    $table->json('tip_partnera')->nullable()->after('tip');
                } else {
                    $table->json('tip_partnera')->nullable();
                }
            }

            if (! Schema::hasColumn('poslovni_partners', 'delatnost')) {
                if ($addingTipPartnera || Schema::hasColumn('poslovni_partners', 'tip_partnera')) {
                    $table->json('delatnost')->nullable()->after('tip_partnera');
                } elseif (Schema::hasColumn('poslovni_partners', 'tip')) {
                    $table->json('delatnost')->nullable()->after('tip');
                } else {
                    $table->json('delatnost')->nullable();
                }
            }
        });

        $this->normalizeColumnToJsonArray('tip_partnera');
        $this->normalizeColumnToJsonArray('delatnost');

        $this->ensureJsonColumnType('tip_partnera');
        $this->ensureJsonColumnType('delatnost');
    }

    public function down(): void
    {
        if (! Schema::hasTable('poslovni_partners')) {
            return;
        }

        Schema::table('poslovni_partners', function (Blueprint $table) {
            $cols = [];
            foreach (['tip_partnera', 'delatnost'] as $col) {
                if (Schema::hasColumn('poslovni_partners', $col)) {
                    $cols[] = $col;
                }
            }
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }

    private function normalizeColumnToJsonArray(string $column): void
    {
        if (! Schema::hasColumn('poslovni_partners', $column)) {
            return;
        }

        $rows = DB::table('poslovni_partners')
            ->select(['id', $column])
            ->whereNotNull($column)
            ->get();

        foreach ($rows as $row) {
            $raw = $row->{$column};
            if ($raw === null || $raw === '') {
                DB::table('poslovni_partners')->where('id', $row->id)->update([$column => null]);
                continue;
            }

            if (is_array($raw)) {
                $list = array_values(array_filter(array_map(
                    static fn ($v) => is_string($v) || is_numeric($v) ? trim((string) $v) : '',
                    $raw
                ), static fn (string $v) => $v !== ''));
                DB::table('poslovni_partners')->where('id', $row->id)->update([
                    $column => $list === [] ? null : json_encode($list, JSON_UNESCAPED_UNICODE),
                ]);
                continue;
            }

            $trimmed = trim((string) $raw);
            if ($trimmed === '') {
                DB::table('poslovni_partners')->where('id', $row->id)->update([$column => null]);
                continue;
            }

            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $list = array_values(array_filter(array_map(
                    static fn ($v) => is_string($v) || is_numeric($v) ? trim((string) $v) : '',
                    $decoded
                ), static fn (string $v) => $v !== ''));
                DB::table('poslovni_partners')->where('id', $row->id)->update([
                    $column => $list === [] ? null : json_encode($list, JSON_UNESCAPED_UNICODE),
                ]);
                continue;
            }

            // Legacy single string key → JSON array.
            DB::table('poslovni_partners')->where('id', $row->id)->update([
                $column => json_encode([$trimmed], JSON_UNESCAPED_UNICODE),
            ]);
        }
    }

    private function ensureJsonColumnType(string $column): void
    {
        if (! Schema::hasColumn('poslovni_partners', $column)) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver !== 'mysql' && $driver !== 'mariadb') {
            return;
        }

        $info = DB::selectOne(
            'SHOW COLUMNS FROM poslovni_partners WHERE Field = ?',
            [$column]
        );
        $type = strtolower((string) ($info->Type ?? ''));
        if (str_contains($type, 'json')) {
            return;
        }

        DB::statement("ALTER TABLE poslovni_partners MODIFY COLUMN `{$column}` JSON NULL");
    }
};
