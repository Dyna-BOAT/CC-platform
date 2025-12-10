<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('garantni_roks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ugovor_investitor_id')->constrained()->cascadeOnDelete();

            $table->string('tip_radova')->nullable(); // npr. građevinski radovi, oprema VIK/EL, HVAC
            $table->integer('trajanje_godine')->nullable(); // trajanje garancije u godinama
            $table->text('opis')->nullable(); // dodatni detalji garancije
            $table->date('datum_pocetka')->nullable(); // datum početka garancije
            $table->date('datum_isteka')->nullable(); // datum isteka garancije
            $table->boolean('aktivan')->default(true); // da li je garancija još važeća

            $table->timestamps();

            // Indeksi za bržu pretragu
            $table->index('ugovor_investitor_id');
            $table->index('tip_radova');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('garantni_roks');
    }
};
