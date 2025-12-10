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
        Schema::create('tenders', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('zavodni_broj')->nullable();
            $table->string('investitor');
            $table->string('projektant');
            $table->string('drzava')->nullable();
            $table->string('grad')->nullable();
            $table->string('adresa')->nullable();
            $table->string('tim_za_pripremu_dokumentacije')->nullable();
            $table->string('tim_za_pripremu_ponuda')->nullable();
            $table->string('nacin_tenderisanja')->nullable();
            $table->string('nacin_obracuna')->nullable();
            $table->string('priprema_dokumentacije')->nullable();
            $table->string('priprema_ponudu')->nullable();
            $table->string('napomena')->nullable();
            $table->string('ten_dok_folder_ID')->nullable();
            $table->string('google_client_id')->nullable();
            $table->string('google_client_secret')->nullable();
            $table->string('google_refresh_token')->nullable();
            $table->string('google_folder_id')->nullable();
            $table->string('vrsta_projekta')->nullable();
            $table->timestamp('rok_za_predaju');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenders');
    }
};
