<?php

namespace App\Console\Commands;

use App\Models\CommunicationPlan;
use App\Models\Project;
use App\Models\User;
use App\Notifications\ProjectCommReminderNotification;
use App\Support\NotificationSubscriptions;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotifyProjectCommReminders extends Command
{
    protected $signature = 'notify:project-comm-reminders';
    protected $description = 'Send reminders for unresolved project communication items (RFI/RFC/MS/MTS/TRM/Obavestenja/Dopisi/TD)';

    private function listMap(): array
    {
        return [
            'rfi' => ['table' => 'project_comm_mail_rfi', 'label' => 'RFI'],
            'rfc' => ['table' => 'project_comm_mail_rfc', 'label' => 'RFC'],
            'ms' => ['table' => 'project_comm_mail_ms', 'label' => 'MS'],
            'mts' => ['table' => 'project_comm_mail_mts', 'label' => 'MTS'],
            'trm' => ['table' => 'project_comm_mail_trm', 'label' => 'TRM'],
            'obavestenja' => ['table' => 'project_comm_mail_obavestenja', 'label' => 'Obaveštenja'],
            'dopisi' => ['table' => 'project_comm_mail_dopisi', 'label' => 'Dopisi'],
            'td' => ['table' => 'project_comm_mail_td', 'label' => 'TD'],
            'dopunske_ponude' => ['table' => 'project_comm_mail_dopunske_ponude', 'label' => 'Dopunske ponude'],
        ];
    }

    public function handle()
    {
        $now = Carbon::now();
        Log::info('🔔 Project comm reminders: start', ['now' => $now->toDateTimeString()]);

        $rolesToNotify = [
            // PM / koordinator
            'Menadžer projekta',
            'Menadzer projekta',
            'Project Manager',
            'Koordinator projekta',
            // Site manager / chief of construction site
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Šef gradilišta',
            'Sef gradilista',
        ];

        $totalSent = 0;

        foreach ($this->listMap() as $key => $cfg) {
            $table = $cfg['table'];
            $label = $cfg['label'];

            try {
                // table/columns may not exist on partially deployed envs
                if (!\Schema::hasTable($table)) continue;
                if (!\Schema::hasColumn($table, 'reminder_at') || !\Schema::hasColumn($table, 'reminder_sent_at')) continue;
                if (!\Schema::hasColumn($table, 'status')) continue;

                $rows = DB::table($table)
                    ->whereNotNull('reminder_at')
                    ->whereNull('reminder_sent_at')
                    ->whereDate('reminder_at', '<=', $now->toDateString())
                    ->where(function ($q) {
                        $q->whereNull('status')->orWhere('status', '!=', 'potvrdjeno');
                    })
                    ->limit(200)
                    ->get();

                foreach ($rows as $row) {
                    $project = Project::find($row->project_id);
                    if (!$project) {
                        DB::table($table)->where('id', $row->id)->update(['reminder_sent_at' => $now]);
                        continue;
                    }

                    $projectName = $project->name ?? $project->naziv ?? 'Nepoznat projekat';

                    $recipients = collect();

                    // creator (sent_by)
                    if (!empty($row->sent_by)) {
                        $creator = User::find($row->sent_by);
                        if ($creator) $recipients->push($creator);
                    }

                    // PM / koordinator / šef gradilišta iz plana komunikacije (pozicija ili Spatie uloga)
                    $roleUsers = CommunicationPlan::query()
                        ->where('project_id', $project->id)
                        ->whereNull('deleted_at')
                        ->whereNotNull('user_id')
                        ->where(function ($q) use ($rolesToNotify) {
                            $q->whereIn('position', $rolesToNotify)
                                ->orWhereHas('user', function ($qb) use ($rolesToNotify) {
                                    $qb->whereHas('roles', function ($rqb) use ($rolesToNotify) {
                                        $rqb->whereIn('name', $rolesToNotify);
                                    });
                                });
                        })
                        ->with('user')
                        ->get()
                        ->pluck('user')
                        ->filter();

                    $creatorOnly = $recipients->filter()->unique('id')->values();
                    $roleUsersFiltered = NotificationSubscriptions::filterUsers(
                        $roleUsers->filter()->unique('id')->values(),
                        ProjectCommReminderNotification::class
                    );
                    // Pošiljalac uvek dobija podsetnik; PM/šef gradilišta po podešavanju pretplate.
                    $recipients = $creatorOnly->merge($roleUsersFiltered)->unique('id')->values();

                    foreach ($recipients as $u) {
                        try {
                            $u->notify(new ProjectCommReminderNotification(
                                projectId: (int) $project->id,
                                projectName: (string) $projectName,
                                listLabel: (string) $label,
                                messageId: (int) $row->id,
                                subject: (string) ($row->subject ?? ''),
                                toEmail: $row->to_email ?? null,
                                toName: $row->to_name ?? null,
                                reminderDate: $row->reminder_at ? Carbon::parse($row->reminder_at)->format('d.m.Y') : null,
                            ));
                            $totalSent++;
                        } catch (\Throwable $e) {
                            Log::warning('Project comm reminder notify failed', [
                                'table' => $table,
                                'id' => $row->id,
                                'user_id' => $u->id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }

                    // mark sent (even if no recipients after filtering; prevents infinite retries)
                    DB::table($table)->where('id', $row->id)->update(['reminder_sent_at' => $now]);
                }
            } catch (\Throwable $e) {
                Log::warning('Project comm reminders failed for table', [
                    'table' => $table,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::info('✅ Project comm reminders: done', ['sent' => $totalSent]);
        $this->info("Sent reminders: {$totalSent}");
        return 0;
    }
}

