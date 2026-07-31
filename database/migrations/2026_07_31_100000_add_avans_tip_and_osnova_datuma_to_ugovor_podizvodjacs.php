<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ugovor_podizvodjacs')) {
            return;
        }

        Schema::table('ugovor_podizvodjacs', function (Blueprint $table) {
            if (! Schema::hasColumn('ugovor_podizvodjacs', 'avans_tip')) {
                $table->string('avans_tip', 20)->nullable()->after('avans_iznos');
            }
            if (! Schema::hasColumn('ugovor_podizvodjacs', 'avans_osnova_datuma')) {
                $table->string('avans_osnova_datuma', 40)->nullable()->after('avans_tip');
            }
            if (! Schema::hasColumn('ugovor_podizvodjacs', 'datum_potpisivanja')) {
                $table->date('datum_potpisivanja')->nullable()->after('avans_osnova_datuma');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ugovor_podizvodjacs')) {
            return;
        }

        Schema::table('ugovor_podizvodjacs', function (Blueprint $table) {
            foreach (['datum_potpisivanja', 'avans_osnova_datuma', 'avans_tip'] as $col) {
                if (Schema::hasColumn('ugovor_podizvodjacs', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
