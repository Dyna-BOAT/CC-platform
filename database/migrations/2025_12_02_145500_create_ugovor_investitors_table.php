<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ugovor_investitors')) {
            return;
        }

        Schema::create('ugovor_investitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->foreignId('poslovni_partner_id')->nullable()->constrained('poslovni_partners')->nullOnDelete();

            $table->string('grupa_radova')->nullable();
            $table->string('vrsta_radova')->nullable();
            $table->date('pocetak_radova')->nullable();
            $table->decimal('vrednost_ugovora', 15, 2)->nullable();
            $table->text('predmet_ugovora')->nullable();
            $table->text('uslovi_placanja')->nullable();
            $table->text('obaveza_izvodjaca')->nullable();
            $table->text('obaveza_investitora')->nullable();
            $table->string('garantni_rok')->nullable();
            $table->text('primopredaja')->nullable();
            $table->text('raskid_ugovora')->nullable();
            $table->text('resavanje_sporova')->nullable();
            $table->text('izmene_dopune')->nullable();
            $table->text('prelazne_odredbe')->nullable();
            $table->text('zavrsne_odredbe')->nullable();
            $table->dateTime('pocetak')->nullable();
            $table->dateTime('kraj')->nullable();
            $table->string('valuta', 10)->nullable();
            $table->string('valuta_placanja', 10)->nullable();
            $table->unsignedInteger('avans')->nullable();
            $table->string('ugovor_dokument_google_file_id')->nullable();
            $table->boolean('bznr')->default(false);
            $table->boolean('otpad')->default(false);
            $table->boolean('bankarska_garancija')->default(false);
            $table->boolean('menica')->default(false);
            $table->boolean('garancija_avans')->default(false);
            $table->boolean('garancija_dobro_izvrsenje_posla')->default(false);
            $table->boolean('garancija_garantni_rok')->default(false);
            $table->boolean('garancija_depozit')->default(false);
            $table->timestamps();

            $table->index(['project_id', 'tender_id']);
            $table->index('poslovni_partner_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ugovor_investitors');
    }
};
