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
        if (Schema::hasColumn('offer_comparison_lines', 'selected_bid_id')) {
            return;
        }

        Schema::table('offer_comparison_lines', function (Blueprint $table) {
            $table->foreignId('selected_bid_id')
                ->nullable()
                ->after('in_predmer')
                ->constrained('offer_comparison_bids')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('offer_comparison_lines')) {
            return;
        }
        if (! Schema::hasColumn('offer_comparison_lines', 'selected_bid_id')) {
            return;
        }

        Schema::table('offer_comparison_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('selected_bid_id');
        });
    }
};
