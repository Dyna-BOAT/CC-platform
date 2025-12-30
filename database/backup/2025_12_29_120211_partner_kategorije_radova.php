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
        Schema::create('partner_kategorije_radova', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('poslovni_partner_id')->onDelete('cascade');
            $table->foreignId('grupa_radova_id')->nullable()->constrained('grupa_radova')->onDelete('cascade');
            $table->foreignId('vrsta_radova_id')->nullable()->constrained('vrsta_radova')->onDelete('cascade');
            $table->foreignId('pozicija_radova_id')->nullable()->constrained('pozicija_radova')->onDelete('cascade');
            $table->foreignId('podpozicija_radova_id')->nullable()->constrained('podpozicija_radova')->onDelete('cascade');
            $table->timestamps();
            $table->unique(['partner_id', 'grupa_radova_id', 'vrsta_radova_id', 'pozicija_radova_id', 'podpozicija_radova_id'], 'partner_kategorije_radova_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
