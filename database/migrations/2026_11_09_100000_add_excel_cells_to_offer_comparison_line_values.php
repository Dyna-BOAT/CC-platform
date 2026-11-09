<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('offer_comparison_line_values')) {
            return;
        }

        Schema::table('offer_comparison_line_values', function (Blueprint $table) {
            if (! Schema::hasColumn('offer_comparison_line_values', 'excel_headers')) {
                $table->json('excel_headers')->nullable();
            }
            if (! Schema::hasColumn('offer_comparison_line_values', 'excel_cells')) {
                $table->json('excel_cells')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('offer_comparison_line_values')) {
            return;
        }

        Schema::table('offer_comparison_line_values', function (Blueprint $table) {
            $columns = [];
            foreach (['excel_headers', 'excel_cells'] as $column) {
                if (Schema::hasColumn('offer_comparison_line_values', $column)) {
                    $columns[] = $column;
                }
            }
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
