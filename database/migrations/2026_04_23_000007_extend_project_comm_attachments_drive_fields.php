<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('project_comm_attachments')) return;

        Schema::table('project_comm_attachments', function (Blueprint $table) {
            if (!Schema::hasColumn('project_comm_attachments', 'source')) {
                $table->string('source', 20)->nullable()->after('message_id'); // local|drive|drive_pick
                $table->index('source');
            }
            if (!Schema::hasColumn('project_comm_attachments', 'drive_file_id')) {
                $table->string('drive_file_id', 128)->nullable()->after('source');
                $table->index('drive_file_id');
            }
            if (!Schema::hasColumn('project_comm_attachments', 'drive_folder_id')) {
                $table->string('drive_folder_id', 128)->nullable()->after('drive_file_id');
                $table->index('drive_folder_id');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('project_comm_attachments')) return;

        Schema::table('project_comm_attachments', function (Blueprint $table) {
            if (Schema::hasColumn('project_comm_attachments', 'drive_folder_id')) {
                $table->dropIndex(['drive_folder_id']);
                $table->dropColumn('drive_folder_id');
            }
            if (Schema::hasColumn('project_comm_attachments', 'drive_file_id')) {
                $table->dropIndex(['drive_file_id']);
                $table->dropColumn('drive_file_id');
            }
            if (Schema::hasColumn('project_comm_attachments', 'source')) {
                $table->dropIndex(['source']);
                $table->dropColumn('source');
            }
        });
    }
};

