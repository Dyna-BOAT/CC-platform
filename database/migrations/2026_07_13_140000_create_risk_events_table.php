<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->index();
            $table->string('risk_type', 64)->index(); // delay|financial|organizational|contractual|quality|safety|other
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('probability')->nullable(); // 1-5
            $table->unsignedTinyInteger('impact')->nullable(); // 1-5
            $table->string('status', 32)->default('open')->index(); // open|mitigating|closed|accepted
            $table->string('source', 64)->nullable(); // dinamika|mail|ugovor|zapisnik|agent|manual
            $table->string('source_ref')->nullable(); // e.g. dinamika:123
            $table->text('recommended_action')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('detected_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_events');
    }
};
