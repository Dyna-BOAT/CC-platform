<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ugovor_gk_kolicinas')) {
            return;
        }

        Schema::create('ugovor_gk_kolicinas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('plan_ugovaranja_id')->nullable()->constrained('plan_ugovaranjas')->nullOnDelete();
            $table->foreignId('ugovor_podizvodjac_id')->constrained('ugovor_podizvodjacs')->cascadeOnDelete();
            $table->string('mesec', 7)->nullable(); // YYYY-MM
            $table->string('sifra', 100)->nullable();
            $table->string('opis', 1000)->nullable();
            $table->string('jedinica', 50)->nullable();
            $table->decimal('kolicina', 18, 4);
            $table->string('izvor', 20)->default('rucno');
            $table->text('napomena')->nullable();
            $table->timestamps();

            $table->index(['ugovor_podizvodjac_id'], 'ugk_ugovor_idx');
            $table->index(['plan_ugovaranja_id'], 'ugk_plan_idx');
            $table->index(['project_id', 'ugovor_podizvodjac_id'], 'ugk_project_ugovor_idx');
            $table->index(['ugovor_podizvodjac_id', 'mesec'], 'ugk_ugovor_mesec_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ugovor_gk_kolicinas');
    }
};
