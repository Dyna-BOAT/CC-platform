<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('dinamika_izvodjenjas')) {
            return;
        }

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'pozicija_predmera')) {
                $table->string('pozicija_predmera', 32)->nullable()->after('sifra_ugovaranja');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('dinamika_izvodjenjas')) {
            return;
        }

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (Schema::hasColumn('dinamika_izvodjenjas', 'pozicija_predmera')) {
                $table->dropColumn('pozicija_predmera');
            }
        });
    }
};
