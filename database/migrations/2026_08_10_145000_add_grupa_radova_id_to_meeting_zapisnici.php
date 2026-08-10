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

        if (! Schema::hasColumn('meeting_zapisnici', 'grupa_radova_id')) {
            Schema::table('meeting_zapisnici', function (Blueprint $table) {
                $table->unsignedBigInteger('grupa_radova_id')->nullable()->after('meeting_type');
                $table->index('grupa_radova_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('meeting_zapisnici') && Schema::hasColumn('meeting_zapisnici', 'grupa_radova_id')) {
            Schema::table('meeting_zapisnici', function (Blueprint $table) {
                $table->dropIndex(['grupa_radova_id']);
                $table->dropColumn('grupa_radova_id');
            });
        }
    }
};
