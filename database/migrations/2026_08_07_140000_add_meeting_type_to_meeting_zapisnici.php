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

        if (! Schema::hasColumn('meeting_zapisnici', 'meeting_type')) {
            Schema::table('meeting_zapisnici', function (Blueprint $table) {
                $table->string('meeting_type', 32)->default('koordinacioni')->after('title');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('meeting_zapisnici') && Schema::hasColumn('meeting_zapisnici', 'meeting_type')) {
            Schema::table('meeting_zapisnici', function (Blueprint $table) {
                $table->dropColumn('meeting_type');
            });
        }
    }
};
