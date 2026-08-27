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

        Schema::table('meeting_zapisnici', function (Blueprint $table) {
            if (! Schema::hasColumn('meeting_zapisnici', 'ready_for_send_at')) {
                $table->timestamp('ready_for_send_at')->nullable()->after('email_sent_at');
            }
            if (! Schema::hasColumn('meeting_zapisnici', 'ready_for_send_by')) {
                $table->foreignId('ready_for_send_by')->nullable()->after('ready_for_send_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('meeting_zapisnici', 'ready_docx_path')) {
                $table->string('ready_docx_path')->nullable()->after('ready_for_send_by');
            }
            if (! Schema::hasColumn('meeting_zapisnici', 'ready_docx_original_name')) {
                $table->string('ready_docx_original_name')->nullable()->after('ready_docx_path');
            }
            if (! Schema::hasColumn('meeting_zapisnici', 'drive_file_id')) {
                $table->string('drive_file_id')->nullable()->after('ready_docx_original_name');
            }
            if (! Schema::hasColumn('meeting_zapisnici', 'drive_file_name')) {
                $table->string('drive_file_name')->nullable()->after('drive_file_id');
            }
            if (! Schema::hasColumn('meeting_zapisnici', 'drive_web_view_link')) {
                $table->text('drive_web_view_link')->nullable()->after('drive_file_name');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('meeting_zapisnici')) {
            return;
        }

        Schema::table('meeting_zapisnici', function (Blueprint $table) {
            if (Schema::hasColumn('meeting_zapisnici', 'ready_for_send_by')) {
                $table->dropConstrainedForeignId('ready_for_send_by');
            }
            $drop = [];
            foreach ([
                'ready_for_send_at',
                'ready_docx_path',
                'ready_docx_original_name',
                'drive_file_id',
                'drive_file_name',
                'drive_web_view_link',
            ] as $column) {
                if (Schema::hasColumn('meeting_zapisnici', $column)) {
                    $drop[] = $column;
                }
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
