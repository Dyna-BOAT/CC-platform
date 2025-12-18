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
        Schema::create('anex_ugovor_investitor_grupa_radova', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anex_ugovor_investitor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grupa_radova_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vrsta_radova_id')->nullable()->constrained('vrsta_radovas');
            $table->text('napomena')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('anex_ugovor_investitor_grupa_radova');
    }
};
