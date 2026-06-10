<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('situacija_ulazna')) {
            return;
        }

        Schema::table('situacija_ulazna', function (Blueprint $table) {
            if (!Schema::hasColumn('situacija_ulazna', 'anex_ugovor_podizvodjac_id')) {
                $table->unsignedBigInteger('anex_ugovor_podizvodjac_id')->nullable()->after('ugovor_podizvodjac_id');
                $table->foreign('anex_ugovor_podizvodjac_id', 'situacija_ulazna_anex_fk')
                    ->references('id')
                    ->on('ugovor_podizvodjac_aneksi')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('situacija_ulazna') || !Schema::hasColumn('situacija_ulazna', 'anex_ugovor_podizvodjac_id')) {
            return;
        }

        Schema::table('situacija_ulazna', function (Blueprint $table) {
            $table->dropForeign('situacija_ulazna_anex_fk');
            $table->dropColumn('anex_ugovor_podizvodjac_id');
        });
    }
};
