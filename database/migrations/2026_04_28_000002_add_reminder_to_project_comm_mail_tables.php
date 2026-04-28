<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function addReminder(string $table): void
    {
        if (!Schema::hasTable($table)) return;

        Schema::table($table, function (Blueprint $t) use ($table) {
            if (!Schema::hasColumn($table, 'reminder_at')) {
                $t->dateTime('reminder_at')->nullable()->after('status');
                $t->index('reminder_at');
            }
            if (!Schema::hasColumn($table, 'reminder_sent_at')) {
                $t->dateTime('reminder_sent_at')->nullable()->after('reminder_at');
                $t->index('reminder_sent_at');
            }
        });
    }

    private function dropReminder(string $table): void
    {
        if (!Schema::hasTable($table)) return;

        Schema::table($table, function (Blueprint $t) use ($table) {
            if (Schema::hasColumn($table, 'reminder_at')) {
                $t->dropIndex(['reminder_at']);
                $t->dropColumn('reminder_at');
            }
            if (Schema::hasColumn($table, 'reminder_sent_at')) {
                $t->dropIndex(['reminder_sent_at']);
                $t->dropColumn('reminder_sent_at');
            }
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
            $this->addReminder($t);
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
            $this->dropReminder($t);
        }
    }
};

