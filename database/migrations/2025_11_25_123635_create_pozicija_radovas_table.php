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
        Schema::create('pozicija_radovas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vrsta_radova_id')->constrained('vrsta_radovas')->cascadeOnDelete();
            $table->string('sifra')->nullable();
            $table->string('opis');
            $table->string('jedinica_mere')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pozicija_radovas');
    }
};
