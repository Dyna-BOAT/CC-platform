<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('partner_kategorije_radova')) {
            return;
        }

        Schema::create('partner_kategorije_radova', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('poslovni_partners')->cascadeOnDelete();
            $table->foreignId('grupa_radova_id')->nullable()->constrained('grupa_radovas')->nullOnDelete();
            $table->foreignId('vrsta_radova_id')->nullable()->constrained('vrsta_radovas')->nullOnDelete();
            $table->foreignId('pozicija_radova_id')->nullable()->constrained('pozicija_radovas')->nullOnDelete();
            $table->foreignId('podpozicija_radova_id')->nullable()->constrained('podpozicija_radovas')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['partner_id', 'grupa_radova_id', 'vrsta_radova_id', 'pozicija_radova_id', 'podpozicija_radova_id'],
                'partner_kategorije_radova_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_kategorije_radova');
    }
};
