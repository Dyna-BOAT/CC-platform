<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tender_dokumentacija_analiza_findings', function (Blueprint $table) {
            if (! Schema::hasColumn('tender_dokumentacija_analiza_findings', 'work_group')) {
                $table->string('work_group', 32)->nullable()->after('category');
                $table->index(['analiza_id', 'work_group'], 'tdaf_analiza_wg_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tender_dokumentacija_analiza_findings', function (Blueprint $table) {
            if (Schema::hasColumn('tender_dokumentacija_analiza_findings', 'work_group')) {
                $table->dropIndex('tdaf_analiza_wg_idx');
                $table->dropColumn('work_group');
            }
        });
    }
};
