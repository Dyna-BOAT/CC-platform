<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tenders') && ! Schema::hasColumn('tenders', 'tep0_marza_percent')) {
            Schema::table('tenders', function (Blueprint $table) {
                $table->decimal('tep0_marza_percent', 8, 4)->nullable()->after('tep0_opsti_trosak_gradilista');
            });
        }
        if (Schema::hasTable('project_licna_kartas') && ! Schema::hasColumn('project_licna_kartas', 'tep0_marza_percent')) {
            Schema::table('project_licna_kartas', function (Blueprint $table) {
                $table->decimal('tep0_marza_percent', 8, 4)->nullable()->after('tep0_opsti_trosak_gradilista');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tenders') && Schema::hasColumn('tenders', 'tep0_marza_percent')) {
            Schema::table('tenders', function (Blueprint $table) {
                $table->dropColumn('tep0_marza_percent');
            });
        }
        if (Schema::hasTable('project_licna_kartas') && Schema::hasColumn('project_licna_kartas', 'tep0_marza_percent')) {
            Schema::table('project_licna_kartas', function (Blueprint $table) {
                $table->dropColumn('tep0_marza_percent');
            });
        }
    }
};
