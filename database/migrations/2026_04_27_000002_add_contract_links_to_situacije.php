<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('situacija_izlazna')) {
            Schema::table('situacija_izlazna', function (Blueprint $table) {
                if (!Schema::hasColumn('situacija_izlazna', 'ugovor_investitor_id')) {
                    $table->unsignedBigInteger('ugovor_investitor_id')->nullable()->index()->after('investitor_id');
                }
                if (!Schema::hasColumn('situacija_izlazna', 'anex_ugovor_investitor_id')) {
                    $table->unsignedBigInteger('anex_ugovor_investitor_id')->nullable()->index()->after('ugovor_investitor_id');
                }
            });
        }

        if (Schema::hasTable('situacija_ulazna')) {
            Schema::table('situacija_ulazna', function (Blueprint $table) {
                if (!Schema::hasColumn('situacija_ulazna', 'ugovor_podizvodjac_id')) {
                    $table->unsignedBigInteger('ugovor_podizvodjac_id')->nullable()->index()->after('kooperant_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('situacija_ulazna') && Schema::hasColumn('situacija_ulazna', 'ugovor_podizvodjac_id')) {
            Schema::table('situacija_ulazna', function (Blueprint $table) {
                $table->dropIndex(['ugovor_podizvodjac_id']);
                $table->dropColumn('ugovor_podizvodjac_id');
            });
        }

        if (Schema::hasTable('situacija_izlazna')) {
            Schema::table('situacija_izlazna', function (Blueprint $table) {
                if (Schema::hasColumn('situacija_izlazna', 'anex_ugovor_investitor_id')) {
                    $table->dropIndex(['anex_ugovor_investitor_id']);
                    $table->dropColumn('anex_ugovor_investitor_id');
                }
                if (Schema::hasColumn('situacija_izlazna', 'ugovor_investitor_id')) {
                    $table->dropIndex(['ugovor_investitor_id']);
                    $table->dropColumn('ugovor_investitor_id');
                }
            });
        }
    }
};

