<?php

namespace App\Services\ProjectAssistant;

use App\Models\Project;
use App\Models\ProjectCommAttachment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProjectAssistantKomunikacijaLoader
{
    /**
     * @return array<string, mixed>
     */
    public function load(Project $project): array
    {
        $lists = [
            'rfi' => 'project_comm_mail_rfi',
            'rfc' => 'project_comm_mail_rfc',
            'ms' => 'project_comm_mail_ms',
            'mts' => 'project_comm_mail_mts',
            'trm' => 'project_comm_mail_trm',
            'obavestenja' => 'project_comm_mail_obavestenja',
            'dopisi' => 'project_comm_mail_dopisi',
            'td' => 'project_comm_mail_td',
            'dopunske_ponude' => 'project_comm_mail_dopunske_ponude',
        ];

        $limit = (int) config('assistant.komunikacija_limit_per_list', 100);
        $rezime = [];
        $poslednje = [];

        foreach ($lists as $tip => $table) {
            if (! Schema::hasTable($table)) {
                $rezime[$tip] = 0;
                continue;
            }

            $rows = DB::table($table)
                ->where('project_id', $project->id)
                ->orderByDesc('created_at')
                ->limit($limit)
                ->get();

            $rezime[$tip] = (int) DB::table($table)->where('project_id', $project->id)->count();

            foreach ($rows as $row) {
                $prilozi = [];
                if (Schema::hasTable('project_comm_attachments')) {
                    $atts = ProjectCommAttachment::query()
                        ->where('message_table', $table)
                        ->where('message_id', $row->id)
                        ->get(['original_name', 'doc_type', 'drive_file_id', 'url', 'created_at']);

                    foreach ($atts as $a) {
                        $driveUrl = $a->url;
                        if (! $driveUrl && $a->drive_file_id) {
                            $driveUrl = 'https://drive.google.com/file/d/'.$a->drive_file_id.'/view';
                        }
                        $prilozi[] = [
                            'name' => $a->original_name,
                            'doc_type' => $a->doc_type,
                            'drive_url' => $driveUrl,
                        ];
                    }
                }

                $poslednje[] = [
                    'tip' => $tip,
                    'subject' => $row->subject ?? '',
                    'to_name' => $row->to_name ?? '',
                    'to_position' => $row->to_position ?? '',
                    'status' => $row->status ?? null,
                    'body' => mb_substr(strip_tags((string) ($row->body ?? '')), 0, 500),
                    'created_at' => $row->created_at,
                    'prilozi' => $prilozi,
                ];
            }
        }

        usort($poslednje, fn ($a, $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

        return [
            'rezime' => $rezime,
            'poslednje' => array_slice($poslednje, 0, $limit),
        ];
    }
}
