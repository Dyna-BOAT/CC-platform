<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->string('import_file_name')->nullable()->after('verzija_br');
            $table->string('import_file_google_id')->nullable()->after('import_file_name');
            $table->timestamp('import_date')->nullable()->after('import_file_google_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
            $table->dropColumn(['import_file_name', 'import_file_google_id', 'import_date']);
        });
    }
};
