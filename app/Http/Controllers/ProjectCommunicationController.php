<?php

namespace App\Http\Controllers;

use App\Models\CommunicationPlan;
use App\Models\Project;
use App\Models\ProjectCommAttachment;
use App\Models\ProjectCommMailMts;
use App\Models\ProjectCommMailMs;
use App\Models\ProjectCommMailObavestenja;
use App\Models\ProjectCommMailTd;
use App\Models\ProjectCommMailDopisi;
use App\Models\ProjectCommMailRfc;
use App\Models\ProjectCommMailRfi;
use App\Models\ProjectCommMailTrm;
use App\Services\MailService;
use Google\Service\Drive as GoogleServiceDrive;
use Google\Service\Drive\DriveFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ProjectCommunicationController extends Controller
{
    private function tableExists(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function cols(string $table, array $cols): array
    {
        $out = [];
        foreach ($cols as $c) {
            try {
                if (Schema::hasColumn($table, $c)) $out[] = $c;
            } catch (\Throwable $e) {
                // ignore
            }
        }
        return $out;
    }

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

        // Base folders for Drive picking (4.0 Izvođenje)
        $driveBases = [
            '4.0 Izvođenje',
            '4.0 Izvodjenje',
        ];

        // Lists (latest 50 each) + eager attachments.
        // Guard for environments where migrations haven't been run yet.
        $rfi = $this->tableExists('project_comm_mail_rfi')
            ? ProjectCommMailRfi::query()->where('project_id', $project->id)->latest()->with('attachments')->limit(50)->get()
            : collect();
        $rfc = $this->tableExists('project_comm_mail_rfc')
            ? ProjectCommMailRfc::query()->where('project_id', $project->id)->latest()->with('attachments')->limit(50)->get()
            : collect();
        $ms = $this->tableExists('project_comm_mail_ms')
            ? ProjectCommMailMs::query()->where('project_id', $project->id)->latest()->with('attachments')->limit(50)->get()
            : collect();
        $mts = $this->tableExists('project_comm_mail_mts')
            ? ProjectCommMailMts::query()->where('project_id', $project->id)->latest()->with('attachments')->limit(50)->get()
            : collect();
        $trm = $this->tableExists('project_comm_mail_trm')
            ? ProjectCommMailTrm::query()->where('project_id', $project->id)->latest()->with('attachments')->limit(50)->get()
            : collect();

        $obavestenja = $this->tableExists('project_comm_mail_obavestenja')
            ? ProjectCommMailObavestenja::query()->where('project_id', $project->id)->latest()->with('attachments')->limit(50)->get()
            : collect();
        $dopisi = $this->tableExists('project_comm_mail_dopisi')
            ? ProjectCommMailDopisi::query()->where('project_id', $project->id)->latest()->with('attachments')->limit(50)->get()
            : collect();
        $td = $this->tableExists('project_comm_mail_td')
            ? ProjectCommMailTd::query()->where('project_id', $project->id)->latest()->with('attachments')->limit(50)->get()
            : collect();

        return view('projects.communication.mail', compact(
            'project',
            'matrixPeople',
            'driveBases',
            'rfi',
            'rfc',
            'ms',
            'mts',
            'trm',
            'obavestenja',
            'dopisi',
            'td'
        ));
    }

    private function getDriveServiceForProject(Project $project): GoogleServiceDrive
    {
        /** @var \App\Http\Controllers\GoogleAuthController $ga */
        $ga = app()->make(\App\Http\Controllers\GoogleAuthController::class);
        return $ga->getDriveServiceForProject($project);
    }

    private function getOrCreateFolderId(GoogleServiceDrive $service, string $path, string $parentId, bool $create): ?string
    {
        $parts = array_filter(explode('/', trim($path, '/')), fn ($s) => strlen(trim($s)) > 0);
        $currentParent = $parentId ?: 'root';

        foreach ($parts as $part) {
            $query = sprintf(
                "mimeType='application/vnd.google-apps.folder' and name='%s' and '%s' in parents and trashed=false",
                addslashes($part),
                $currentParent
            );
            $folders = $service->files->listFiles([
                'q' => $query,
                'spaces' => 'drive',
                'fields' => 'files(id, name)',
                'pageSize' => 1,
            ]);

            if (count($folders->files) > 0) {
                $currentParent = $folders->files[0]->id;
            } else {
                if (!$create) return null;
                $folder = $service->files->create(new DriveFile([
                    'name' => $part,
                    'mimeType' => 'application/vnd.google-apps.folder',
                    'parents' => [$currentParent],
                ]), ['fields' => 'id']);
                $currentParent = $folder->id;
            }
        }

        return $currentParent;
    }

    public function driveList(Project $project, Request $request)
    {
        if (!Auth::check()) abort(403);
        if (!$this->userCanAccess($project)) abort(403);

        $path = trim((string) $request->query('path', ''), '/');
        if ($path === '') return response()->json(['dirs' => [], 'files' => []]);

        $service = $this->getDriveServiceForProject($project);
        $rootId = $project->google_folder_id ?? 'root';
        $folderId = $this->getOrCreateFolderId($service, $path, $rootId, false);
        if (!$folderId) return response()->json(['dirs' => [], 'files' => []]);

        $dirsResp = $service->files->listFiles([
            'q' => sprintf("mimeType='application/vnd.google-apps.folder' and '%s' in parents and trashed=false", $folderId),
            'fields' => 'files(id,name)',
            'pageSize' => 200,
        ]);
        $filesResp = $service->files->listFiles([
            'q' => sprintf("'%s' in parents and trashed=false", $folderId),
            'fields' => 'files(id,name,webViewLink,mimeType)',
            'pageSize' => 200,
        ]);

        $dirs = [];
        foreach ($dirsResp->getFiles() as $f) $dirs[] = ['id' => $f->id, 'name' => $f->name];
        $files = [];
        foreach ($filesResp->getFiles() as $f) {
            if (($f->mimeType ?? '') === 'application/vnd.google-apps.folder') continue;
            $files[] = ['id' => $f->id, 'name' => $f->name, 'url' => $f->webViewLink];
        }

        return response()->json(['dirs' => $dirs, 'files' => $files]);
    }

    private function listKeyToDriveBaseFolder(string $key): string
    {
        return match ($key) {
            'ms' => '2.0 Komunikacija/2.01 IZLAZ/2.01.02 Podnesci materijala ( MS )',
            'mts' => '2.0 Komunikacija/2.03 IZLAZ/2.01.03 Metodologija radova ( MTS )',
            'rfi' => '2.0 Komunikacija/2.04 IZLAZ/2.01.03 Upit za informaciju ( RFI )',
            'rfc' => '2.0 Komunikacija/2.05 IZLAZ/2.01.03 Upit za informaciju ( RFC )',
            'trm' => '2.0 Komunikacija/2.06 IZLAZ/2.01.03 Upit za informaciju ( TRM )',
            'obavestenja' => '2.0 Komunikacija/2.01 IZLAZ/2.01.01 Obaveštenja',
            'dopisi' => '2.0 Komunikacija/2.01 IZLAZ/2.01.07 Dopisi',
            'td' => '2.0 Komunikacija/2.01 IZLAZ/2.01.08 Tehnička dokumentacija ( TD )',
            default => '2.0 Komunikacija',
        };
    }

    private function uploadToDrive(Project $project, string $folderPath, \Illuminate\Http\UploadedFile $file): array
    {
        $service = $this->getDriveServiceForProject($project);
        $rootId = $project->google_folder_id ?? 'root';
        $folderId = $this->getOrCreateFolderId($service, $folderPath, $rootId, true);
        if (!$folderId) {
            throw new \RuntimeException('Ne mogu da napravim/pročitam Drive folder: ' . $folderPath);
        }

        $fileName = $file->getClientOriginalName();
        $mimeType = $file->getMimeType();
        $content = file_get_contents($file->getRealPath());

        $fileMetadata = new DriveFile([
            'name' => $fileName,
            'parents' => [$folderId],
        ]);

        $created = $service->files->create($fileMetadata, [
            'data' => $content,
            'mimeType' => $mimeType,
            'uploadType' => 'multipart',
            'fields' => 'id, webViewLink, name',
        ]);

        return [
            'id' => $created->id,
            'name' => $created->name,
            'webViewLink' => $created->webViewLink,
            'folder_id' => $folderId,
        ];
    }

    private function computeSeqFor(Project $project, string $listKey): string
    {
        $n = match ($listKey) {
            'obavestenja' => ProjectCommMailObavestenja::where('project_id', $project->id)->count(),
            'dopisi' => ProjectCommMailDopisi::where('project_id', $project->id)->count(),
            'td' => ProjectCommMailTd::where('project_id', $project->id)->count(),
            default => null,
        };
        if ($n === null) return '';
        return str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT);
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
            'drive_doc_ids' => 'nullable|array',
            'drive_doc_ids.*' => 'string|max:128',
            'log_rfi' => 'nullable|boolean',
            'log_rfc' => 'nullable|boolean',
            'log_ms' => 'nullable|boolean',
            'log_mts' => 'nullable|boolean',
            'log_trm' => 'nullable|boolean',
            'log_obavestenja' => 'nullable|boolean',
            'log_dopisi' => 'nullable|boolean',
            'log_td' => 'nullable|boolean',
            'attachments' => 'nullable',
            'attachments.*' => 'file|max:20480',
        ]);

        $logTargets = [
            'rfi' => (bool) ($data['log_rfi'] ?? false),
            'rfc' => (bool) ($data['log_rfc'] ?? false),
            'ms'  => (bool) ($data['log_ms'] ?? false),
            'mts' => (bool) ($data['log_mts'] ?? false),
            'trm' => (bool) ($data['log_trm'] ?? false),
            'obavestenja' => (bool) ($data['log_obavestenja'] ?? false),
            'dopisi' => (bool) ($data['log_dopisi'] ?? false),
            'td' => (bool) ($data['log_td'] ?? false),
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

        // Picked drive docs (from 4.0 Izvođenje): store as links + append to body
        $pickedDriveLinks = [];
        $pickedDocIds = array_values(array_unique(array_filter((array)($data['drive_doc_ids'] ?? []))));
        if (!empty($pickedDocIds)) {
            $service = $this->getDriveServiceForProject($project);
            foreach ($pickedDocIds as $fid) {
                try {
                    $f = $service->files->get($fid, ['fields' => 'id,name,webViewLink']);
                    if ($f && $f->webViewLink) {
                        $pickedDriveLinks[] = ['id' => $f->id, 'name' => $f->name, 'url' => $f->webViewLink];
                    }
                } catch (\Throwable $e) {
                    // ignore
                }
            }
        }

        $bodyFinal = (string) $data['body'];
        if (!empty($pickedDriveLinks)) {
            $bodyFinal .= "\n\nDokumentacija (Drive, 4.0 Izvođenje):\n";
            foreach ($pickedDriveLinks as $l) {
                $bodyFinal .= "- {$l['name']}: {$l['url']}\n";
            }
        }

        foreach ($toRecipients as $p) {
            try {
                // 1: Send email (1 per recipient)
                $ccForThisTo = array_values(array_filter($ccEmailsAll, fn ($e) => $e !== $p->email));
                $mailService->sendUpit($sender, $p->email, $data['subject'], $bodyFinal, $attachments, $ccForThisTo);
                $sent++;

                // 2: Persist to selected lists
                $payload = [
                    'project_id' => $project->id,
                    'sent_by' => $sender->id,
                    'to_email' => $p->email,
                    'to_name' => $p->name,
                    'to_position' => $p->position,
                    'subject' => $data['subject'],
                    'body' => $bodyFinal,
                    'meta' => [
                        'communication_plan_id' => $p->id,
                        'company_name' => $p->company_name,
                        'inactive' => (bool) $p->inactive,
                        'cc' => $ccForThisTo,
                    ],
                ];

                $createdMsgs = [];
                if ($logTargets['rfi'] && $this->tableExists('project_comm_mail_rfi')) $createdMsgs[] = ProjectCommMailRfi::create($payload);
                if ($logTargets['rfc'] && $this->tableExists('project_comm_mail_rfc')) $createdMsgs[] = ProjectCommMailRfc::create($payload);
                if ($logTargets['ms'] && $this->tableExists('project_comm_mail_ms')) $createdMsgs[] = ProjectCommMailMs::create($payload);
                if ($logTargets['mts'] && $this->tableExists('project_comm_mail_mts')) $createdMsgs[] = ProjectCommMailMts::create($payload);
                if ($logTargets['trm'] && $this->tableExists('project_comm_mail_trm')) $createdMsgs[] = ProjectCommMailTrm::create($payload);
                if ($logTargets['obavestenja'] && $this->tableExists('project_comm_mail_obavestenja')) $createdMsgs[] = ProjectCommMailObavestenja::create($payload);
                if ($logTargets['dopisi'] && $this->tableExists('project_comm_mail_dopisi')) $createdMsgs[] = ProjectCommMailDopisi::create($payload);
                if ($logTargets['td'] && $this->tableExists('project_comm_mail_td')) $createdMsgs[] = ProjectCommMailTd::create($payload);

                if (empty($createdMsgs)) {
                    throw new \RuntimeException('Liste za evidenciju nisu dostupne (migracije nisu puštene).');
                }

                // 3a) Save picked drive docs as attachment-links in DB
                if (!empty($pickedDriveLinks) && $this->tableExists('project_comm_attachments')) {
                    foreach ($createdMsgs as $msg) {
                        $type = $msg->getTable();
                        foreach ($pickedDriveLinks as $l) {
                            $row = [
                                'message_table' => $type,
                                'message_id' => $msg->id,
                                'original_name' => $l['name'] ?? 'Drive dokument',
                                'url' => $l['url'] ?? null,
                            ];
                            if ($this->cols('project_comm_attachments', ['source'])) $row['source'] = 'drive_pick';
                            if ($this->cols('project_comm_attachments', ['drive_file_id'])) $row['drive_file_id'] = $l['id'] ?? null;
                            ProjectCommAttachment::create($row);
                        }
                    }
                }

                // 3b) Upload local attachments to Drive in target folder based on list.
                if (!empty($attachments) && $this->tableExists('project_comm_attachments')) {
                    // pick first selected list as drive target
                    $listKey = collect($logTargets)->filter()->keys()->first() ?: 'rfi';
                    $baseFolder = $this->listKeyToDriveBaseFolder((string)$listKey);
                    $seq = in_array($listKey, ['obavestenja','dopisi','td'], true) ? $this->computeSeqFor($project, $listKey) : '';
                    $driveFolder = $seq ? trim($baseFolder . '/' . $seq, '/') : $baseFolder;

                    foreach ($createdMsgs as $msg) {
                        $type = $msg->getTable();
                        foreach ($attachments as $file) {
                            if (!$file || !$file->isValid()) continue;
                            try {
                                $up = $this->uploadToDrive($project, $driveFolder, $file);
                                $row = [
                                    'message_table' => $type,
                                    'message_id' => $msg->id,
                                    'original_name' => $file->getClientOriginalName(),
                                    'mime' => $file->getMimeType(),
                                    'size' => $file->getSize(),
                                    'url' => $up['webViewLink'] ?? null,
                                ];
                                if ($this->cols('project_comm_attachments', ['source'])) $row['source'] = 'drive';
                                if ($this->cols('project_comm_attachments', ['drive_file_id'])) $row['drive_file_id'] = $up['id'] ?? null;
                                if ($this->cols('project_comm_attachments', ['drive_folder_id'])) $row['drive_folder_id'] = $up['folder_id'] ?? null;
                                ProjectCommAttachment::create($row);
                            } catch (\Throwable $e) {
                                $row = [
                                    'message_table' => $type,
                                    'message_id' => $msg->id,
                                    'original_name' => $file->getClientOriginalName(),
                                    'mime' => $file->getMimeType(),
                                    'size' => $file->getSize(),
                                    'url' => null,
                                ];
                                if ($this->cols('project_comm_attachments', ['source'])) $row['source'] = 'local';
                                ProjectCommAttachment::create($row);
                            }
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

