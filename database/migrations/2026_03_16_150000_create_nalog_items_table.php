<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nalog_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('nalog_id')->index();
            $table->unsignedInteger('rb')->nullable(); // redni broj u nalogu
            $table->string('naziv')->nullable();
            $table->string('jedinica')->nullable();
            $table->string('kolicina')->nullable();
            $table->string('napomena')->nullable();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->timestamps();

            $table->foreign('nalog_id')->references('id')->on('nalogs')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nalog_items');
    }
};

