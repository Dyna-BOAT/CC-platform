<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Kolone value i currency za ponude/odobrene ponude u plan_ugovaranja_files.
     */
    public function up(): void
    {
        Schema::table('plan_ugovaranja_files', function (Blueprint $table) {
            if (!Schema::hasColumn('plan_ugovaranja_files', 'value')) {
                $table->decimal('value', 15, 2)->nullable()->after('google_file_id');
            }
            if (!Schema::hasColumn('plan_ugovaranja_files', 'currency')) {
                $table->string('currency', 10)->nullable()->after('value');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('plan_ugovaranja_files', function (Blueprint $table) {
            $table->dropColumn(['value', 'currency']);
        });
    }
};
