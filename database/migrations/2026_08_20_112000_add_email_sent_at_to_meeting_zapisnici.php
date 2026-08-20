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

        if (! Schema::hasColumn('meeting_zapisnici', 'email_sent_at')) {
            Schema::table('meeting_zapisnici', function (Blueprint $table) {
                $table->timestamp('email_sent_at')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('meeting_zapisnici') && Schema::hasColumn('meeting_zapisnici', 'email_sent_at')) {
            Schema::table('meeting_zapisnici', function (Blueprint $table) {
                $table->dropColumn('email_sent_at');
            });
        }
    }
};
