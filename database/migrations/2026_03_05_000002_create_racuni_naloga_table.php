<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('racuni_naloga', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('nalog_id')->index();
            $table->string('broj_racuna')->nullable();
            $table->date('datum_racuna')->nullable();
            $table->decimal('iznos', 15, 2)->nullable();
            $table->string('dobavljac')->nullable();
            $table->string('attachment')->nullable();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->timestamps();

            if (Schema::hasTable('nalogs')) {
                $table->foreign('nalog_id')->references('id')->on('nalogs')->onDelete('cascade');
            }
        });
    }

    public function down()
    {
        Schema::dropIfExists('racuni_naloga');
    }
};
