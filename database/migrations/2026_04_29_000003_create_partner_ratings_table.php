<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('partner_ratings')) return;

        Schema::create('partner_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('poslovni_partners')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('stars'); // 1-5
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->unique(['partner_id', 'user_id']);
            $table->index(['partner_id', 'stars']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_ratings');
    }
};

