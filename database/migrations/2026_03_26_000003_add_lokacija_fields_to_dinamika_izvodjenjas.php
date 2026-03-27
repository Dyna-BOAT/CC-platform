<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'lokacija_na_objektu_opis')) {
                $table->text('lokacija_na_objektu_opis')->nullable()->after('napomene');
            }
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'lokacija_na_objektu_slika')) {
                $table->string('lokacija_na_objektu_slika')->nullable()->after('lokacija_na_objektu_opis');
            }
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'lokacija_pin_x')) {
                $table->decimal('lokacija_pin_x', 10, 4)->nullable()->after('lokacija_na_objektu_slika');
            }
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'lokacija_pin_y')) {
                $table->decimal('lokacija_pin_y', 10, 4)->nullable()->after('lokacija_pin_x');
            }
        });
    }

    public function down(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (Schema::hasColumn('dinamika_izvodjenjas', 'lokacija_pin_y')) {
                $table->dropColumn('lokacija_pin_y');
            }
            if (Schema::hasColumn('dinamika_izvodjenjas', 'lokacija_pin_x')) {
                $table->dropColumn('lokacija_pin_x');
            }
            if (Schema::hasColumn('dinamika_izvodjenjas', 'lokacija_na_objektu_slika')) {
                $table->dropColumn('lokacija_na_objektu_slika');
            }
            if (Schema::hasColumn('dinamika_izvodjenjas', 'lokacija_na_objektu_opis')) {
                $table->dropColumn('lokacija_na_objektu_opis');
            }
        });
    }
};

