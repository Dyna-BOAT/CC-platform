<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dinamika_izvodjenjas')) {
            return;
        }

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'predmer_source_sheet')) {
                $table->string('predmer_source_sheet', 191)->nullable()->after('pozicija_predmera');
            }
            if (! Schema::hasColumn('dinamika_izvodjenjas', 'predmer_prepare_draft_id')) {
                $table->unsignedBigInteger('predmer_prepare_draft_id')->nullable()->after('predmer_source_sheet');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('dinamika_izvodjenjas')) {
            return;
        }

        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            if (Schema::hasColumn('dinamika_izvodjenjas', 'predmer_prepare_draft_id')) {
                $table->dropColumn('predmer_prepare_draft_id');
            }
            if (Schema::hasColumn('dinamika_izvodjenjas', 'predmer_source_sheet')) {
                $table->dropColumn('predmer_source_sheet');
            }
        });
    }
};
