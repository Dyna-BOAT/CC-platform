<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ponuda_investitoru_dinamika')) {
            return;
        }

        Schema::create('ponuda_investitoru_dinamika', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ponuda_investitoru_id')
                ->constrained('ponude_investitoru')
                ->cascadeOnDelete();
            $table->foreignId('dinamika_izvodjenja_id')
                ->constrained('dinamika_izvodjenjas')
                ->cascadeOnDelete();
            $table->timestamps();

            $table->unique(
                ['ponuda_investitoru_id', 'dinamika_izvodjenja_id'],
                'ponuda_inv_dinamika_unique'
            );
            $table->index('dinamika_izvodjenja_id', 'ponuda_inv_dinamika_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ponuda_investitoru_dinamika');
    }
};
