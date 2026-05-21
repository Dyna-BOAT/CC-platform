<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_nabavka_otpremnicas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_nabavka_id')->constrained('plan_nabavkas')->cascadeOnDelete();
            $table->string('broj_otpremnice')->nullable();
            $table->date('datum_otpremnice')->nullable();
            $table->string('dobavljac')->nullable();
            $table->string('filename')->nullable();
            $table->string('google_file_id')->nullable();
            $table->string('path')->nullable();
            $table->text('napomena')->nullable();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->timestamps();

            $table->index('plan_nabavka_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_nabavka_otpremnicas');
    }
};
