<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lista_ponuda_grupe_radova', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lista_ponuda_id')->constrained('lista_ponudas')->onDelete('cascade');
            $table->foreignId('grupa_radova_id')->constrained('grupa_radovas')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lista_ponuda_grupe_radova');
    }
};

