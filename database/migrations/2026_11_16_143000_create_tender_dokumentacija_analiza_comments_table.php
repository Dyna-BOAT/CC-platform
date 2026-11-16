<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tender_dokumentacija_analiza_comments')) {
            return;
        }

        Schema::create('tender_dokumentacija_analiza_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('analiza_id')
                ->constrained('tender_dokumentacija_analizas')
                ->cascadeOnDelete();
            $table->string('source_path', 1000);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_dokumentacija_analiza_comments');
    }
};
