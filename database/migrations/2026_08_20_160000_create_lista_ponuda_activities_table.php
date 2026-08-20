<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lista_ponuda_activities')) {
            return;
        }

        Schema::create('lista_ponuda_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lista_ponuda_id')
                ->constrained('lista_ponudas')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('ponuda_dokument_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('tender_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->text('comment')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['lista_ponuda_id', 'created_at']);
            $table->index(['action', 'created_at']);
            $table->index('ponuda_dokument_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lista_ponuda_activities');
    }
};
