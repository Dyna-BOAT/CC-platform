<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_mesecna_pracenjas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->onDelete('cascade');
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month'); // 1-12

            // 2) MESEČNO PRAĆENJE
            $table->text('tim_struktura')->nullable();

            // 2.A Korektivne mere (mesečni snapshot / dopuna)
            $table->date('datum_pocetka_radova')->nullable();
            $table->text('medjurokovi')->nullable();
            $table->integer('kasnjenje_dana')->nullable();
            $table->text('kriticne_pozicije')->nullable();
            $table->text('plan_realizacija_i_troskova')->nullable();
            $table->text('cash_flow_planirana')->nullable();
            $table->text('cash_flow_ostvarena')->nullable();

            // 2.B Poboljšanje dinamike
            $table->text('b_dinamika_korekcija_tehnologije')->nullable();
            $table->text('b_dinamika_izmena_materijalizacije')->nullable();
            $table->text('b_dinamika_broj_izvrsilaca_pozicija')->nullable();
            $table->integer('b_dinamika_broj_izvrsilaca')->nullable();

            // 2.C Poboljšanje poslovnog rezultata
            $table->text('c_poslovni_korekcija_tehnologije')->nullable();
            $table->text('c_poslovni_izmena_materijalizacije')->nullable();
            $table->text('c_poslovni_prevremeno_ugovaranje')->nullable();

            // 2.D Stanje radova (period)
            $table->date('period_od')->nullable();
            $table->date('period_do')->nullable();
            $table->text('d_bzo_pracenje')->nullable();
            $table->text('d_kvalitet_vrsta_broj_smernice')->nullable();
            $table->text('d_dinamika_status_kriticne')->nullable();

            // 2.E Projektna dokumentacija (RFI/RFC) - biće lista kasnije, ovde samo napomena/placeholder
            $table->text('e_note')->nullable();

            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'year', 'month']);
            $table->index(['project_id', 'year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_mesecna_pracenjas');
    }
};

