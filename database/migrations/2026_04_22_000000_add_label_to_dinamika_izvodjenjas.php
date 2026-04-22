<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('dinamika_izvodjenjas')) return;

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'label')) {
                $table->string('label', 20)->nullable()->after('status_aktivnosti')->index();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('dinamika_izvodjenjas')) return;

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (Schema::hasColumn('dinamika_izvodjenjas', 'label')) {
                $table->dropIndex(['label']);
                $table->dropColumn('label');
            }
        });
    }
};

