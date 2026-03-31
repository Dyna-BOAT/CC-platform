<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::create('podugovaranja_dinamika', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('dinamika_stavka_id');
            $table->timestamps();

            // indexes for faster lookups
            $table->index('document_id');
            $table->index('dinamika_stavka_id');

            // foreign keys if referenced tables exist
            if (Schema::hasTable('ugovor_podizvodjacs')) {
                $table->foreign('document_id')->references('id')->on('ugovor_podizvodjacs')->onDelete('cascade');
            }
            if (Schema::hasTable('dinamika_izvodjenjas')) {
                $table->foreign('dinamika_stavka_id')->references('id')->on('dinamika_izvodjenjas')->onDelete('cascade');
            }
        });
    }

    public function down()
    {
        Schema::dropIfExists('podugovaranja_dinamika');
    }
};
