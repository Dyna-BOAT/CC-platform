<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('dinamika_izvodjenjas')) {
            Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
                if (!Schema::hasColumn('dinamika_izvodjenjas', 'updated_by')) {
                    $table->unsignedBigInteger('updated_by')->nullable()->after('user_id');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('dinamika_izvodjenjas')) {
            Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
                if (Schema::hasColumn('dinamika_izvodjenjas', 'updated_by')) {
                    $table->dropColumn('updated_by');
                }
            });
        }
    }
};
