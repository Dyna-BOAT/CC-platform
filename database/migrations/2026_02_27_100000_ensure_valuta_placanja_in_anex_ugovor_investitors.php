<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('anex_ugovor_investitors') && !Schema::hasColumn('anex_ugovor_investitors', 'valuta_placanja')) {
            Schema::table('anex_ugovor_investitors', function (Blueprint $table) {
                $table->string('valuta_placanja', 10)->nullable()->after('kraj');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('anex_ugovor_investitors', 'valuta_placanja')) {
            Schema::table('anex_ugovor_investitors', function (Blueprint $table) {
                $table->dropColumn('valuta_placanja');
            });
        }
    }
};
