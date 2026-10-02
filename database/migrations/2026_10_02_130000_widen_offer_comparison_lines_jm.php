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
        if (! Schema::hasColumn('offer_comparison_lines', 'jm')) {
            return;
        }

        Schema::table('offer_comparison_lines', function (Blueprint $table) {
            $table->text('jm')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('offer_comparison_lines') || ! Schema::hasColumn('offer_comparison_lines', 'jm')) {
            return;
        }

        Schema::table('offer_comparison_lines', function (Blueprint $table) {
            $table->string('jm', 64)->nullable()->change();
        });
    }
};
