<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('report_photo_attachments')) {
            return;
        }

        Schema::table('report_photo_attachments', function (Blueprint $table) {
            if (! Schema::hasColumn('report_photo_attachments', 'ai_status')) {
                $table->string('ai_status', 20)->nullable()->after('taken_at');
            }
            if (! Schema::hasColumn('report_photo_attachments', 'ai_sequence')) {
                $table->unsignedInteger('ai_sequence')->nullable()->after('ai_status');
            }
            if (! Schema::hasColumn('report_photo_attachments', 'ai_description')) {
                $table->text('ai_description')->nullable()->after('ai_sequence');
            }
            if (! Schema::hasColumn('report_photo_attachments', 'ai_diary_entry')) {
                $table->text('ai_diary_entry')->nullable()->after('ai_description');
            }
            if (! Schema::hasColumn('report_photo_attachments', 'ai_processed_at')) {
                $table->timestamp('ai_processed_at')->nullable()->after('ai_diary_entry');
            }
            if (! Schema::hasColumn('report_photo_attachments', 'ai_error')) {
                $table->string('ai_error', 500)->nullable()->after('ai_processed_at');
            }
            if (! Schema::hasColumn('report_photo_attachments', 'qdrant_point_id')) {
                $table->string('qdrant_point_id', 64)->nullable()->after('ai_error');
            }
        });

        if (Schema::hasColumn('report_photo_attachments', 'ai_sequence')) {
            Schema::table('report_photo_attachments', function (Blueprint $table) {
                $table->index(['project_id', 'ai_sequence'], 'report_photos_project_ai_seq');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('report_photo_attachments')) {
            return;
        }

        Schema::table('report_photo_attachments', function (Blueprint $table) {
            foreach ([
                'ai_status',
                'ai_sequence',
                'ai_description',
                'ai_diary_entry',
                'ai_processed_at',
                'ai_error',
                'qdrant_point_id',
            ] as $col) {
                if (Schema::hasColumn('report_photo_attachments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
