<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_nabavka_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_nabavka_id')->constrained('plan_nabavkas')->cascadeOnDelete();
            $table->decimal('amount', 15, 2)->nullable(false);
            $table->string('currency')->nullable()->default('RSD');
            $table->date('paid_at')->nullable();
            $table->string('method')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('poslovni_partner_id')->nullable()->constrained('poslovni_partners')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_nabavka_payments');
    }
};
