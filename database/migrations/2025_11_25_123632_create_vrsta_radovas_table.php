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
    Schema::create('vrsta_radovas', function (Blueprint $table) {
        $table->id();
        $table->foreignId('grupa_radova_id')->constrained('grupa_radovas')->cascadeOnDelete();
        $table->string('naziv');
        $table->text('opis')->nullable();
        $table->timestamps();
    });
}


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vrsta_radovas');
    }
};
