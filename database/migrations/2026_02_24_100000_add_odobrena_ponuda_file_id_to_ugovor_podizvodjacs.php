<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Veza 1:1: ugovor podizvođač — odobrena ponuda (dokument iz plan_ugovaranja_files).
     */
    public function up(): void
    {
        Schema::table('ugovor_podizvodjacs', function (Blueprint $table) {
            $table->unsignedBigInteger('odobrena_ponuda_file_id')->nullable()->after('plan_ugovaranja_id');
            $table->foreign('odobrena_ponuda_file_id')->references('id')->on('plan_ugovaranja_files')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('ugovor_podizvodjacs', function (Blueprint $table) {
            $table->dropForeign(['odobrena_ponuda_file_id']);
            $table->dropColumn('odobrena_ponuda_file_id');
        });
    }
};
