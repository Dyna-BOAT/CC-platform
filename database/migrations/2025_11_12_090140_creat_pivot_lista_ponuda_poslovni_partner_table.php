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
        Schema::create('lista_ponuda_poslovni_partner', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lista_ponuda_id')
                  ->constrained('lista_ponudas')
                  ->cascadeOnDelete();
            $table->foreignId('poslovni_partner_id')
                  ->constrained('poslovni_partners')
                  ->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['lista_ponuda_id', 'poslovni_partner_id'], 'ponuda_partner_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lista_ponuda_poslovni_partner');
    }
};
