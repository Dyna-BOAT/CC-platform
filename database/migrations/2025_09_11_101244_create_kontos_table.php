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
        Schema::create('kontos', function (Blueprint $table) {
            $table->id()->autoIncrement();
            $table->integer('broj_konta');
            $table->string('naziv_konta');
            $table->string('nalog')->nullable();
            $table->string('skraceni_naziv')->nullable();
            $table->string('dokument')->nullable();
            $table->date('datum_naloga')->nullable();
            $table->date('datum_promene')->nullable();
            $table->date('rok_placanja')->nullable();
            $table->date('datum_nastanka_dpo')->nullable();
            $table->text('opis')->nullable();
            $table->string('poslovni_partner')->nullable();
            $table->string('org_jedinice')->nullable();
            $table->string('projekat')->nullable();
            $table->decimal('duguje', 15, 2)->nullable();
            $table->decimal('potrazuje', 15, 2)->nullable();
            $table->decimal('saldo', 15, 2)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kontos');
    }
};
