<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dodaj sifra kolonu u grupa_radovas ako već ne postoji
        if (!Schema::hasColumn('grupa_radovas', 'sifra')) {
            Schema::table('grupa_radovas', function (Blueprint $table) {
                $table->string('sifra')->nullable()->after('id');
            });
        }

        // Dodaj sifra kolonu u vrsta_radovas ako već ne postoji
        if (!Schema::hasColumn('vrsta_radovas', 'sifra')) {
            Schema::table('vrsta_radovas', function (Blueprint $table) {
                $table->string('sifra')->nullable()->after('id');
            });
        }

        // Dodaj sifra kolonu u pozicija_radovas ako već ne postoji
        if (!Schema::hasColumn('pozicija_radovas', 'sifra')) {
            Schema::table('pozicija_radovas', function (Blueprint $table) {
                $table->string('sifra')->nullable()->after('id');
            });
        }

        // Dodaj sifra kolonu u podpozicija_radovas ako već ne postoji
        if (!Schema::hasColumn('podpozicija_radovas', 'sifra')) {
            Schema::table('podpozicija_radovas', function (Blueprint $table) {
                $table->string('sifra')->nullable()->after('id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('grupa_radovas', 'sifra')) {
            Schema::table('grupa_radovas', function (Blueprint $table) {
                $table->dropColumn('sifra');
            });
        }

        if (Schema::hasColumn('vrsta_radovas', 'sifra')) {
            Schema::table('vrsta_radovas', function (Blueprint $table) {
                $table->dropColumn('sifra');
            });
        }

        if (Schema::hasColumn('pozicija_radovas', 'sifra')) {
            Schema::table('pozicija_radovas', function (Blueprint $table) {
                $table->dropColumn('sifra');
            });
        }

        if (Schema::hasColumn('podpozicija_radovas', 'sifra')) {
            Schema::table('podpozicija_radovas', function (Blueprint $table) {
                $table->dropColumn('sifra');
            });
        }
    }
};
