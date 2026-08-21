<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ugovor_gk_kolicina_realizacijas')) {
            return;
        }

        Schema::create('ugovor_gk_kolicina_realizacijas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ugovor_gk_kolicina_id')
                ->constrained('ugovor_gk_kolicinas')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('situacija_ulazna_id');
            $table->decimal('kolicina', 18, 4);
            $table->timestamps();

            $table->unique(['ugovor_gk_kolicina_id', 'situacija_ulazna_id'], 'ugkr_gk_sit_unique');
            $table->index('situacija_ulazna_id', 'ugkr_sit_idx');
        });

        if (Schema::hasTable('situacija_ulazna')) {
            Schema::table('ugovor_gk_kolicina_realizacijas', function (Blueprint $table) {
                $table->foreign('situacija_ulazna_id', 'ugkr_sit_fk')
                    ->references('id')
                    ->on('situacija_ulazna')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ugovor_gk_kolicina_realizacijas');
    }
};
