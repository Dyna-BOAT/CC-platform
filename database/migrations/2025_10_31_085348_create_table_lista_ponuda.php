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
        if (!Schema::hasTable('lista_ponudas')) {
            Schema::create('lista_ponudas', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('plan_ugovaranja_id');
                $table->unsignedBigInteger('poslovni_partner_id');
                $table->string('naziv_ponudjaca')->nullable();
                $table->string('datum_slanja_ponude')->nullable();
                $table->string('ponuda_odbijena')->nullable();
                $table->string('razlog_odbijanja')->nullable();
                $table->string('vrednost_radova')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('table_lista_ponuda');
    }
};
