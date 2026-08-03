<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tender_dokumentacija_analizas')) {
            Schema::create('tender_dokumentacija_analizas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tender_id')->constrained('tenders')->cascadeOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 32)->default('draft'); // draft|queued|processing|done|error
                $table->json('selected_sources')->nullable(); // [{path, name, sheets?}]
                $table->text('error_message')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();

                $table->index(['tender_id', 'status'], 'tda_tender_status_idx');
            });
        }

        if (! Schema::hasTable('tender_dokumentacija_analiza_findings')) {
            Schema::create('tender_dokumentacija_analiza_findings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('analiza_id')->constrained('tender_dokumentacija_analizas')->cascadeOnDelete();
                $table->string('severity', 16)->default('medium'); // low|medium|high
                $table->string('category', 64)->nullable();
                $table->string('title');
                $table->text('reason')->nullable();
                $table->text('source_quote')->nullable();
                $table->text('suggestion')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['analiza_id', 'severity'], 'tdaf_analiza_sev_idx');
            });
        }

        if (! Schema::hasTable('tender_dokumentacija_analiza_checklist_items')) {
            Schema::create('tender_dokumentacija_analiza_checklist_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('analiza_id')->constrained('tender_dokumentacija_analizas')->cascadeOnDelete();
                $table->string('code', 64)->nullable();
                $table->string('label');
                $table->boolean('is_checked')->default(false);
                $table->boolean('is_ai_suggested')->default(false);
                $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('checked_at')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['analiza_id', 'is_checked'], 'tdaci_analiza_checked_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_dokumentacija_analiza_checklist_items');
        Schema::dropIfExists('tender_dokumentacija_analiza_findings');
        Schema::dropIfExists('tender_dokumentacija_analizas');
    }
};
