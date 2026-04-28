<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('project_comm_attachments')) return;
        if (Schema::hasColumn('project_comm_attachments', 'doc_type')) return;

        Schema::table('project_comm_attachments', function (Blueprint $table) {
            $table->string('doc_type', 20)->default('pitanje')->after('source');
            $table->index('doc_type');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('project_comm_attachments')) return;
        if (!Schema::hasColumn('project_comm_attachments', 'doc_type')) return;

        Schema::table('project_comm_attachments', function (Blueprint $table) {
            $table->dropIndex(['doc_type']);
            $table->dropColumn('doc_type');
        });
    }
};

