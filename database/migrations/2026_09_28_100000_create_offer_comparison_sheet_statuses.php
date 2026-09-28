<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Prethodni pokušaj je mogao ostaviti tabelu bez indeksa (FAIL na dugom imenu).
        if (Schema::hasTable('offer_comparison_sheet_statuses')) {
            Schema::drop('offer_comparison_sheet_statuses');
        }

        Schema::create('offer_comparison_sheet_statuses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('offer_comparison_id');
            // predmer | bid:{id}
            $table->string('source_key', 64);
            $table->unsignedBigInteger('offer_comparison_bid_id')->nullable();
            $table->string('sheet_name', 191);
            $table->boolean('is_ready')->default(false);
            $table->unsignedBigInteger('ready_by')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();

            $table->foreign('offer_comparison_id', 'oc_sheet_st_cmp_fk')
                ->references('id')->on('offer_comparisons')->cascadeOnDelete();
            $table->foreign('offer_comparison_bid_id', 'oc_sheet_st_bid_fk')
                ->references('id')->on('offer_comparison_bids')->cascadeOnDelete();
            $table->foreign('ready_by', 'oc_sheet_st_user_fk')
                ->references('id')->on('users')->nullOnDelete();

            $table->unique(
                ['offer_comparison_id', 'source_key', 'sheet_name'],
                'oc_sheet_status_unique'
            );
            $table->index(['offer_comparison_id', 'is_ready'], 'oc_sheet_status_ready_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_comparison_sheet_statuses');
    }
};
