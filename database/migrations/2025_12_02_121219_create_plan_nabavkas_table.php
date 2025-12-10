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
        Schema::create('plan_nabavkas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();

            $table->integer('pozicija_predmera')->nullable();
            $table->string('naziv_materijala')->nullable();
            $table->text('opis_materijala')->nullable();
            $table->string('jedinica_mere')->nullable();
            $table->decimal('proverene_kolicine', 15, 2)->nullable();
            $table->foreignId('poslovni_partner_id')->nullable();

            $table->text('proizvodjac')->nullable();
            $table->text('poreklo')->nullable();

            $table->decimal('poruceno', 15, 2)->nullable();
            $table->decimal('planirano', 15, 2)->nullable();
            $table->string('status')->nullable();
            $table->boolean('aktuelno')->default(true);

            $table->date('datum_izrade')->nullable();
            $table->string('paritet')->nullable();
            $table->integer('prevoz_robe')->nullable();
            $table->string('isporuka_gradiliste')->nullable();

            $table->decimal('jedinica_cena', 15, 2)->nullable();
            $table->boolean('bez_pdv')->default(false);
            $table->string('valuta')->nullable();
            $table->text('uslovi_placanja')->nullable();
            $table->decimal('placeno', 15, 2)->nullable();
            $table->date('datum_dospeca')->nullable();
            $table->decimal('ostalo_za_uplatu', 15, 2)->nullable();

            $table->timestamps();

            $table->index(['project_id', 'tender_id']);
            $table->index(['status', 'aktuelno']);
            $table->index('naziv_materijala');
            $table->index('poslovni_partner_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plan_nabavkas');
    }
};
