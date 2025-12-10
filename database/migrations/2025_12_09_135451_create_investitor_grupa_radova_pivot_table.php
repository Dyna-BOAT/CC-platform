<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ugovor_investitor_grupa_radova', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ugovor_investitor_id')->constrained('ugovor_investitors')->onDelete('cascade');
            $table->foreignId('grupa_radova_id')->constrained('grupa_radovas')->onDelete('cascade');
            $table->date('pocetak_radova')->nullable();
            $table->text('avans')->nullable(); // dodatni opis plaćanja / avans
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ugovor_investitor_grupa_radova');
    }
};
