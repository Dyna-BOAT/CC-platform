<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('poslovni_partners')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if (Schema::hasColumn('poslovni_partners', 'tip_partnera')) {
            $this->wrapScalarColumnAsJsonArray('tip_partnera');
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE poslovni_partners MODIFY tip_partnera JSON NULL');
            }
        }

        if (Schema::hasColumn('poslovni_partners', 'delatnost')) {
            $this->wrapScalarColumnAsJsonArray('delatnost');
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE poslovni_partners MODIFY delatnost JSON NULL');
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('poslovni_partners')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if (Schema::hasColumn('poslovni_partners', 'tip_partnera')) {
            $this->unwrapJsonArrayToScalar('tip_partnera');
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE poslovni_partners MODIFY tip_partnera VARCHAR(80) NULL');
            }
        }

        if (Schema::hasColumn('poslovni_partners', 'delatnost')) {
            $this->unwrapJsonArrayToScalar('delatnost');
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE poslovni_partners MODIFY delatnost VARCHAR(80) NULL');
            }
        }
    }

    private function wrapScalarColumnAsJsonArray(string $column): void
    {
        $rows = DB::table('poslovni_partners')->select('id', $column)->get();

        foreach ($rows as $row) {
            $raw = $row->{$column};
            if ($raw === null || $raw === '') {
                DB::table('poslovni_partners')->where('id', $row->id)->update([$column => null]);
                continue;
            }

            $decoded = json_decode((string) $raw, true);
            if (is_array($decoded)) {
                $normalized = array_values(array_filter(
                    array_map(static fn ($v) => is_string($v) ? trim($v) : '', $decoded),
                    static fn ($v) => $v !== ''
                ));
                DB::table('poslovni_partners')->where('id', $row->id)->update([
                    $column => $normalized === [] ? null : json_encode($normalized, JSON_UNESCAPED_UNICODE),
                ]);
                continue;
            }

            $scalar = trim((string) $raw);
            DB::table('poslovni_partners')->where('id', $row->id)->update([
                $column => $scalar === '' ? null : json_encode([$scalar], JSON_UNESCAPED_UNICODE),
            ]);
        }
    }

    private function unwrapJsonArrayToScalar(string $column): void
    {
        $rows = DB::table('poslovni_partners')->select('id', $column)->get();

        foreach ($rows as $row) {
            $raw = $row->{$column};
            if ($raw === null || $raw === '') {
                DB::table('poslovni_partners')->where('id', $row->id)->update([$column => null]);
                continue;
            }

            $decoded = json_decode((string) $raw, true);
            if (is_array($decoded)) {
                $first = null;
                foreach ($decoded as $item) {
                    if (is_string($item) && trim($item) !== '') {
                        $first = trim($item);
                        break;
                    }
                }
                DB::table('poslovni_partners')->where('id', $row->id)->update([$column => $first]);
                continue;
            }

            $scalar = trim((string) $raw);
            DB::table('poslovni_partners')->where('id', $row->id)->update([
                $column => $scalar === '' ? null : $scalar,
            ]);
        }
    }
};
