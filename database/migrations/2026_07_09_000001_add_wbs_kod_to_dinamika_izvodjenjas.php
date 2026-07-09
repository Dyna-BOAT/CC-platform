<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'wbs_kod')) {
                $table->string('wbs_kod', 100)->nullable()->after('sifra_ugovaranja');
            }
        });
    }

    public function down(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (Schema::hasColumn('dinamika_izvodjenjas', 'wbs_kod')) {
                $table->dropColumn('wbs_kod');
            }
        });
    }
};
