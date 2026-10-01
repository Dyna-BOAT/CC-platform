<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('offer_comparison_sheet_statuses')) {
            return;
        }
        if (Schema::hasColumn('offer_comparison_sheet_statuses', 'worker_ids')) {
            return;
        }

        Schema::table('offer_comparison_sheet_statuses', function (Blueprint $table) {
            $table->json('worker_ids')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('offer_comparison_sheet_statuses')
            && Schema::hasColumn('offer_comparison_sheet_statuses', 'worker_ids')) {
            Schema::table('offer_comparison_sheet_statuses', function (Blueprint $table) {
                $table->dropColumn('worker_ids');
            });
        }
    }
};
