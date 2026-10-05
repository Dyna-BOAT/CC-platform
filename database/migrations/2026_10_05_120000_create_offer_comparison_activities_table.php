<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('offer_comparison_activities')) {
            return;
        }

        Schema::create('offer_comparison_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_comparison_id')
                ->constrained('offer_comparisons')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('tender_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->text('comment')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['offer_comparison_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_comparison_activities');
    }
};
