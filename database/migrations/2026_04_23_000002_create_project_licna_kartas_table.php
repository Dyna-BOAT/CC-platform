<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_licna_kartas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained('projects')->onDelete('cascade');

            // Projektna dokumentacija – ugovorna
            $table->text('pd_stadijum_i_datumi')->nullable();
            $table->text('pd_status_pzi')->nullable();
            $table->text('pd_razrada_projekta')->nullable();

            // Odobrenja / dozvole
            $table->text('odobrenja_gradjevinska_dozvola')->nullable();

            // TEP 0
            $table->text('tep0_osnovni_parametri')->nullable();
            $table->text('tep0_ocekivani_prihod')->nullable();
            $table->text('tep0_ocekivani_trosak')->nullable();
            $table->text('tep0_planirani_pokazatelji')->nullable();
            $table->text('tep0_opsti_trosak_gradilista')->nullable(); // npr. "% od ugovorene vrednosti"

            // Korektivne mere
            $table->text('kor_dinamika_i_rokovi')->nullable();
            $table->text('kor_rizici_i_korektivne')->nullable();
            $table->text('kor_plan_realizacija_i_troskova')->nullable();
            $table->text('kor_cash_flow')->nullable();
            $table->text('kor_medjurokovi')->nullable(); // slobodan unos (fasada/instalacije/zanatski)

            // Elementi poboljšanja rezultata
            $table->text('elem_korekcija_tehnologije')->nullable();
            $table->text('elem_izmena_materijalizacije')->nullable();

            // Stanje radova
            $table->text('stanje_bzo')->nullable();
            $table->text('stanje_kontrola_kvaliteta')->nullable();
            $table->text('stanje_dinamika_planirano_izvrseno')->nullable();

            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_licna_kartas');
    }
};

