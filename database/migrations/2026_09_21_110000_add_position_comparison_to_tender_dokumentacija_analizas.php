<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tender_dokumentacija_analizas')) {
            return;
        }
        if (Schema::hasColumn('tender_dokumentacija_analizas', 'position_comparison')) {
            return;
        }

        Schema::table('tender_dokumentacija_analizas', function (Blueprint $table) {
            $table->json('position_comparison')->nullable()->after('selected_sources');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tender_dokumentacija_analizas')) {
            return;
        }
        if (! Schema::hasColumn('tender_dokumentacija_analizas', 'position_comparison')) {
            return;
        }

        Schema::table('tender_dokumentacija_analizas', function (Blueprint $table) {
            $table->dropColumn('position_comparison');
        });
    }
};
