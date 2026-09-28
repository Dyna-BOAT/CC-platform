<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offer_comparison_lines', function (Blueprint $table) {
            if (! Schema::hasColumn('offer_comparison_lines', 'source_sheet')) {
                $table->string('source_sheet', 191)->nullable()->after('jm');
            }
            if (! Schema::hasColumn('offer_comparison_lines', 'source_file')) {
                $table->string('source_file', 255)->nullable()->after('source_sheet');
            }
        });
    }

    public function down(): void
    {
        Schema::table('offer_comparison_lines', function (Blueprint $table) {
            if (Schema::hasColumn('offer_comparison_lines', 'source_file')) {
                $table->dropColumn('source_file');
            }
            if (Schema::hasColumn('offer_comparison_lines', 'source_sheet')) {
                $table->dropColumn('source_sheet');
            }
        });
    }
};
