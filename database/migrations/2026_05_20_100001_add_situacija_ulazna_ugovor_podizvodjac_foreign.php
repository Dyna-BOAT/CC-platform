<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
