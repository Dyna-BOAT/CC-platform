<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tender_ponudas', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();

            $table->decimal('vrednost', 15, 2)->nullable();
            $table->date('pocetak_radova')->nullable();
            $table->date('datum_predavanja')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_ponudas');
    }
};
