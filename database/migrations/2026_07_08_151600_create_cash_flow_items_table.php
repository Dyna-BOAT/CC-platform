<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_flow_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_flow_id')->constrained('cash_flows')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('konto', 20);
            $table->text('description');
            $table->decimal('amount', 15, 2);
            $table->date('due_date')->nullable();
            $table->smallInteger('planned_week')->nullable();
            $table->string('status', 20);
            $table->string('source_type', 50)->nullable();
            $table->string('source_id', 100)->nullable();
            $table->timestamps();

            $table->index(['cash_flow_id', 'type']);
            $table->index(['cash_flow_id', 'konto']);
            $table->index(['cash_flow_id', 'status']);
            $table->index(['cash_flow_id', 'due_date']);
            $table->index(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_flow_items');
    }
};
