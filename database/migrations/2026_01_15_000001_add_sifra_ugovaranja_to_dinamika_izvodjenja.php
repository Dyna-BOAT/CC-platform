<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'sifra_ugovaranja')) {
                $table->string('sifra_ugovaranja')->nullable();
            }
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'podpozicija_radova_id')) {
                $column = $table->unsignedBigInteger('podpozicija_radova_id')->nullable();
                if (Schema::hasColumn('dinamika_izvodjenjas', 'pozicija_radova_id')) {
                    $column;
                }
                $table->foreign('podpozicija_radova_id')
                    ->references('id')
                    ->on('podpozicija_radovas')
                    ->onDelete('set null');
            }
        });
    }

    public function down(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->dropForeign(['podpozicija_radova_id']);
            $table->dropColumn(['sifra_ugovaranja', 'podpozicija_radova_id']);
        });
    }
};
