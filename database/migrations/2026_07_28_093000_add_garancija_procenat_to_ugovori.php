<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ugovor_podizvodjacs') && ! Schema::hasColumn('ugovor_podizvodjacs', 'garancija_procenat')) {
            Schema::table('ugovor_podizvodjacs', function (Blueprint $table) {
                $table->decimal('garancija_procenat', 5, 2)->nullable()->after('depozit');
            });
        }

        if (Schema::hasTable('ugovor_investitors') && ! Schema::hasColumn('ugovor_investitors', 'garancija_procenat')) {
            Schema::table('ugovor_investitors', function (Blueprint $table) {
                $table->decimal('garancija_procenat', 5, 2)->nullable()->after('retencija_dobro_izvrsenje_procenat');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ugovor_podizvodjacs') && Schema::hasColumn('ugovor_podizvodjacs', 'garancija_procenat')) {
            Schema::table('ugovor_podizvodjacs', function (Blueprint $table) {
                $table->dropColumn('garancija_procenat');
            });
        }

        if (Schema::hasTable('ugovor_investitors') && Schema::hasColumn('ugovor_investitors', 'garancija_procenat')) {
            Schema::table('ugovor_investitors', function (Blueprint $table) {
                $table->dropColumn('garancija_procenat');
            });
        }
    }
};
