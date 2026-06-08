<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('situacija_izlazna')) {
            return;
        }

        Schema::table('situacija_izlazna', function (Blueprint $table) {
            if (!Schema::hasColumn('situacija_izlazna', 'tip_racuna')) {
                $table->string('tip_racuna', 32)->nullable()->after('tip');
            }
            if (!Schema::hasColumn('situacija_izlazna', 'dinamika_izvodjenja_id')) {
                $table->unsignedBigInteger('dinamika_izvodjenja_id')->nullable()->after('anex_ugovor_investitor_id');
            }
        });

        if (Schema::hasTable('dinamika_izvodjenjas') && Schema::hasColumn('situacija_izlazna', 'dinamika_izvodjenja_id')) {
            Schema::table('situacija_izlazna', function (Blueprint $table) {
                $table->foreign('dinamika_izvodjenja_id')
                    ->references('id')
                    ->on('dinamika_izvodjenjas')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('situacija_izlazna')) {
            return;
        }

        Schema::table('situacija_izlazna', function (Blueprint $table) {
            if (Schema::hasColumn('situacija_izlazna', 'dinamika_izvodjenja_id')) {
                try {
                    $table->dropForeign(['dinamika_izvodjenja_id']);
                } catch (\Throwable $e) {
                    // ignore
                }
                $table->dropColumn('dinamika_izvodjenja_id');
            }
            if (Schema::hasColumn('situacija_izlazna', 'tip_racuna')) {
                $table->dropColumn('tip_racuna');
            }
        });
    }
};
