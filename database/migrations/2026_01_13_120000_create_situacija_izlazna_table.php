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
        Schema::create('situacija_izlazna', function (Blueprint $table) {
            $table->id();
            $table->string('naziv');
            $table->text('opis')->nullable();
            $table->string('bar')->nullable();
            $table->date('datum')->nullable();
            $table->date('datum_izdavanja')->nullable();
            $table->date('datum_naplate')->nullable();
            $table->string('valuta')->default('RSD');
            $table->decimal('procenat_izvedenih_radova', 5, 2)->nullable();
            $table->decimal('vrednost', 15, 2)->nullable();
            
            $table->foreignId('project_id')->constrained('projects')->onDelete('cascade');
            $table->foreignId('investitor_id')->nullable()->constrained('poslovni_partners')->onDelete('set null');
            $table->foreignId('grupa_radova_id')->nullable()->constrained('grupa_radovas')->onDelete('set null');
            $table->foreignId('vrsta_radova_id')->nullable()->constrained('vrsta_radovas')->onDelete('set null');
            $table->foreignId('pozicija_radova_id')->nullable()->constrained('pozicija_radovas')->onDelete('set null');
            
            $table->string('file_path')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('situacija_izlazna');
    }
};
