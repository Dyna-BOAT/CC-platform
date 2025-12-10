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
        Schema::create('ponuda_dokuments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lista_ponuda_id')->constrained('lista_ponudas')->onDelete('cascade');
            $table->string('google_file_id');
            $table->string('filename');
            $table->string('path');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ponuda_dokuments');
    }
};
