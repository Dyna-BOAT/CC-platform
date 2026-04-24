<?php

namespace App\Http\Controllers;

use App\Models\CommunicationPlan;
use App\Models\Project;
use App\Models\ProjectCommAttachment;
use App\Models\ProjectCommMailMts;
use App\Models\ProjectCommMailMs;
use App\Models\ProjectCommMailRfc;
use App\Models\ProjectCommMailRfi;
use App\Models\ProjectCommMailTrm;
use App\Services\MailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProjectCommunicationController extends Controller
{
    private function userCanAccess(Project $project): bool
    {
        $u = Auth::user();
        if (!$u) return false;

        // Admin/management always
        $rolesWithFullAccess = ['admin', 'superadmin', 'Direktor', 'direktor', 'izvrsni direktor', 'tehnicki direktor'];
        if ($u->hasAnyRole($rolesWithFullAccess)) return true;

        // Otherwise: must be on matrix (match by user_id or email) and entry not inactive
        return CommunicationPlan::query()
            ->where('project_id', $project->id)
            ->where('inactive', false)
            ->where(function ($q) use ($u) {
                $q->where('user_id', $u->id)
                  ->orWhere('email', $u->email);
            })
            ->exists();
    }

    public function index(Project $project, Request $request)
    {
        if (!Auth::check()) {
            abort(403, 'Niste autorizovani.');
        }

        if (!$this->userCanAccess($project)) {
            abort(403, 'Nemate pristup komunikaciji za ovaj projekat.');
        }

        $matrixPeople = CommunicationPlan::query()
            ->where('project_id', $project->id)
            ->whereNull('deleted_at')
            ->orderBy('inactive')
            ->orderBy('company_name')
            ->orderBy('name')
            ->get();

        // Lists (latest 50 each) + eager attachments
        $rfi = ProjectCommMailRfi::query()->where('project_id', $project->id)->latest()->with('attachments')->limit(50)->get();
        $rfc = ProjectCommMailRfc::query()->where('project_id', $project->id)->latest()->with('attachments')->limit(50)->get();
        $ms  = ProjectCommMailMs::query()->where('project_id', $project->id)->latest()->with('attachments')->limit(50)->get();
        $mts = ProjectCommMailMts::query()->where('project_id', $project->id)->latest()->with('attachments')->limit(50)->get();
        $trm = ProjectCommMailTrm::query()->where('project_id', $project->id)->latest()->with('attachments')->limit(50)->get();

        return view('projects.communication.mail', compact('project', 'matrixPeople', 'rfi', 'rfc', 'ms', 'mts', 'trm'));
    }

    public function send(Project $project, Request $request)
    {
        if (!Auth::check()) {
            abort(403, 'Niste autorizovani.');
        }
        if (!$this->userCanAccess($project)) {
            abort(403, 'Nemate pristup komunikaciji za ovaj projekat.');
        }

        $data = $request->validate([
            'to_recipients' => 'required|array|min:1',
            'to_recipients.*' => 'integer|exists:communication_plans,id',
            'cc_recipients' => 'nullable|array',
            'cc_recipients.*' => 'integer|exists:communication_plans,id',
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:50000',
            'log_rfi' => 'nullable|boolean',
            'log_rfc' => 'nullable|boolean',
            'log_ms' => 'nullable|boolean',
            'log_mts' => 'nullable|boolean',
            'log_trm' => 'nullable|boolean',
            'attachments' => 'nullable',
            'attachments.*' => 'file|max:20480',
        ]);

        $logTargets = [
            'rfi' => (bool) ($data['log_rfi'] ?? false),
            'rfc' => (bool) ($data['log_rfc'] ?? false),
            'ms'  => (bool) ($data['log_ms'] ?? false),
            'mts' => (bool) ($data['log_mts'] ?? false),
            'trm' => (bool) ($data['log_trm'] ?? false),
        ];
        if (!in_array(true, $logTargets, true)) {
            // Default: if nothing checked, log into RFI (most common)
            $logTargets['rfi'] = true;
        }

        $sender = Auth::user();
        if (empty($sender->google_refresh_token)) {
            return back()->with('error', 'Korisnik nema povezan Gmail nalog. Molimo povežite Gmail nalog u profilu.');
        }

        $toRecipients = CommunicationPlan::query()
            ->where('project_id', $project->id)
            ->whereIn('id', $data['to_recipients'])
            ->get(['id', 'name', 'email', 'position', 'company_name', 'inactive']);

        $toRecipients = $toRecipients->filter(fn ($p) => !empty($p->email));
        if ($toRecipients->isEmpty()) {
            return back()->with('error', 'Nema validnih email adresa za izabrane primaoce.');
        }

        $ccRecipients = collect();
        if (!empty($data['cc_recipients'] ?? [])) {
            $ccRecipients = CommunicationPlan::query()
                ->where('project_id', $project->id)
                ->whereIn('id', $data['cc_recipients'])
                ->get(['id', 'name', 'email'])
                ->filter(fn ($p) => !empty($p->email));
        }

        $attachments = $request->file('attachments', []);
        if (!is_array($attachments)) {
            $attachments = $attachments ? [$attachments] : [];
        }

        $mailService = new MailService();
        $sent = 0;
        $errors = [];

        $ccEmailsAll = $ccRecipients->pluck('email')->filter()->unique()->values()->all();

        foreach ($toRecipients as $p) {
            try {
                // 1: Send email (1 per recipient)
                $ccForThisTo = array_values(array_filter($ccEmailsAll, fn ($e) => $e !== $p->email));
                $mailService->sendUpit($sender, $p->email, $data['subject'], $data['body'], $attachments, $ccForThisTo);
                $sent++;

                // 2: Persist to selected lists
                $payload = [
                    'project_id' => $project->id,
                    'sent_by' => $sender->id,
                    'to_email' => $p->email,
                    'to_name' => $p->name,
                    'to_position' => $p->position,
                    'subject' => $data['subject'],
                    'body' => $data['body'],
                    'meta' => [
                        'communication_plan_id' => $p->id,
                        'company_name' => $p->company_name,
                        'inactive' => (bool) $p->inactive,
                        'cc' => $ccForThisTo,
                    ],
                ];

                $createdMsgs = [];
                if ($logTargets['rfi']) $createdMsgs[] = ProjectCommMailRfi::create($payload);
                if ($logTargets['rfc']) $createdMsgs[] = ProjectCommMailRfc::create($payload);
                if ($logTargets['ms'])  $createdMsgs[] = ProjectCommMailMs::create($payload);
                if ($logTargets['mts']) $createdMsgs[] = ProjectCommMailMts::create($payload);
                if ($logTargets['trm']) $createdMsgs[] = ProjectCommMailTrm::create($payload);

                // 3: Save attachments to storage + link them to each created msg
                if (!empty($attachments)) {
                    foreach ($createdMsgs as $msg) {
                        $type = $msg->getTable(); // rfi/rfc/ms/mts/trm table
                        foreach ($attachments as $file) {
                            if (!$file || !$file->isValid()) continue;
                            $safeName = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
                            $ext = $file->getClientOriginalExtension();
                            $finalName = $safeName . '-' . now()->format('YmdHis') . '-' . Str::random(6) . ($ext ? ".{$ext}" : '');
                            $path = "project-comm/{$project->id}/{$type}/{$msg->id}/{$finalName}";
                            Storage::disk('public')->putFileAs(dirname($path), $file, basename($path));

                            ProjectCommAttachment::create([
                                'message_table' => $type,
                                'message_id' => $msg->id,
                                'original_name' => $file->getClientOriginalName(),
                                'mime' => $file->getMimeType(),
                                'size' => $file->getSize(),
                                'storage_disk' => 'public',
                                'path' => $path,
                                'url' => Storage::disk('public')->url($path),
                            ]);
                        }
                    }
                }
            } catch (\Throwable $e) {
                $errors[] = "{$p->email}: " . $e->getMessage();
            }
        }

        if ($sent > 0 && empty($errors)) {
            return back()->with('success', "Uspešno poslato {$sent} email(ova).");
        }
        if ($sent > 0) {
            return back()->with('warning', "Poslato {$sent} email(ova). Greške: " . implode(' | ', $errors));
        }
        return back()->with('error', 'Nijedan email nije poslat. ' . implode(' | ', $errors));
    }
}

