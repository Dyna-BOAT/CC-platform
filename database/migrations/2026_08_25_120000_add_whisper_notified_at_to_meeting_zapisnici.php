<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('meeting_zapisnici')) {
            return;
        }

        if (! Schema::hasColumn('meeting_zapisnici', 'whisper_notified_at')) {
            Schema::table('meeting_zapisnici', function (Blueprint $table) {
                $table->timestamp('whisper_notified_at')->nullable()->after('whisper_error');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('meeting_zapisnici') && Schema::hasColumn('meeting_zapisnici', 'whisper_notified_at')) {
            Schema::table('meeting_zapisnici', function (Blueprint $table) {
                $table->dropColumn('whisper_notified_at');
            });
        }
    }
};
