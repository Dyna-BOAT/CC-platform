<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_documents', 'tender_id')) {
                $table->unsignedBigInteger('tender_id')->nullable()->after('project_id');
                $table->index('tender_id', 'ai_docs_tender_id_idx');
            }
            if (! Schema::hasColumn('ai_documents', 'analiza_id')) {
                $table->unsignedBigInteger('analiza_id')->nullable()->after('tender_id');
                $table->index('analiza_id', 'ai_docs_analiza_id_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_documents', function (Blueprint $table) {
            if (Schema::hasColumn('ai_documents', 'analiza_id')) {
                $table->dropIndex('ai_docs_analiza_id_idx');
                $table->dropColumn('analiza_id');
            }
            if (Schema::hasColumn('ai_documents', 'tender_id')) {
                $table->dropIndex('ai_docs_tender_id_idx');
                $table->dropColumn('tender_id');
            }
        });
    }
};
