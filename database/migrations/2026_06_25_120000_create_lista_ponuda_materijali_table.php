<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lista_ponuda_materijali')) {
            return;
        }

        Schema::create('lista_ponuda_materijali', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lista_ponuda_id')->constrained('lista_ponudas')->cascadeOnDelete();
            $table->string('naziv', 500);
            $table->foreignId('plan_nabavka_id')->nullable()->constrained('plan_nabavkas')->nullOnDelete();
            $table->timestamps();

            $table->index('naziv');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lista_ponuda_materijali');
    }
};
