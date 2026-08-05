<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Prethodni pokušaj može ostaviti tabelu bez FK (MySQL ime constraint-a > 64).
        if (Schema::hasTable('ugovor_investitor_rekapitulacija_stavkas')) {
            Schema::drop('ugovor_investitor_rekapitulacija_stavkas');
        }

        Schema::create('ugovor_investitor_rekapitulacija_stavkas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ugovor_investitor_id');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('naziv', 500);
            $table->decimal('iznos', 18, 2)->nullable();
            $table->decimal('procenat', 8, 2)->nullable();
            $table->timestamps();

            $table->foreign('ugovor_investitor_id', 'uir_stavke_ugovor_fk')
                ->references('id')
                ->on('ugovor_investitors')
                ->cascadeOnDelete();

            $table->index(['ugovor_investitor_id', 'sort_order'], 'uir_stavke_ugovor_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ugovor_investitor_rekapitulacija_stavkas');
    }
};
