<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('nalog_otpremnicas', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('nalog_id')->index();
            $table->string('broj_otpremnice')->nullable();
            $table->date('datum_otpremnice')->nullable();
            $table->string('dobavljac')->nullable();
            $table->string('filename')->nullable();
            $table->string('google_file_id')->nullable();
            $table->string('path')->nullable();
            $table->text('napomena')->nullable();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->timestamps();

            $table->foreign('nalog_id')->references('id')->on('nalogs')->onDelete('cascade');
        });
    }

    public function down()
    {
        Schema::dropIfExists('nalog_otpremnicas');
    }
};
