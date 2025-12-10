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
        Schema::create('plan_ugovaranjas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->string('user_id');
            $table->string('parent_id');
            $table->string('grupa_radova_id');
            $table->string('vrsta_radova_id')->nullable();
            $table->string('pozicija_radova_id')->nullable();
            $table->string('opis')->nullable();
            $table->string('status')->nullable();
            $table->string('kooperant')->nullable();
            $table->string('vrsta_obracuna')->nullable();
            $table->string('predlog_ugovaranja')->nullable();
            $table->string('vrednost_radova')->nullable();
            $table->text('lista_ponuda')->nullable();
            $table->text('finalno_prihvatanje_ponude')->nullable();
            $table->date('potpisivanje_ugovora')->nullable();
            $table->date('pocetak_ir')->nullable();
            $table->date('krajnji_datum_odobrenje_podizvodjaca')->nullable();
            $table->string('dinamika_placanja')->nullable();
            $table->string('napomene')->nullable();
            $table->string('odobreni_kooperanti')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plan_ugovaranja');
    }
};
