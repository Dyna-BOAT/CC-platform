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
        Schema::create('kontakt_osobas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')
                  ->constrained('poslovni_partners')
                  ->onDelete('cascade');
            $table->string('ime');
            $table->string('prezime');
            $table->string('email')->nullable();
            $table->string('telefon')->nullable();
            $table->string('pozicija')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kontakt_osobas');
    }
};
