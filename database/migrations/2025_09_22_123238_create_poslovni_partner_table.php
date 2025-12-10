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
        Schema::create('poslovni_partners', function (Blueprint $table) {
            $table->id()->primary();
            $table->string('naziv');
            $table->string('mesto');
            $table->string('drzava');
            $table->string('pib');
            $table->string('identifikacioni_broj');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('poslovni_partners');
    }
};
