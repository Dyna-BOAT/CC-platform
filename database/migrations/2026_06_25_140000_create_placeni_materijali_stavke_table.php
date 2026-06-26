<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('placeni_materijali_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->string('source_filename')->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('placeni_materijali_stavke', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->nullable()->constrained('placeni_materijali_imports')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();

            $table->string('sifra_artikla', 100)->nullable()->index();
            $table->string('naziv_artikla', 500)->nullable();
            $table->decimal('kolicina', 18, 4)->nullable();
            $table->string('jedinica_mere', 30)->nullable();

            $table->string('sifra_partnera', 50)->nullable()->index();
            $table->string('naziv_partnera', 255)->nullable();

            $table->string('broj_dokumenta', 60)->nullable()->index();
            $table->date('rok_placanja')->nullable();
            $table->date('datum_izdavanja')->nullable();
            $table->date('datum_prometa')->nullable();

            $table->decimal('iznos_bez_pdv', 18, 2)->nullable();
            $table->decimal('iznos_sa_pdv', 18, 2)->nullable();

            $table->timestamps();

            $table->index(['project_id', 'sifra_artikla']);
            $table->index(['project_id', 'broj_dokumenta']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('placeni_materijali_stavke');
        Schema::dropIfExists('placeni_materijali_imports');
    }
};
