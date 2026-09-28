<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('offer_comparison_sheet_statuses')) {
            return;
        }

        Schema::create('offer_comparison_sheet_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_comparison_id')->constrained('offer_comparisons')->cascadeOnDelete();
            // predmer | bid:{id}
            $table->string('source_key', 64);
            $table->unsignedBigInteger('offer_comparison_bid_id')->nullable();
            $table->string('sheet_name', 191);
            $table->boolean('is_ready')->default(false);
            $table->foreignId('ready_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();

            $table->foreign('offer_comparison_bid_id')
                ->references('id')->on('offer_comparison_bids')->cascadeOnDelete();

            $table->unique(
                ['offer_comparison_id', 'source_key', 'sheet_name'],
                'oc_sheet_status_unique'
            );
            $table->index(['offer_comparison_id', 'is_ready']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_comparison_sheet_statuses');
    }
};
