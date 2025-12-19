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
        Schema::create('analiza_file_ponuda', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('analiza_file_id');
            $table->unsignedBigInteger('lista_ponuda_id');
            $table->timestamps();

            $table->foreign('analiza_file_id')->references('id')->on('analiza_files');
            $table->foreign('lista_ponuda_id')->references('id')->on('lista_ponudas');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analiza_file_ponuda');
    }
};