<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('offer_comparison_bids')) {
            Schema::table('offer_comparison_bids', function (Blueprint $table) {
                if (! Schema::hasColumn('offer_comparison_bids', 'comment')) {
                    $table->text('comment')->nullable();
                }
                if (! Schema::hasColumn('offer_comparison_bids', 'worked_by')) {
                    $table->unsignedBigInteger('worked_by')->nullable();
                }
                if (! Schema::hasColumn('offer_comparison_bids', 'worked_at')) {
                    $table->timestamp('worked_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('offer_comparison_izlazna_drafts')
            && ! Schema::hasColumn('offer_comparison_izlazna_drafts', 'comment')) {
            Schema::table('offer_comparison_izlazna_drafts', function (Blueprint $table) {
                $table->text('comment')->nullable();
            });
        }

        if (Schema::hasTable('offer_comparison_sheet_statuses')) {
            Schema::table('offer_comparison_sheet_statuses', function (Blueprint $table) {
                if (! Schema::hasColumn('offer_comparison_sheet_statuses', 'worked_by')) {
                    $table->unsignedBigInteger('worked_by')->nullable();
                }
                if (! Schema::hasColumn('offer_comparison_sheet_statuses', 'worked_at')) {
                    $table->timestamp('worked_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('offer_comparison_bids')) {
            Schema::table('offer_comparison_bids', function (Blueprint $table) {
                foreach (['comment', 'worked_by', 'worked_at'] as $col) {
                    if (Schema::hasColumn('offer_comparison_bids', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('offer_comparison_izlazna_drafts')
            && Schema::hasColumn('offer_comparison_izlazna_drafts', 'comment')) {
            Schema::table('offer_comparison_izlazna_drafts', function (Blueprint $table) {
                $table->dropColumn('comment');
            });
        }

        if (Schema::hasTable('offer_comparison_sheet_statuses')) {
            Schema::table('offer_comparison_sheet_statuses', function (Blueprint $table) {
                foreach (['worked_by', 'worked_at'] as $col) {
                    if (Schema::hasColumn('offer_comparison_sheet_statuses', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
