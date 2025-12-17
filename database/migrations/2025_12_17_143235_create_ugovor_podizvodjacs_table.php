<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('ugovor_podizvodjacs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_ugovaranja_id')->constrained()->onDelete('cascade');
            $table->foreignId('poslovni_partner_id')->constrained('poslovni_partneri')->onDelete('cascade');
            $table->string('google_file_id')->nullable();
            $table->decimal('vrednost', 15, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void {
        Schema::dropIfExists('ugovor_podizvodjacs');
    }
};
