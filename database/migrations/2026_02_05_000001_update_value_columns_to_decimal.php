<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * NOTE: Changing column types requires the doctrine/dbal package installed.
     */
    public function up(): void
    {
        // PlanUgovaranja
        if (Schema::hasTable('plan_ugovaranjas')) {
            Schema::table('plan_ugovaranjas', function (Blueprint $table) {
                if (Schema::hasColumn('plan_ugovaranjas', 'vrednost_radova')) {
                    $table->decimal('vrednost_radova', 15, 2)->nullable()->change();
                }
            });
        }

        // Dinamika
        if (Schema::hasTable('dinamika_izvodjenjas')) {
            Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
                if (Schema::hasColumn('dinamika_izvodjenjas', 'planirana_vrednost_radova')) {
                    $table->decimal('planirana_vrednost_radova', 15, 2)->nullable()->change();
                }
            });
        }

        // Lista ponuda
        if (Schema::hasTable('lista_ponudas')) {
            Schema::table('lista_ponudas', function (Blueprint $table) {
                if (Schema::hasColumn('lista_ponudas', 'vrednost_radova')) {
                    $table->decimal('vrednost_radova', 15, 2)->nullable()->change();
                }
            });
        }

        // Situacija izlazna
        if (Schema::hasTable('situacija_izlazna')) {
            Schema::table('situacija_izlazna', function (Blueprint $table) {
                if (Schema::hasColumn('situacija_izlazna', 'vrednost')) {
                    $table->decimal('vrednost', 15, 2)->nullable()->change();
                }
            });
        }
    }

    public function down(): void
    {
        // Intentionally left blank — reversing column type changes may be destructive.
    }
};
