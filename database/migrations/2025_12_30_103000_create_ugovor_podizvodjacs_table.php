<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ugovor_podizvodjacs')) {
            return;
        }

        Schema::create('ugovor_podizvodjacs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_ugovaranja_id')->constrained('plan_ugovaranjas')->cascadeOnDelete();
            $table->unsignedBigInteger('odobrena_ponuda_file_id')->nullable();
            $table->foreignId('poslovni_partner_id')->nullable()->constrained('poslovni_partners')->nullOnDelete();
            $table->string('google_file_id')->nullable();
            $table->decimal('vrednost', 15, 2)->nullable();
            $table->string('valuta', 10)->nullable();
            $table->text('uslovi_placanja')->nullable();
            $table->boolean('bznr')->nullable();
            $table->boolean('otpad')->nullable();
            $table->boolean('bankarska_garancija')->nullable();
            $table->boolean('menica')->nullable();
            $table->boolean('avans')->nullable();
            $table->decimal('avans_iznos', 18, 2)->nullable();
            $table->date('pocetak')->nullable();
            $table->date('kraj')->nullable();
            $table->boolean('dobro_izvrsenje_posla')->nullable();
            $table->boolean('garancija_garantni_rok')->nullable();
            $table->boolean('depozit')->nullable();
            $table->text('napomene')->nullable();
            $table->timestamps();

            $table->index(['plan_ugovaranja_id', 'poslovni_partner_id']);
        });

        if (
            Schema::hasTable('plan_ugovaranja_files')
            && Schema::hasColumn('ugovor_podizvodjacs', 'odobrena_ponuda_file_id')
        ) {
            try {
                Schema::table('ugovor_podizvodjacs', function (Blueprint $table) {
                    $table->foreign('odobrena_ponuda_file_id')
                        ->references('id')
                        ->on('plan_ugovaranja_files')
                        ->nullOnDelete();
                });
            } catch (\Throwable) {
                // FK već postoji
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ugovor_podizvodjacs');
    }
};
