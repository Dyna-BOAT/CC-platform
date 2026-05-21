<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('situacija_ulazna')) {
            return;
        }

        Schema::create('situacija_ulazna', function (Blueprint $table) {
            $table->id();
            $table->string('tip', 50)->nullable()->index();
            $table->string('naziv');
            $table->string('broj_projekta')->nullable();
            $table->text('opis')->nullable();
            $table->string('bar')->nullable();
            $table->date('datum')->nullable();
            $table->date('datum_izdavanja')->nullable();
            $table->date('datum_naplate')->nullable();
            $table->string('valuta', 10)->default('RSD');
            $table->decimal('procenat_izvedenih_radova', 5, 2)->nullable();
            $table->decimal('vrednost', 15, 2)->nullable();

            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('kooperant_id')->nullable()->constrained('poslovni_partners')->nullOnDelete();
            $table->unsignedBigInteger('ugovor_podizvodjac_id')->nullable()->index();
            $table->foreignId('grupa_radova_id')->nullable()->constrained('grupa_radovas')->nullOnDelete();
            $table->foreignId('vrsta_radova_id')->nullable()->constrained('vrsta_radovas')->nullOnDelete();
            $table->foreignId('pozicija_radova_id')->nullable()->constrained('pozicija_radovas')->nullOnDelete();

            $table->string('file_path')->nullable();
            $table->timestamps();
        });

        if (Schema::hasTable('ugovor_podizvodjacs')) {
            Schema::table('situacija_ulazna', function (Blueprint $table) {
                $table->foreign('ugovor_podizvodjac_id')
                    ->references('id')
                    ->on('ugovor_podizvodjacs')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('situacija_ulazna');
    }
};
