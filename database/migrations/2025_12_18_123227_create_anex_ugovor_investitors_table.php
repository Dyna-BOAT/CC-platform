<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anex_ugovor_investitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('poslovni_partner_id')->constrained()->cascadeOnDelete();
            $table->decimal('vrednost_ugovora', 15, 2)->nullable();
            $table->text('predmet_ugovora')->nullable();
            $table->text('uslovi_placanja')->nullable();
            $table->date('pocetak')->nullable();
            $table->date('kraj')->nullable();
            $table->string('valuta_placanja', 10)->nullable();
            $table->string('ugovor_dokument_id')->nullable(); // google file ID
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anex_ugovor_investitors');
    }
};
