<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::create('ugovor_podizvodjac_aneksi', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ugovor_podizvodjac_id')->nullable();
            $table->string('original_name')->nullable();
            $table->string('path')->nullable();
            $table->string('storage_disk')->default('public');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            $table->foreign('ugovor_podizvodjac_id')->references('id')->on('ugovor_podizvodjacs')->onDelete('cascade');
        });
    }

    public function down()
    {
        Schema::dropIfExists('ugovor_podizvodjac_aneksi');
    }
};
