<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pivot: dokument odobrene ponude (plan_ugovaranja_file) vezan za stavku plana (plan_id na fajlu) i stavku dinamike.
     */
    public function up(): void
    {
        Schema::create('odobrena_ponuda_dinamika', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_ugovaranja_file_id')->constrained('plan_ugovaranja_files')->onDelete('cascade');
            $table->unsignedBigInteger('dinamika_stavka_id');
            $table->timestamps();

            $table->unique(['plan_ugovaranja_file_id', 'dinamika_stavka_id'], 'odobrena_dinamika_unique');
            $table->foreign('dinamika_stavka_id')->references('id')->on('dinamika_izvodjenjas')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odobrena_ponuda_dinamika');
    }
};
