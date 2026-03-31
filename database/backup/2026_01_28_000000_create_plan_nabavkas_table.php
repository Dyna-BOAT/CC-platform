<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Drops existing table if exists and creates a fresh one.
     * All non-ID/non-date columns are varchar per request.
     * Only `project_id` and `pozicija` are required (not null).
     *
     * @return void
     */
    public function up()
    {
        Schema::dropIfExists('plan_nabavkas');

        Schema::create('plan_nabavkas', function (Blueprint $table) {
            $table->bigIncrements('id');

            // required
            $table->unsignedBigInteger('project_id');
            $table->string('pozicija');

            // optional ids
            $table->unsignedBigInteger('tender_id')->nullable();
            $table->unsignedBigInteger('poslovni_partner_id')->nullable();

            // varchar fields (most values as varchar per request)
            $table->string('grupa_radova')->nullable();
            $table->string('br_predmera')->nullable();
            $table->string('naziv_materijala')->nullable();
            $table->string('opis_materijala')->nullable();
            $table->string('napomena')->nullable();
            $table->string('jedinica_mere')->nullable();
            $table->string('kolicina')->nullable();
            $table->string('proverene_kolicine')->nullable();
            $table->string('poruceno')->nullable();
            $table->string('planirano')->nullable();
            $table->string('status')->nullable();
            $table->string('paritet')->nullable();
            $table->string('prevoz_robe')->nullable();
            $table->string('isporuka_gradiliste')->nullable();
            $table->string('jedinica_cena')->nullable();
            $table->string('bez_pdv')->nullable();
            $table->string('valuta')->nullable();
            $table->string('uslovi_placanja')->nullable();
            $table->string('placeno')->nullable();
            $table->string('ostalo_za_uplatu')->nullable();

            // dates
            $table->date('datum_izrade')->nullable();
            $table->date('datum_ugovaranja')->nullable();
            $table->date('datum_dospeca')->nullable();
            $table->date('datum_isporuke')->nullable();

            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('plan_nabavkas');
    }
};
