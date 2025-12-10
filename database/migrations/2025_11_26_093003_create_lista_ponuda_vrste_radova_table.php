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
        Schema::create('lista_ponuda_vrste_radova', function (Blueprint $table) {
        $table->id();
        $table->foreignId('lista_ponuda_id')->constrained('lista_ponudas')->onDelete('cascade');
        $table->foreignId('vrsta_radova_id')->constrained('vrsta_radovas')->onDelete('cascade');
    });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lista_ponuda_vrste_radova');
    }
};
