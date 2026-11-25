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
            if (! Schema::hasColumn('predmer_prepare_drafts', 'tender_ponuda_id')) {
                $table->foreignId('tender_ponuda_id')
                    ->nullable()
                    ->after('ponuda_dokument_id')
                    ->constrained('tender_ponudas')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('predmer_prepare_drafts')) {
            return;
        }

        if (Schema::hasColumn('predmer_prepare_drafts', 'tender_ponuda_id')) {
            Schema::table('predmer_prepare_drafts', function (Blueprint $table) {
                $table->dropConstrainedForeignId('tender_ponuda_id');
            });
        }
    }
};
