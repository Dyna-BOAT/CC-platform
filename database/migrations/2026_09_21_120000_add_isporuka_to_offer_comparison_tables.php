<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('offer_comparison_lines') && ! Schema::hasColumn('offer_comparison_lines', 'predmer_isporuka')) {
            Schema::table('offer_comparison_lines', function (Blueprint $table) {
                $table->string('predmer_isporuka', 255)->nullable()->after('predmer_ukupno');
            });
        }
        if (Schema::hasTable('offer_comparison_line_values') && ! Schema::hasColumn('offer_comparison_line_values', 'isporuka')) {
            Schema::table('offer_comparison_line_values', function (Blueprint $table) {
                $table->string('isporuka', 255)->nullable()->after('opis');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('offer_comparison_lines') && Schema::hasColumn('offer_comparison_lines', 'predmer_isporuka')) {
            Schema::table('offer_comparison_lines', function (Blueprint $table) {
                $table->dropColumn('predmer_isporuka');
            });
        }
        if (Schema::hasTable('offer_comparison_line_values') && Schema::hasColumn('offer_comparison_line_values', 'isporuka')) {
            Schema::table('offer_comparison_line_values', function (Blueprint $table) {
                $table->dropColumn('isporuka');
            });
        }
    }
};
