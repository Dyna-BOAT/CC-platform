<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dinamika_stavka_changes')) {
            return;
        }

        Schema::create('dinamika_stavka_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dinamika_izvodjenja_id')
                ->constrained('dinamika_izvodjenjas')
                ->cascadeOnDelete();
            $table->foreignId('project_id')
                ->constrained('projects')
                ->cascadeOnDelete();
            $table->unsignedInteger('verzija_br')->nullable();
            $table->string('action', 40);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('changes');
            $table->json('snapshot')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
            $table->index(['dinamika_izvodjenja_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dinamika_stavka_changes');
    }
};
