<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('situacija_izlazna_rekapitulacija_stavkas')) {
            return;
        }

        Schema::create('situacija_izlazna_rekapitulacija_stavkas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('situacija_izlazna_id');
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('naziv', 500);
            $table->decimal('iznos', 18, 4)->default(0);
            $table->timestamps();

            $table->foreign('situacija_izlazna_id')
                ->references('id')
                ->on('situacija_izlazna')
                ->cascadeOnDelete();

            $table->index(['situacija_izlazna_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('situacija_izlazna_rekapitulacija_stavkas');
    }
};
