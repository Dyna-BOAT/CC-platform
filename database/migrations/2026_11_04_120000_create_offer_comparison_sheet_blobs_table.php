<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('offer_comparison_sheet_blobs')) {
            return;
        }

        Schema::create('offer_comparison_sheet_blobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('offer_comparison_id');
            $table->string('source_file', 191)->default('');
            $table->string('source_sheet', 191)->default('');
            // payload: excel_grid, sheet_grid, formula_grid, recap_table, grid_rows
            $table->longText('payload');
            $table->timestamps();

            $table->foreign('offer_comparison_id', 'oc_sheet_blob_cmp_fk')
                ->references('id')->on('offer_comparisons')->cascadeOnDelete();
            $table->unique(
                ['offer_comparison_id', 'source_file', 'source_sheet'],
                'oc_sheet_blob_unique'
            );
            $table->index(['offer_comparison_id', 'source_file'], 'oc_sheet_blob_file_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_comparison_sheet_blobs');
    }
};
