<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('situacija_ulazna') || !Schema::hasTable('ugovor_podizvodjacs')) {
            return;
        }

        if (!Schema::hasColumn('situacija_ulazna', 'ugovor_podizvodjac_id')) {
            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            $foreignKeyExists = collect(DB::select('PRAGMA foreign_key_list(situacija_ulazna)'))
                ->contains(fn ($row) => $row->from === 'ugovor_podizvodjac_id'
                    && $row->table === 'ugovor_podizvodjacs');
        } else {
            $foreignKeyExists = DB::selectOne(
                'SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?
                   AND COLUMN_NAME = ?
                   AND REFERENCED_TABLE_NAME = ?
                 LIMIT 1',
                ['situacija_ulazna', 'ugovor_podizvodjac_id', 'ugovor_podizvodjacs']
            );
        }
        if ($foreignKeyExists) {
            return;
        }

        Schema::table('situacija_ulazna', function (Blueprint $table) {
            $table->foreign('ugovor_podizvodjac_id')
                ->references('id')
                ->on('ugovor_podizvodjacs')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('situacija_ulazna') && Schema::hasColumn('situacija_ulazna', 'ugovor_podizvodjac_id')) {
            Schema::table('situacija_ulazna', function (Blueprint $table) {
                $table->dropForeign(['ugovor_podizvodjac_id']);
            });
        }
    }
};
