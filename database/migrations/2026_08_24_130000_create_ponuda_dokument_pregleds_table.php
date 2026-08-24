<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ponuda_dokument_pregleds')) {
            return;
        }

        Schema::create('ponuda_dokument_pregleds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ponuda_dokument_id')
                ->constrained('ponuda_dokuments')
                ->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20);
            $table->text('napomena');
            $table->timestamps();

            $table->unique(['ponuda_dokument_id', 'user_id']);
            $table->index(['ponuda_dokument_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ponuda_dokument_pregleds');
    }
};
