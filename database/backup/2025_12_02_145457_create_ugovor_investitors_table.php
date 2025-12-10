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
        Schema::create('ugovor_investitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->foreignId('poslovni_partner_id')->nullable()->constrained('poslovni_partners')->nullOnDelete();

            $table->string('grupa_radova')->nullable();
            $table->string('vrsta_radova')->nullable();
            $table->date('pocetak_radova')->nullable();
            $table->decimal('vrednost_ugovora', 15, 2)->nullable();
            $table->text('predmet_ugovora')->nullable();
            $table->text('uslovi_placanja')->nullable();

            // Polja za kasnije komentarisane vrednosti
            $table->string('vrsta_projekta')->nullable(); // Build, Build & Design, Design...
            $table->string('vrsta_objekta')->nullable();  // iz tendera
            $table->text('obaveza_izvodjaca')->nullable();
            $table->text('obaveza_investitora')->nullable();
            $table->text('penali_premije')->nullable(); // detalji, jedinice
            $table->foreignId('garantni_rok_id')->nullable()->constrained('garantni_roks')->nullOnDelete();
            $table->text('menice')->nullable(); // avans i snag lista
            $table->text('naknadni_radovi')->nullable();
            $table->text('produzenja_roka')->nullable();
            $table->string('mesto_izvrsenja')->nullable();
            $table->text('primopredaja')->nullable(); // check lista
            $table->text('resavanje_sporova')->nullable();
            $table->text('raskid_ugovora')->nullable();
            $table->text('poverljivost')->nullable();
            $table->text('izmene_dopune')->nullable();
            $table->text('prelazne_odredbe')->nullable();
            $table->text('zavrsne_odredbe')->nullable();
            $table->timestamps();
            
            $table->index(['project_id', 'tender_id']);
            $table->index('poslovni_partner_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ugovor_investitors');
    }
};
