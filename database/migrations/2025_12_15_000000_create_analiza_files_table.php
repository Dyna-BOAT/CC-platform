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
        Schema::create('analiza_files', function (Blueprint $table) {
            $table->id();
            $table->string('filename');
            $table->string('google_file_id');
            $table->unsignedBigInteger('tender_id');
            $table->unsignedBigInteger('grupa_radova_id')->nullable();
            $table->timestamps();

            $table->foreign('tender_id')->references('id')->on('tenders');
            $table->foreign('grupa_radova_id')->references('id')->on('grupa_radovas');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analiza_files');
    }
};