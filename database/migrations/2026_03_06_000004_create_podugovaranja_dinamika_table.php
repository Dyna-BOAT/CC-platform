<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::create('podugovaranja_dinamika', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 20)->default('ugovor');
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('dinamika_stavka_id');
            $table->timestamps();

            // indexes for faster lookups
            $table->index('document_id');
            $table->index('dinamika_stavka_id');
            $table->index(['document_type', 'document_id']);

            // document_id points at ugovor or anex, so it stays without a foreign key.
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
