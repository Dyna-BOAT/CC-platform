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
            if (! Schema::hasColumn('predmer_prepare_drafts', 'lista_ponuda_id')) {
                $table->unsignedBigInteger('lista_ponuda_id')->nullable()->after('project_id');
                $table->index('lista_ponuda_id', 'ppd_lista_ponuda_idx');
            }
            if (! Schema::hasColumn('predmer_prepare_drafts', 'ponuda_dokument_id')) {
                $table->unsignedBigInteger('ponuda_dokument_id')->nullable()->after('lista_ponuda_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('predmer_prepare_drafts')) {
            return;
        }

        Schema::table('predmer_prepare_drafts', function (Blueprint $table) {
            if (Schema::hasColumn('predmer_prepare_drafts', 'lista_ponuda_id')) {
                $table->dropIndex('ppd_lista_ponuda_idx');
                $table->dropColumn('lista_ponuda_id');
            }
            if (Schema::hasColumn('predmer_prepare_drafts', 'ponuda_dokument_id')) {
                $table->dropColumn('ponuda_dokument_id');
            }
        });
    }
};
