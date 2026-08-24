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
        if (Schema::hasColumn('meeting_zapisnici', 'whisper_error')) {
            return;
        }

        Schema::table('meeting_zapisnici', function (Blueprint $table) {
            $table->text('whisper_error')->nullable()->after('whisper_status');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('meeting_zapisnici')) {
            return;
        }
        if (! Schema::hasColumn('meeting_zapisnici', 'whisper_error')) {
            return;
        }

        Schema::table('meeting_zapisnici', function (Blueprint $table) {
            $table->dropColumn('whisper_error');
        });
    }
};
