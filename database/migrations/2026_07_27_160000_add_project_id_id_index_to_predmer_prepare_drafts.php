<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('predmer_prepare_drafts')) {
            return;
        }

        Schema::table('predmer_prepare_drafts', function (Blueprint $table) {
            // Brzi lookup poslednjeg drafta po projektu bez filesort-a na JSON payload.
            $table->index(['project_id', 'id'], 'predmer_prepare_drafts_project_id_id_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('predmer_prepare_drafts')) {
            return;
        }

        Schema::table('predmer_prepare_drafts', function (Blueprint $table) {
            $table->dropIndex('predmer_prepare_drafts_project_id_id_index');
        });
    }
};
