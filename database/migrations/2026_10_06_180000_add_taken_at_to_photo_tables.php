<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_photos') && ! Schema::hasColumn('user_photos', 'taken_at')) {
            Schema::table('user_photos', function (Blueprint $table) {
                $table->timestamp('taken_at')->nullable()->after('picked_at');
            });
        }
        if (Schema::hasTable('report_photo_attachments') && ! Schema::hasColumn('report_photo_attachments', 'taken_at')) {
            Schema::table('report_photo_attachments', function (Blueprint $table) {
                $table->timestamp('taken_at')->nullable()->after('picked_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_photos') && Schema::hasColumn('user_photos', 'taken_at')) {
            Schema::table('user_photos', function (Blueprint $table) {
                $table->dropColumn('taken_at');
            });
        }
        if (Schema::hasTable('report_photo_attachments') && Schema::hasColumn('report_photo_attachments', 'taken_at')) {
            Schema::table('report_photo_attachments', function (Blueprint $table) {
                $table->dropColumn('taken_at');
            });
        }
    }
};
