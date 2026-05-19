<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('project_folders')) {
            return;
        }

        Schema::create('project_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->onDelete('cascade');
            $table->foreignId('structure_folder_id')->constrained('structure_folders')->onDelete('cascade');
            $table->string('folder_name')->nullable();
            $table->string('google_folder_id')->nullable();
            $table->timestamps();
        });

        // Opcionalno: sredujemo default strukturu odmah
        // DB::table('project_folders')->insert([
        //     ['name' => 'Snag liste'],
        //     ['name' => '800 Opšta dokumentacija'],
        //     ['name' => '900 Tehnički prijem'],
        //     ['name' => '200 Projektovanje'],
        //     ['name' => '500 Planiranje'],
        //     ['name' => '300 Izvođenje'],
        //     ['name' => '100 Komunikacija'],
        //     ['name' => 'Foto dokumentacija'],
        //     ['name' => '000 Administracija'],
        //     ['name' => '700 Izveštavanje'],
        //     ['name' => '600 BZnR'],
        //     ['name' => '400 Izmene'],
        // ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('project_folders');
    }
};
