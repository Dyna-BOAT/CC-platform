<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function addStatus(string $table): void
    {
        if (!Schema::hasTable($table)) return;
        if (Schema::hasColumn($table, 'status')) return;

        Schema::table($table, function (Blueprint $table) {
            $table->string('status', 30)->default('poslato')->after('body');
            $table->index('status');
        });
    }

    private function dropStatus(string $table): void
    {
        if (!Schema::hasTable($table)) return;
        if (!Schema::hasColumn($table, 'status')) return;

        Schema::table($table, function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn('status');
        });
    }

    public function up(): void
    {
        foreach ([
            'project_comm_mail_rfi',
            'project_comm_mail_rfc',
            'project_comm_mail_ms',
            'project_comm_mail_mts',
            'project_comm_mail_trm',
            'project_comm_mail_obavestenja',
            'project_comm_mail_dopisi',
            'project_comm_mail_td',
        ] as $t) {
            $this->addStatus($t);
        }
    }

    public function down(): void
    {
        foreach ([
            'project_comm_mail_td',
            'project_comm_mail_dopisi',
            'project_comm_mail_obavestenja',
            'project_comm_mail_trm',
            'project_comm_mail_mts',
            'project_comm_mail_ms',
            'project_comm_mail_rfc',
            'project_comm_mail_rfi',
        ] as $t) {
            $this->dropStatus($t);
        }
    }
};

