<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tenders')) {
            return;
        }

        Schema::table('tenders', function (Blueprint $table) {
            if (!Schema::hasColumn('tenders', 'tep0_updated_by')) {
                $table->foreignId('tep0_updated_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('tenders', 'tep0_updated_at')) {
                $table->timestamp('tep0_updated_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('tenders')) {
            return;
        }

        Schema::table('tenders', function (Blueprint $table) {
            if (Schema::hasColumn('tenders', 'tep0_updated_by')) {
                $table->dropForeign(['tep0_updated_by']);
                $table->dropColumn('tep0_updated_by');
            }
            if (Schema::hasColumn('tenders', 'tep0_updated_at')) {
                $table->dropColumn('tep0_updated_at');
            }
        });
    }
};
