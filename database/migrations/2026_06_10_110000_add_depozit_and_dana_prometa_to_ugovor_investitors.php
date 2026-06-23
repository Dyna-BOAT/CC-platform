<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ugovor_investitors')) {
            return;
        }

        Schema::table('ugovor_investitors', function (Blueprint $table) {
            if (! Schema::hasColumn('ugovor_investitors', 'depozit')) {
                $table->unsignedInteger('depozit')->nullable()->after('avans');
            }
            if (! Schema::hasColumn('ugovor_investitors', 'dana_od_datuma_prometa')) {
                $table->unsignedSmallInteger('dana_od_datuma_prometa')->nullable()->after('depozit');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ugovor_investitors')) {
            return;
        }

        Schema::table('ugovor_investitors', function (Blueprint $table) {
            if (Schema::hasColumn('ugovor_investitors', 'dana_od_datuma_prometa')) {
                $table->dropColumn('dana_od_datuma_prometa');
            }
            if (Schema::hasColumn('ugovor_investitors', 'depozit')) {
                $table->dropColumn('depozit');
            }
        });
    }
};
