<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dinamika_izvodjenjas')) {
            return;
        }

        // October stub requires aktivnost. The first-version placeholder does not set it.
        if (Schema::hasColumn('dinamika_izvodjenjas', 'aktivnost')) {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
                    $table->string('aktivnost')->nullable()->change();
                });
            } else {
                DB::statement('ALTER TABLE dinamika_izvodjenjas MODIFY aktivnost VARCHAR(255) NULL');
            }
        }
    }

    public function down(): void
    {
        // Keep the column nullable. Existing placeholder rows have no activity name.
    }
};
