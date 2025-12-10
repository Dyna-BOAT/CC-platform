<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('osnovne_vrste_radovas', function (Blueprint $table) {
            $table->id();
            $table->string('naziv');
            $table->timestamps();
        });

        // Default inserti
        DB::table('osnovne_vrste_radovas')->insert([
            ['naziv' => 'Pripremni radovi'],
            ['naziv' => 'Zemljani radovi'],
            ['naziv' => 'Armirano-betonski radovi'],
            ['naziv' => 'Armirački radovi'],
            ['naziv' => 'Tesarski radovi'],
            ['naziv' => 'Zidarski radovi'],
            ['naziv' => 'Termoizolaterski radovi'],
            ['naziv' => 'Čelična konstrukcija'],
            ['naziv' => 'Krovopokrivački radovi'],
            ['naziv' => 'Fasadni sendvič paneli'],
            ['naziv' => 'Limarski radovi'],
            ['naziv' => 'Hidroizolaterski radovi'],
            ['naziv' => 'Bravarski radovi'],
            ['naziv' => 'Industrijska vrata i pretovarna tehnika'],
            ['naziv' => 'Stolarski radovi'],
            ['naziv' => 'Suvomontažni radovi'],
            ['naziv' => 'Podopolagački radovi'],
            ['naziv' => 'Keramičarski radovi'],
            ['naziv' => 'Molersko-farbarski radovi'],
            ['naziv' => 'Razni radovi'],
            ['naziv' => 'Projektna dokumentacija'],
            ['naziv' => 'Montažna konstrukcija'],
            ['naziv' => 'Interna saobraćajnica'],
            ['naziv' => 'Hidrotehničke instalacije'],
            ['naziv' => 'Elektroenergetske instalacije'],
            ['naziv' => 'Telekomunikacione i signalne instalacije'],
            ['naziv' => 'Automatska dojava požara'],
            ['naziv' => 'Termotehničke i gasne instalacije'],
            ['naziv' => 'Sprinkler instalacije'],
            ['naziv' => 'Saobraćajna signalizacija'],
            ['naziv' => 'Spoljno uređenje'],
            ['naziv' => 'Zaštita od požara'],
            ['naziv' => 'Usluge i naknade (voda, struja, obezbeđenje)'],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('osnovne_vrste_radovas');
    }
};
