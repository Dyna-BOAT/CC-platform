<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('nalogs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('nalog')->unique();
            $table->date('datum_naloga')->nullable();
            $table->unsignedBigInteger('projekat')->nullable()->index();
            $table->string('dokument')->nullable();
            $table->string('naziv_konta')->nullable();
            $table->text('opis')->nullable(); // JSON-encoded items or human description
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->timestamps();

            // optional foreign keys if projects/users tables exist
            if (Schema::hasTable('projects')) {
                $table->foreign('projekat')->references('id')->on('projects')->onDelete('set null');
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('nalogs');
    }
};
