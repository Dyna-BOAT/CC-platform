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
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (!Schema::hasColumn('dinamika_izvodjenjas', 'podpozicija_radova_id')) {
                $table->foreignId('podpozicija_radova_id')
                    ->nullable()
                    ->after('pozicija_radova_id')
                    ->constrained('podpozicija_radovas')
                    ->nullOnDelete();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (Schema::hasColumn('dinamika_izvodjenjas', 'podpozicija_radova_id')) {
                $table->dropForeign(['podpozicija_radova_id']);
                $table->dropColumn('podpozicija_radova_id');
            }
        });
    }
};
