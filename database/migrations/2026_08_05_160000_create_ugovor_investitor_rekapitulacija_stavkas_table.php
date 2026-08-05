<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ugovor_investitor_rekapitulacija_stavkas')) {
            return;
        }

        Schema::create('ugovor_investitor_rekapitulacija_stavkas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ugovor_investitor_id')
                ->constrained('ugovor_investitors')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('naziv', 500);
            $table->decimal('iznos', 18, 2)->nullable();
            $table->decimal('procenat', 8, 2)->nullable();
            $table->timestamps();

            $table->index(['ugovor_investitor_id', 'sort_order'], 'uir_stavke_ugovor_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ugovor_investitor_rekapitulacija_stavkas');
    }
};
