<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('offer_comparison_lines')) {
            return;
        }

        Schema::table('offer_comparison_lines', function (Blueprint $table) {
            if (! Schema::hasColumn('offer_comparison_lines', 'selected_rad_bid_id')) {
                $table->unsignedBigInteger('selected_rad_bid_id')->nullable();
            }
            if (! Schema::hasColumn('offer_comparison_lines', 'selected_materijal_bid_id')) {
                $table->unsignedBigInteger('selected_materijal_bid_id')->nullable();
            }
        });

        Schema::table('offer_comparison_lines', function (Blueprint $table) {
            if (Schema::hasColumn('offer_comparison_lines', 'selected_rad_bid_id')) {
                $table->foreign('selected_rad_bid_id', 'oc_lines_sel_rad_fk')
                    ->references('id')->on('offer_comparison_bids')->nullOnDelete();
            }
            if (Schema::hasColumn('offer_comparison_lines', 'selected_materijal_bid_id')) {
                $table->foreign('selected_materijal_bid_id', 'oc_lines_sel_mat_fk')
                    ->references('id')->on('offer_comparison_bids')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('offer_comparison_lines')) {
            return;
        }

        Schema::table('offer_comparison_lines', function (Blueprint $table) {
            if (Schema::hasColumn('offer_comparison_lines', 'selected_rad_bid_id')) {
                $table->dropForeign('oc_lines_sel_rad_fk');
                $table->dropColumn('selected_rad_bid_id');
            }
            if (Schema::hasColumn('offer_comparison_lines', 'selected_materijal_bid_id')) {
                $table->dropForeign('oc_lines_sel_mat_fk');
                $table->dropColumn('selected_materijal_bid_id');
            }
        });
    }
};
