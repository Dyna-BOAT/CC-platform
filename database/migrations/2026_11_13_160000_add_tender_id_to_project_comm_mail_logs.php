<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private array $tables = [
        'project_comm_mail_rfi',
        'project_comm_mail_rfc',
        'project_comm_mail_ms',
        'project_comm_mail_mts',
        'project_comm_mail_trm',
        'project_comm_mail_obavestenja',
        'project_comm_mail_dopisi',
        'project_comm_mail_td',
        'project_comm_mail_dopunske_ponude',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'tender_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropForeign(['project_id']);
            });

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('project_id')->nullable()->change();
                $blueprint->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
                $blueprint->unsignedBigInteger('tender_id')->nullable()->after('project_id');
                $blueprint->foreign('tender_id')->references('id')->on('tenders')->nullOnDelete();
                $blueprint->index('tender_id');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tender_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropForeign(['tender_id']);
                $blueprint->dropIndex([$table.'_tender_id_index']);
                $blueprint->dropColumn('tender_id');
                $blueprint->dropForeign(['project_id']);
            });

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('project_id')->nullable(false)->change();
                $blueprint->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
            });
        }
    }
};
