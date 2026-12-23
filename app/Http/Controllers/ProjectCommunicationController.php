<?php

namespace App\Http\Controllers;

use App\Models\CommunicationPlan;
use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use App\Models\ProjectCommAttachment;
use App\Models\ProjectCommExcelRow;
use App\Models\ProjectCommExcelUpit;
use App\Models\ProjectCommMailComment;
use App\Models\ProjectFolder;
use App\Models\ProjectCommMailMts;
use App\Models\ProjectCommMailMs;
use App\Models\ProjectCommMailObavestenja;
use App\Models\ProjectCommMailTd;
use App\Models\ProjectCommMailDopunskePonude;
use App\Models\ProjectCommMailDopisi;
use App\Models\ProjectCommMailRfc;
use App\Models\ProjectCommMailRfi;
use App\Models\ProjectCommMailTrm;
use App\Models\User;
use App\Notifications\ProjectCommManualEntryNotification;
use App\Services\MailService;
use App\Services\Ponude\GmailUpitReplyService;
use App\Support\NotificationSubscriptions;
use App\Support\TechnicalDirectorRoles;
use Illuminate\Support\Facades\Log;
use Google\Service\Drive as GoogleServiceDrive;
use Google\Service\Drive\DriveFile;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use App\Http\Adapter\ProjectStorage;
use App\Support\ProjectFolderAccess;

class ProjectCommunicationController extends Controller
{
    private function resolveProjectDriveRootId(Project $project): ?string
    {
        $rootId = trim((string) ($project->google_folder_id ?? ''));
        if ($rootId !== '') {
            return $rootId;
        }

        // Fallback: use mapped project folder root from documentation structure if available.
        $mappedRoot = ProjectFolder::query()
            ->where('project_id', $project->id)
            ->whereNotNull('google_folder_id')
            ->whereHas('structureFolder', function ($q) {
                $q->where('path', '');
            })
            ->value('google_folder_id');

        if (!empty($mappedRoot)) {
            return (string) $mappedRoot;
        }

        $anyMapped = ProjectFolder::query()
            ->where('project_id', $project->id)
            ->whereNotNull('google_folder_id')
            ->value('google_folder_id');

        return $anyMapped ? (string) $anyMapped : null;
    }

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

    private function normalizeStatus(?string $status): string
    {
        $s = Str::of((string) $status)->lower()->trim()->toString();
        return match ($s) {
            'draft', 'nacrt', 'cekaj_odobrenje', 'čekaj_odobrenje' => 'draft',
            'poslato' => 'poslato',
            'u_toku', 'u toku', 'utoku' => 'u_toku',
            'potvrdjeno', 'potvrđeno', 'potvrdjeno ' => 'potvrdjeno',
            default => 'poslato',
        };
    }

    private function normalizeDocType(?string $type): string
    {
        $t = Str::of((string) $type)->lower()->trim()->toString();
        return match ($t) {
            'pitanje' => 'pitanje',
            'odgovor' => 'odgovor',
            'izvestaj', 'izveštaj' => 'izvestaj',
            default => 'pitanje',
        };
    }

    private function listKeyToLabel(string $listKey): string
    {
        return match ($listKey) {
            'rfi' => 'RFI',
            'rfc' => 'RFC',
            'ms' => 'MS',
            'mts' => 'MTS',
            'trm' => 'TRM',
            'obavestenja' => 'Obavestenja',
            'dopisi' => 'Dopisi',
            'td' => 'TD',
            'dopunske_ponude' => 'Dopunske ponude',
            default => strtoupper($listKey),
        };
    }

    private function listKeyToTable(string $listKey): ?string
    {
        return match ($listKey) {
            'rfi' => 'project_comm_mail_rfi',
            'rfc' => 'project_comm_mail_rfc',
            'ms' => 'project_comm_mail_ms',
            'mts' => 'project_comm_mail_mts',
            'trm' => 'project_comm_mail_trm',
            'obavestenja' => 'project_comm_mail_obavestenja',
            'dopisi' => 'project_comm_mail_dopisi',
            'td' => 'project_comm_mail_td',
            'dopunske_ponude' => 'project_comm_mail_dopunske_ponude',
            default => null,
        };
    }

    /**
     * Upis poruke u označene liste evidencije (RFI/RFC/…).
     *
     * @param  array<string, bool>  $logTargets
     * @param  list<string>  $ccEmails
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $extraMeta
     * @return list<\Illuminate\Database\Eloquent\Model>
     */
    private function persistCommMailLists(
        Project $project,
        User $sender,
        object $recipient,
        string $subject,
        string $body,
        array $logTargets,
        string $statusInput,
        $reminderAt,
        array $ccEmails = [],
        array $data = [],
        array $extraMeta = [],
    ): array {
        $meta = array_merge([
            'communication_plan_id' => $recipient->id ?? null,
            'company_name' => $recipient->company_name ?? null,
            'inactive' => (bool) ($recipient->inactive ?? false),
            'cc' => $ccEmails,
        ], $extraMeta);

        if ((bool) ($data['dopunska_ponuda'] ?? false)) {
            $meta['dopunska_ponuda'] = true;
        }
        $dinIds = collect($data['dinamika_ids'] ?? [])
            ->map(fn ($v) => (int) $v)
            ->filter(fn ($v) => $v > 0)
            ->unique()
            ->values()
            ->all();
        if ($dinIds !== []) {
            $meta['dinamika_ids'] = $dinIds;
        }
        if (($logTargets['ms'] ?? false) && ! empty($data['ms_group'])) {
            $meta['ms_group'] = (string) $data['ms_group'];
        }
        if ($reminderAt) {
            $meta['reminder_at'] = $reminderAt->toDateString();
        }

        $payloadBase = [
            'project_id' => $project->id,
            'sent_by' => $sender->id,
            'to_email' => $recipient->email,
            'to_name' => $recipient->name,
            'to_position' => $recipient->position,
            'subject' => $subject,
            'body' => $body,
            'meta' => $meta,
        ];

        $mkPayloadFor = function (string $table) use ($payloadBase, $statusInput, $reminderAt) {
            $row = $payloadBase;
            try {
                if (Schema::hasColumn($table, 'status')) {
                    $row['status'] = $statusInput;
                }
                if (Schema::hasColumn($table, 'reminder_at')) {
                    $row['reminder_at'] = $reminderAt;
                }
            } catch (\Throwable $e) {
                // ignore
            }

            return $row;
        };

        $createdMsgs = [];
        if (($logTargets['rfi'] ?? false) && $this->tableExists('project_comm_mail_rfi')) {
            $createdMsgs[] = ProjectCommMailRfi::create($mkPayloadFor('project_comm_mail_rfi'));
        }
        if (($logTargets['rfc'] ?? false) && $this->tableExists('project_comm_mail_rfc')) {
            $createdMsgs[] = ProjectCommMailRfc::create($mkPayloadFor('project_comm_mail_rfc'));
        }
        if (($logTargets['ms'] ?? false) && $this->tableExists('project_comm_mail_ms')) {
            $createdMsgs[] = ProjectCommMailMs::create($mkPayloadFor('project_comm_mail_ms'));
        }
        if (($logTargets['mts'] ?? false) && $this->tableExists('project_comm_mail_mts')) {
            $createdMsgs[] = ProjectCommMailMts::create($mkPayloadFor('project_comm_mail_mts'));
        }
        if (($logTargets['trm'] ?? false) && $this->tableExists('project_comm_mail_trm')) {
            $createdMsgs[] = ProjectCommMailTrm::create($mkPayloadFor('project_comm_mail_trm'));
        }
        if (($logTargets['obavestenja'] ?? false) && $this->tableExists('project_comm_mail_obavestenja')) {
            $createdMsgs[] = ProjectCommMailObavestenja::create($mkPayloadFor('project_comm_mail_obavestenja'));
        }
        if (($logTargets['dopisi'] ?? false) && $this->tableExists('project_comm_mail_dopisi')) {
            $createdMsgs[] = ProjectCommMailDopisi::create($mkPayloadFor('project_comm_mail_dopisi'));
        }
        if (($logTargets['td'] ?? false) && $this->tableExists('project_comm_mail_td')) {
            $createdMsgs[] = ProjectCommMailTd::create($mkPayloadFor('project_comm_mail_td'));
        }
        if (($logTargets['dopunske_ponude'] ?? false) && $this->tableExists('project_comm_mail_dopunske_ponude')) {
            $createdMsgs[] = ProjectCommMailDopunskePonude::create($mkPayloadFor('project_comm_mail_dopunske_ponude'));
        }

        if ($createdMsgs === []) {
            throw new \RuntimeException('Liste za evidenciju nisu dostupne (migracije nisu puštene).');
        }

        return $createdMsgs;
    }

    /**
     * Odobri draft i pošalji Gmail (iz liste evidencije).
     */
    public function approveAndSend(Project $project, string $list, int $mail)
    {
        if (! Auth::check()) {
            abort(403);
        }
        if (! $this->userCanAccess($project)) {
            abort(403, 'Nemate pristup komunikaciji za ovaj projekat.');
        }

        $row = $this->commMailForReplies($project, $list, $mail);
        $status = $this->normalizeStatus((string) ($row->status ?? ''));
        if ($status !== 'draft') {
            return back()->with('error', 'Ova poruka nije draft (već je poslata ili nije na čekanju odobrenja).');
        }

        $sender = Auth::user();
        if (empty($sender->google_refresh_token)) {
            return back()->with('error', 'Korisnik nema povezan Gmail nalog. Molimo povežite Gmail nalog u profilu.');
        }

        $toEmail = trim((string) ($row->to_email ?? ''));
        if ($toEmail === '' || ! filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error', 'Draft nema validnu email adresu primaoca.');
        }

        $meta = is_array($row->meta) ? $row->meta : [];
        $cc = [];
        foreach ((array) ($meta['cc'] ?? []) as $email) {
            $email = trim((string) $email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && $email !== $toEmail) {
                $cc[] = $email;
            }
        }
        $cc = array_values(array_unique($cc));

        $attachments = [];
        if (method_exists($row, 'attachments')) {
            $row->loadMissing('attachments');
            foreach ($row->attachments as $att) {
                $path = (string) ($att->path ?? '');
                if ($path !== '' && is_file($path)) {
                    $attachments[] = [
                        'path' => $path,
                        'name' => (string) ($att->original_name ?? basename($path)),
                        'mime' => null,
                    ];
                }
            }
        }

        try {
            (new MailService())->sendUpit(
                $sender,
                $toEmail,
                (string) $row->subject,
                (string) ($row->body ?? ''),
                $attachments,
                $cc,
                true
            );
        } catch (\Throwable $e) {
            return back()->with('error', 'Slanje nije uspelo: '.MailService::friendlySendError($e));
        }

        $meta['await_approval'] = false;
        $meta['approved_at'] = now()->toIso8601String();
        $meta['approved_by'] = (int) $sender->id;
        $row->status = 'poslato';
        $row->meta = $meta;
        $row->save();

        return back()->with('success', 'Draft je odobren i email je poslat na '.$toEmail.'.');
    }

    public function setStatus(Project $project, Request $request)
    {
        if (!Auth::check()) abort(403);
        if (!$this->userCanAccess($project)) abort(403);

        $data = $request->validate([
            'list' => 'required|string|max:40',
            'id' => 'required|integer|min:1',
            'status' => 'required|string|max:30',
        ]);

        $table = $this->listKeyToTable((string) $data['list']);
        if (!$table || !$this->tableExists($table) || !Schema::hasColumn($table, 'status')) {
            return response()->json(['ok' => false, 'message' => 'Status nije dostupan (migracije nisu puštene).'], 400);
        }

        $status = $this->normalizeStatus((string) $data['status']);

        try {
            $updated = DB::table($table)
                ->where('id', (int) $data['id'])
                ->where('project_id', $project->id)
                ->update(['status' => $status, 'updated_at' => now()]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 500);
        }

        if (!$updated) {
            return response()->json(['ok' => false, 'message' => 'Poruka nije pronađena.'], 404);
        }

        return response()->json(['ok' => true, 'status' => $status]);
    }

    public function setReminder(Project $project, Request $request)
    {
        if (!Auth::check()) abort(403);
        if (!$this->userCanAccess($project)) abort(403);

        $data = $request->validate([
            'list' => 'required|string|max:40',
            'id' => 'required|integer|min:1',
            'reminder_at' => 'nullable|string|max:40',
        ]);

        $table = $this->listKeyToTable((string) $data['list']);
        if (
            !$table ||
            !$this->tableExists($table) ||
            !Schema::hasColumn($table, 'reminder_at') ||
            !Schema::hasColumn($table, 'reminder_sent_at')
        ) {
            return response()->json(['ok' => false, 'message' => 'Podsetnik nije dostupan (migracije nisu puštene).'], 400);
        }

        $raw = trim((string) ($data['reminder_at'] ?? ''));
        $reminderAt = null;
        if ($raw !== '') {
            try {
                // Expecting YYYY-MM-DD from <input type="date">
                $reminderAt = \Carbon\Carbon::parse($raw)->startOfDay();
            } catch (\Throwable $e) {
                return response()->json(['ok' => false, 'message' => 'Neispravan datum.'], 422);
            }
        }

        try {
            $updated = DB::table($table)
                ->where('id', (int) $data['id'])
                ->where('project_id', $project->id)
                ->update([
                    'reminder_at' => $reminderAt,
                    'reminder_sent_at' => null, // reschedule resets sent marker
                    'updated_at' => now(),
                ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 500);
        }

        if (!$updated) {
            return response()->json(['ok' => false, 'message' => 'Poruka nije pronađena.'], 404);
        }

        return response()->json([
            'ok' => true,
            'reminder_at' => $reminderAt ? $reminderAt->toDateString() : null,
        ]);
    }

    public function storeComment(Project $project, Request $request)
    {
        if (! Auth::check()) {
            abort(403);
        }
        if (! $this->userCanAccess($project)) {
            abort(403);
        }
        if (! Schema::hasTable('project_comm_mail_comments')) {
            return response()->json(['ok' => false, 'message' => 'Komentari nisu dostupni (migracije nisu puštene).'], 400);
        }

        $data = $request->validate([
            'list' => 'required|string|max:40',
            'id' => 'required|integer|min:1',
            'body' => 'required|string|max:5000',
            'signature_name' => 'nullable|string|max:255',
        ]);

        $table = $this->listKeyToTable((string) $data['list']);
        if (! $table || ! $this->tableExists($table)) {
            return response()->json(['ok' => false, 'message' => 'Lista nije dostupna.'], 400);
        }

        $exists = DB::table($table)
            ->where('project_id', $project->id)
            ->where('id', (int) $data['id'])
            ->exists();
        if (! $exists) {
            return response()->json(['ok' => false, 'message' => 'Poruka nije pronađena.'], 404);
        }

        $user = Auth::user();
        $signature = trim((string) ($data['signature_name'] ?? ''));
        if ($signature === '') {
            $signature = trim((string) ($user->name ?? ''));
        }

        $comment = ProjectCommMailComment::create([
            'project_id' => $project->id,
            'message_table' => $table,
            'message_id' => (int) $data['id'],
            'user_id' => $user->id,
            'body' => trim((string) $data['body']),
            'signature_name' => $signature !== '' ? $signature : null,
        ]);
        $comment->load('user');

        return response()->json([
            'ok' => true,
            'comment' => $this->serializeCommComment($comment),
        ]);
    }

    public function updateComment(Project $project, ProjectCommMailComment $comment, Request $request)
    {
        if (! Auth::check()) {
            abort(403);
        }
        if (! $this->userCanAccess($project)) {
            abort(403);
        }
        if ((int) $comment->project_id !== (int) $project->id) {
            abort(404);
        }
        if (! $this->userCanEditComment($comment)) {
            return response()->json(['ok' => false, 'message' => 'Nemate pravo da menjate ovaj komentar.'], 403);
        }

        $data = $request->validate([
            'body' => 'required|string|max:5000',
            'signature_name' => 'nullable|string|max:255',
        ]);

        $signature = trim((string) ($data['signature_name'] ?? ''));
        if ($signature === '') {
            $signature = trim((string) (Auth::user()->name ?? $comment->signature_name ?? ''));
        }

        $comment->body = trim((string) $data['body']);
        $comment->signature_name = $signature !== '' ? $signature : null;
        $comment->save();
        $comment->load('user');

        return response()->json([
            'ok' => true,
            'comment' => $this->serializeCommComment($comment),
        ]);
    }

    private function userCanEditComment(ProjectCommMailComment $comment): bool
    {
        $u = Auth::user();
        if (! $u) {
            return false;
        }
        if ((int) $comment->user_id === (int) $u->id) {
            return true;
        }

        $roles = array_merge([
            'admin', 'superadmin', 'Direktor', 'direktor', 'izvrsni direktor', 'tehnicki direktor',
        ], TechnicalDirectorRoles::NAMES);

        return $u->hasAnyRole($roles) || TechnicalDirectorRoles::matches($u);
    }

    private function serializeCommComment(ProjectCommMailComment $comment): array
    {
        return [
            'id' => (int) $comment->id,
            'body' => (string) $comment->body,
            'signature_name' => $comment->displaySignature(),
            'user_id' => (int) ($comment->user_id ?? 0),
            'can_edit' => $this->userCanEditComment($comment),
            'created_at' => optional($comment->created_at)->format('d.m.Y H:i'),
            'updated_at' => optional($comment->updated_at)->format('d.m.Y H:i'),
        ];
    }

    public function uploadTypedAttachment(Project $project, Request $request)
    {
        if (!Auth::check()) abort(403);
        if (!$this->userCanAccess($project)) abort(403);

        $data = $request->validate([
            'list' => 'required|string|max:40',
            'id' => 'required|integer|min:1',
            'doc_type' => 'required|string|max:20',
            'file' => 'required|file|max:20480',
            'attachment_drive_path' => 'nullable|string|max:500',
        ]);

        $listKey = (string) $data['list'];
        $table = $this->listKeyToTable($listKey);
        if (!$table || !$this->tableExists($table)) {
            return back()->with('error', 'Lista nije dostupna (migracije nisu puštene).');
        }
        if (!$this->tableExists('project_comm_attachments')) {
            return back()->with('error', 'Prilozi nisu dostupni (migracije nisu puštene).');
        }

        $msg = DB::table($table)
            ->where('project_id', $project->id)
            ->where('id', (int) $data['id'])
            ->first();
        if (!$msg) {
            return back()->with('error', 'Poruka nije pronađena.');
        }

        $docType = $this->normalizeDocType((string) $data['doc_type']);
        $file = $request->file('file');
        if (!$file || !$file->isValid()) {
            return back()->with('error', 'Fajl nije validan.');
        }

        $customPath = $this->normalizeAttachmentDrivePath($data['attachment_drive_path'] ?? null);
        if ($customPath !== null) {
            if (! ProjectFolderAccess::canAccess(Auth::user(), $project, $customPath)) {
                return back()->with('error', 'Nemate pristup izabranom Drive folderu za prilog.');
            }
            $driveFolder = $customPath;
        } else {
            $baseFolder = $this->listKeyToDriveBaseFolder($listKey);
            $label = $this->listKeyToLabel($listKey);
            $folderKey = $label . '-' . str_pad((string) ((int) $data['id']), 4, '0', STR_PAD_LEFT);
            $typeFolder = match ($docType) {
                'odgovor' => 'ODGOVOR',
                'izvestaj' => 'IZVESTAJ',
                default => 'PITANJE',
            };
            $driveFolder = trim($baseFolder . '/' . $folderKey . '/' . $typeFolder, '/');
        }

        try {
            $up = $this->uploadToDrive($project, $driveFolder, $file);
            $row = [
                'message_table' => $table,
                'message_id' => (int) $data['id'],
                'original_name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
                // Some DBs have legacy NOT NULL path column
                'path' => '',
                'url' => $this->driveSharingUrl($up['id'] ?? null, $up['webViewLink'] ?? null),
            ];
            if ($this->cols('project_comm_attachments', ['source'])) $row['source'] = 'drive';
            if ($this->cols('project_comm_attachments', ['doc_type'])) $row['doc_type'] = $docType;
            if ($this->cols('project_comm_attachments', ['drive_file_id'])) $row['drive_file_id'] = $up['id'] ?? null;
            if ($this->cols('project_comm_attachments', ['drive_folder_id'])) $row['drive_folder_id'] = $up['folder_id'] ?? null;
            ProjectCommAttachment::create($row);
        } catch (\Throwable $e) {
            return back()->with('error', 'Greška pri upload-u: ' . $e->getMessage());
        }

        return back()->with('success', 'Prilog je dodat.');
    }

    private function userCanAccess(Project $project): bool
    {
        $u = Auth::user();
        if (!$u) return false;

        // Admin/management always
        $rolesWithFullAccess = array_values(array_unique(array_merge([
            'admin', 'superadmin', 'Direktor', 'direktor', 'izvrsni direktor', 'tehnicki direktor',
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Rukovodilac službe nabavke',
            'Rukovodilac sluzbe nabavke',
            'Rukovodilac nabavke',
        ], TechnicalDirectorRoles::NAMES)));
        if ($u->hasAnyRole($rolesWithFullAccess) || TechnicalDirectorRoles::matches($u)) {
            return true;
        }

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

    public function gmailReplies(Project $project, string $list, int $mail, GmailUpitReplyService $replies)
    {
        $row = $this->commMailForReplies($project, $list, $mail);
        $access = $this->commMailReplyAccess($row);
        if (! $access) {
            return response()->json([
                'message' => 'Odgovore iz Gmail inboxa može pregledati korisnik koji je poslao poruku ili administrator.',
            ], 403);
        }
        [$mailboxUser, $viewedAsOther] = $access;

        if (! filled($row->subject)) {
            return response()->json([
                'message' => 'Ova poruka nema sačuvan predmet, pa odgovor nije moguće pronaći.',
            ], 422);
        }

        try {
            $items = $replies->messagesForSubject(
                $mailboxUser,
                (string) $row->subject,
                $row->created_at ?? now(),
                $viewedAsOther && Auth::user()?->hasAnyRole(['admin', 'superadmin'])
            );
        } catch (\Throwable $e) {
            \Log::warning('Communication mail Gmail replies lookup failed', [
                'project_id' => $project->id,
                'list' => $list,
                'mail_id' => $row->id,
                'viewer_id' => Auth::id(),
                'mailbox_user_id' => $mailboxUser->id,
                'error' => $e->getMessage(),
            ]);

            $message = $e->getMessage();
            if ($viewedAsOther && str_contains($message, 'Gmail nalog nije povezan')) {
                $message = 'Gmail nalog korisnika koji je poslao poruku nije povezan, pa odgovori nisu dostupni.';
            }

            $payload = ['message' => $message];
            if (! $viewedAsOther) {
                $payload['reconnect_url'] = route('google.user');
            }

            return response()->json($payload, 422);
        }

        if ($viewedAsOther) {
            $items = array_map(function (array $item) {
                $item['gmail_url'] = '';

                return $item;
            }, $items);
        }

        return response()->json([
            'replies' => $items,
            'count' => count($items),
            'subject' => $row->subject,
            'viewed_as_admin' => $viewedAsOther,
            'mailbox_owner' => $viewedAsOther ? $mailboxUser->name : null,
        ]);
    }

    public function gmailReplyAttachment(Request $request, Project $project, string $list, int $mail, GmailUpitReplyService $replies)
    {
        $row = $this->commMailForReplies($project, $list, $mail);
        $access = $this->commMailReplyAccess($row);
        if (! $access) {
            abort(403, 'Prilog može otvoriti korisnik koji je poslao poruku ili administrator.');
        }
        [$mailboxUser] = $access;

        $data = $request->validate([
            'message_id' => ['required', 'string', 'max:128'],
            'attachment_id' => ['required', 'string', 'max:512'],
            'attachment_name' => ['nullable', 'string', 'max:255'],
            'attachment_mime' => ['nullable', 'string', 'max:255'],
        ]);

        $attachment = $replies->attachmentForSubject(
            $mailboxUser,
            (string) $row->subject,
            $data['message_id'],
            $data['attachment_id'],
            $data['attachment_name'] ?? null,
            $data['attachment_mime'] ?? null
        );
        $filename = str_replace(["\r", "\n", '"'], ['', '', "'"], basename($attachment['name']));

        return response($attachment['data'], 200, [
            'Content-Type' => $attachment['mime'],
            'Content-Length' => (string) $attachment['size'],
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function importGmailReplyAttachments(Request $request, Project $project, string $list, int $mail, GmailUpitReplyService $replies)
    {
        $row = $this->commMailForReplies($project, $list, $mail);
        $access = $this->commMailReplyAccess($row);
        if (! $access) {
            return response()->json([
                'message' => 'Priloge može dodati korisnik koji je poslao poruku ili administrator.',
            ], 403);
        }
        if (! $this->tableExists('project_comm_attachments')) {
            return response()->json(['message' => 'Prilozi nisu dostupni (migracije nisu puštene).'], 422);
        }

        [$mailboxUser] = $access;
        $data = $request->validate([
            'attachments' => ['required', 'array', 'min:1', 'max:10'],
            'attachments.*.message_id' => ['required', 'string', 'max:128'],
            'attachments.*.attachment_id' => ['required', 'string', 'max:512'],
            'attachments.*.name' => ['nullable', 'string', 'max:255'],
            'attachments.*.mime' => ['nullable', 'string', 'max:255'],
        ]);

        $table = $this->listKeyToTable($list);
        $label = $this->listKeyToLabel($list);
        $folderKey = $label.'-'.str_pad((string) $row->id, 4, '0', STR_PAD_LEFT);
        $driveFolder = trim($this->listKeyToDriveBaseFolder($list).'/'.$folderKey.'/ODGOVOR', '/');
        $added = 0;
        $updated = 0;

        try {
            foreach ($data['attachments'] as $selected) {
                $attachment = $replies->attachmentForSubject(
                    $mailboxUser,
                    (string) $row->subject,
                    $selected['message_id'],
                    $selected['attachment_id'],
                    $selected['name'] ?? null,
                    $selected['mime'] ?? null
                );
                if ($attachment['size'] > 20 * 1024 * 1024) {
                    throw new \RuntimeException('Prilog „'.$attachment['name'].'” je veći od 20 MB.');
                }

                $up = $this->uploadBytesToDrive(
                    $project,
                    $driveFolder,
                    $attachment['name'],
                    $attachment['mime'] ?: null,
                    $attachment['data']
                );
                $values = [
                    'original_name' => $attachment['name'],
                    'mime' => $attachment['mime'] ?: null,
                    'size' => $attachment['size'],
                    'path' => '',
                    'url' => $this->driveSharingUrl($up['id'] ?? null, $up['webViewLink'] ?? null),
                ];
                if ($this->cols('project_comm_attachments', ['source'])) {
                    $values['source'] = 'drive';
                }
                if ($this->cols('project_comm_attachments', ['doc_type'])) {
                    $values['doc_type'] = 'odgovor';
                }
                if ($this->cols('project_comm_attachments', ['drive_file_id'])) {
                    $values['drive_file_id'] = $up['id'] ?? null;
                }
                if ($this->cols('project_comm_attachments', ['drive_folder_id'])) {
                    $values['drive_folder_id'] = $up['folder_id'] ?? null;
                }

                $existing = ProjectCommAttachment::query()
                    ->where('message_table', $table)
                    ->where('message_id', $row->id)
                    ->where('original_name', $attachment['name'])
                    ->latest('id')
                    ->first();
                if ($existing) {
                    $existing->update($values);
                    $updated++;
                } else {
                    ProjectCommAttachment::create(array_merge($values, [
                        'message_table' => $table,
                        'message_id' => $row->id,
                    ]));
                    $added++;
                }
            }

            return response()->json([
                'message' => "Prilozi odgovora su sačuvani (novi: {$added}, ažurirani: {$updated}).",
                'added' => $added,
                'updated' => $updated,
            ]);
        } catch (\Throwable $e) {
            \Log::warning('Communication mail Gmail reply attachment import failed', [
                'project_id' => $project->id,
                'list' => $list,
                'mail_id' => $row->id,
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function commMailForReplies(Project $project, string $list, int $mail): \Illuminate\Database\Eloquent\Model
    {
        if (! Auth::check() || ! $this->userCanAccess($project)) {
            abort(403, 'Nemate pristup komunikaciji za ovaj projekat.');
        }

        $class = match ($list) {
            'rfi' => ProjectCommMailRfi::class,
            'rfc' => ProjectCommMailRfc::class,
            'ms' => ProjectCommMailMs::class,
            'mts' => ProjectCommMailMts::class,
            'trm' => ProjectCommMailTrm::class,
            'obavestenja' => ProjectCommMailObavestenja::class,
            'dopisi' => ProjectCommMailDopisi::class,
            'td' => ProjectCommMailTd::class,
            'dopunske_ponude' => ProjectCommMailDopunskePonude::class,
            default => null,
        };
        abort_unless($class, 404);

        return $class::query()
            ->where('project_id', $project->id)
            ->whereKey($mail)
            ->firstOrFail();
    }

    /**
     * Pošiljalac čita svoj inbox. Administrator čita isti inbox pošiljaoca, samo za predmet te poruke.
     *
     * @return array{0: User, 1: bool}|null
     */
    private function commMailReplyAccess(\Illuminate\Database\Eloquent\Model $row): ?array
    {
        $viewer = Auth::user();
        if (! $viewer) {
            return null;
        }

        $senderId = (int) ($row->sent_by ?? 0);
        if ($senderId <= 0) {
            return null;
        }
        if ($senderId === (int) $viewer->id) {
            return [$viewer, false];
        }
        if (! $viewer->hasAnyRole(['admin', 'superadmin'])) {
            return null;
        }

        $sender = User::query()->find($senderId);

        return $sender ? [$sender, true] : null;
    }

    /** Članovi matrice koji su i dalje aktivni na projektu (za izbor primaoca maila). */
    private function activeCommunicationPlanOnProject(Project $project)
    {
        return CommunicationPlan::query()
            ->where('project_id', $project->id)
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->where('inactive', false)->orWhereNull('inactive');
            });
    }

    /**
     * Normalizuje ID-jeve primaoca i, ako je označen samo CC, prebaci ih u To.
     */
    private function normalizeMailRecipientsInput(Request $request): void
    {
        $to = $this->normalizeRecipientIdList($request->input('to_recipients'));
        $cc = $this->normalizeRecipientIdList($request->input('cc_recipients'));
        if ($to === [] && $cc !== []) {
            $to = $cc;
            $cc = [];
        }
        $request->merge([
            'to_recipients' => $to,
            'cc_recipients' => $cc,
        ]);
    }

    /**
     * @return list<int>
     */
    private function normalizeRecipientIdList(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        if (is_string($raw)) {
            $raw = preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY);
        }
        if (! is_array($raw)) {
            return [];
        }

        return collect($raw)
            ->map(fn ($v) => (int) $v)
            ->filter(fn ($v) => $v > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Dinamika ID-jevi iz query stringa: niz (uklj. ugnežđen), ili jedan string "1,2,3".
     * Izbegava gubitak vrednosti kada klijent šalje više dinamika_ids[] (nekad se parsira samo poslednji).
     *
     * @param  mixed  $raw
     * @return \Illuminate\Support\Collection<int, int>
     */
    private function parseDinamikaIdsQueryValue($raw): \Illuminate\Support\Collection
    {
        $ids = collect();
        if ($raw === null || $raw === '' || $raw === []) {
            return $ids;
        }
        if (is_string($raw)) {
            foreach (preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) as $p) {
                $n = (int) $p;
                if ($n > 0) {
                    $ids->push($n);
                }
            }

            return $ids;
        }
        if (is_array($raw)) {
            foreach ($raw as $v) {
                if (is_array($v)) {
                    $ids = $ids->merge($this->parseDinamikaIdsQueryValue($v));
                } else {
                    $n = (int) $v;
                    if ($n > 0) {
                        $ids->push($n);
                    }
                }
            }
        }

        return $ids;
    }

    public function index(Project $project, Request $request)
    {
        if (!Auth::check()) {
            abort(403, 'Niste autorizovani.');
        }

        if (!$this->userCanAccess($project)) {
            abort(403, 'Nemate pristup komunikaciji za ovaj projekat.');
        }

        $matrixPeople = $this->activeCommunicationPlanOnProject($project)
            ->orderBy('company_name')
            ->orderBy('name')
            ->get();

        // Base folders for Drive picking depending on selected list(s)
        $driveBases = [
            '3.0 Projektovanje',
            '3.0 Projektovanje/',
            '4.0 Izvođenje',
            '4.0 Izvodjenje',
        ];

        // Lists (latest) + eager attachments.
        // Subject + attachment search are client-side highlight (no page reload / no server filter).
        // Guard for environments where migrations haven't been run yet.
        $searchSubject = '';
        $listLimit = 50;

        $rfi = $this->loadCommList(ProjectCommMailRfi::class, 'project_comm_mail_rfi', $project->id, $listLimit);
        $rfc = $this->loadCommList(ProjectCommMailRfc::class, 'project_comm_mail_rfc', $project->id, $listLimit);
        $ms = $this->loadCommList(ProjectCommMailMs::class, 'project_comm_mail_ms', $project->id, $listLimit);
        $mts = $this->loadCommList(ProjectCommMailMts::class, 'project_comm_mail_mts', $project->id, $listLimit);
        $trm = $this->loadCommList(ProjectCommMailTrm::class, 'project_comm_mail_trm', $project->id, $listLimit);

        $obavestenja = $this->loadCommList(ProjectCommMailObavestenja::class, 'project_comm_mail_obavestenja', $project->id, $listLimit);
        $dopisi = $this->loadCommList(ProjectCommMailDopisi::class, 'project_comm_mail_dopisi', $project->id, $listLimit);
        $td = $this->loadCommList(ProjectCommMailTd::class, 'project_comm_mail_td', $project->id, $listLimit);
        $dopunskePonude = $this->loadCommList(ProjectCommMailDopunskePonude::class, 'project_comm_mail_dopunske_ponude', $project->id, $listLimit);

        $mailPrefillSubject = 'Komunikacija — '.$project->name;
        $mailPrefillBody = '';
        $mailPrefillFromDinamika = false;
        $dinamikaVezaForMail = collect();

        // Dopunska ponuda mod — slanje ponude investitoru za dopunske radove ide
        // preko Komunikacije (mail). Učitavamo sve stavke dinamike na projektu koje
        // su označene kao "dopunska_ponuda" i nudimo ih kao checkbox listu za vezivanje.
        $dopunskaPonudaMode = (bool) $request->boolean('dopunska_ponuda');
        $dopunskaPonudaStavke = collect();
        $preselectedDinamikaIds = [];

        if ($dopunskaPonudaMode) {
            $preselectedDinamikaIds = $this->parseDinamikaIdsQueryValue($request->query('dinamika_ids'))
                ->unique()
                ->values()
                ->all();

            $dopunskaPonudaStavke = DinamikaIzvodjenja::query()
                ->where('project_id', $project->id)
                ->where('dopunska_ponuda', true)
                ->with(['grupaRadova:id,sifra,naziv', 'vrstaRadova:id,sifra,naziv', 'pozicijaRadova:id,sifra,naziv'])
                ->orderByDesc('verzija_br')
                ->orderByDesc('id')
                ->get();

            $pref = $this->dopunskaPonudaPrefillForMail($project, $dopunskaPonudaStavke, $preselectedDinamikaIds);
            $mailPrefillSubject = $pref['subject'];
            $mailPrefillBody = $pref['body'];
            $mailPrefillFromDinamika = true;
        } else {
            $idsFromQuery = $this->parseDinamikaIdsQueryValue($request->query('dinamika_ids'));
            if ($request->filled('dinamika_id')) {
                $idsFromQuery->prepend((int) $request->query('dinamika_id'));
            }
            $idsFromQuery = $idsFromQuery
                ->filter(fn ($v) => $v > 0)
                ->unique()
                ->values()
                ->all();

            if (!empty($idsFromQuery)) {
                $loaded = DinamikaIzvodjenja::query()
                    ->where('project_id', $project->id)
                    ->whereIn('id', $idsFromQuery)
                    ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova', 'planUgovaranja.poslovniPartner'])
                    ->get();

                $order = array_flip($idsFromQuery);
                $dinamikaVezaForMail = $loaded
                    ->sortBy(fn ($d) => $order[$d->id] ?? 9999)
                    ->values();

                if ($dinamikaVezaForMail->isNotEmpty()) {
                    if ($dinamikaVezaForMail->count() === 1) {
                        $pref = $this->dinamikaInquiryPrefillForMail($project, $dinamikaVezaForMail->first());
                    } else {
                        $pref = $this->dinamikaMultiInquiryPrefillForMail($project, $dinamikaVezaForMail);
                    }
                    $mailPrefillSubject = $pref['subject'];
                    $mailPrefillBody = $pref['body'];
                    $mailPrefillFromDinamika = true;
                }
            }
        }

        if (!$dopunskaPonudaMode && $dinamikaVezaForMail->isEmpty()) {
            $oldIds = collect((array) old('dinamika_ids', []))
                ->map(fn ($v) => (int) $v)
                ->filter(fn ($v) => $v > 0)
                ->unique()
                ->values()
                ->all();
            if (!empty($oldIds)) {
                $loadedOld = DinamikaIzvodjenja::query()
                    ->where('project_id', $project->id)
                    ->whereIn('id', $oldIds)
                    ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova', 'planUgovaranja.poslovniPartner'])
                    ->get();
                if ($loadedOld->isNotEmpty()) {
                    $orderOld = array_flip($oldIds);
                    $dinamikaVezaForMail = $loadedOld
                        ->sortBy(fn ($d) => $orderOld[$d->id] ?? 9999)
                        ->values();
                }
            }
        }

        $excelUpiti = collect();
        if (Schema::hasTable('project_comm_excel_upiti')) {
            $excelUpiti = ProjectCommExcelUpit::query()
                ->where('project_id', $project->id)
                ->with(['rows', 'user:id,name'])
                ->latest()
                ->limit(40)
                ->get();
        }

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
            'td',
            'dopunskePonude',
            'mailPrefillSubject',
            'mailPrefillBody',
            'mailPrefillFromDinamika',
            'dopunskaPonudaMode',
            'dopunskaPonudaStavke',
            'preselectedDinamikaIds',
            'dinamikaVezaForMail',
            'searchSubject',
            'excelUpiti'
        ));
    }

    /**
     * Učitaj jednu listu komunikacije, opciono filtriranu po predmetu i/ili imenu priloga.
     *
     * @param  class-string  $modelClass
     */
    private function loadCommList(
        string $modelClass,
        string $table,
        int $projectId,
        int $limit,
        string $searchSubject = '',
        string $searchAttachment = ''
    ): \Illuminate\Support\Collection {
        if (! $this->tableExists($table)) {
            return collect();
        }

        $with = ['attachments', 'sender'];
        if (Schema::hasTable('project_comm_mail_comments')) {
            $with[] = 'comments.user';
        }

        $query = $modelClass::query()
            ->where('project_id', $projectId)
            ->latest()
            ->with($with);

        if ($searchSubject !== '') {
            $like = '%'.$searchSubject.'%';
            $query->where('subject', 'like', $like);
        }

        if ($searchAttachment !== '') {
            $like = '%'.$searchAttachment.'%';
            $query->whereHas('attachments', function ($q) use ($like, $table) {
                $q->where('message_table', $table)
                    ->where(function ($inner) use ($like) {
                        $inner->where('original_name', 'like', $like);
                        if ($this->cols('project_comm_attachments', ['path'])) {
                            $inner->orWhere('path', 'like', $like);
                        }
                    });
            });
        }

        return $query->limit($limit)->get();
    }

    /**
     * Prefill subject/body za "Dopunska ponuda" mod – slanje ponude Investitoru preko Komunikacije.
     *
     * @return array{subject: string, body: string}
     */
    private function dopunskaPonudaPrefillForMail(Project $project, \Illuminate\Support\Collection $stavke, array $preselectedIds): array
    {
        $selected = $stavke->whereIn('id', $preselectedIds);
        if ($selected->isEmpty()) {
            $selected = $stavke; // fallback – ako ništa nije preselektovano, koristimo sve dopunske
        }

        $subject = 'Ponuda za dopunske radove — '.$project->name;
        if (Str::length($subject) > 180) {
            $subject = Str::limit($subject, 177, '…');
        }

        $lines = [
            'Poštovani,',
            '',
            'U prilogu Vam šaljemo ponudu za dopunske radove na projektu „'.$project->name.'”.',
            '',
            'Dopunski radovi (stavke iz dinamike izvođenja):',
        ];

        foreach ($selected as $din) {
            $kategorije = trim(implode(' / ', array_filter([
                $din->grupaRadova ? ($din->grupaRadova->sifra.' '.$din->grupaRadova->naziv) : null,
                $din->vrstaRadova ? ($din->vrstaRadova->sifra.' '.$din->vrstaRadova->naziv) : null,
                $din->pozicijaRadova ? ($din->pozicijaRadova->sifra.' '.Str::limit($din->pozicijaRadova->naziv, 80)) : null,
            ])));
            $opis = trim((string) ($din->opis_radova ?? ''));
            $opisShort = $opis !== '' ? Str::limit($opis, 160) : ($kategorije !== '' ? $kategorije : ('Stavka #'.$din->id));

            $lines[] = '• #'.$din->id.' (v'.((int) $din->verzija_br).'): '.$opisShort;
            if ($kategorije !== '' && $opis !== '') {
                $lines[] = '   ['.$kategorije.']';
            }
        }

        $lines[] = '';
        $lines[] = 'Molimo Vas za saglasnost / povratnu informaciju u najkraćem mogućem roku.';
        $lines[] = '';
        $lines[] = 'S poštovanjem,';
        $lines[] = '';

        return [
            'subject' => $subject,
            'body' => implode("\n", $lines),
        ];
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function dinamikaInquiryPrefillForMail(Project $project, DinamikaIzvodjenja $din): array
    {
        $kategorije = implode(' / ', array_filter([
            $din->grupaRadova ? ($din->grupaRadova->sifra.' '.$din->grupaRadova->naziv) : null,
            $din->vrstaRadova ? ($din->vrstaRadova->sifra.' '.$din->vrstaRadova->naziv) : null,
            $din->pozicijaRadova ? ($din->pozicijaRadova->sifra.' '.Str::limit($din->pozicijaRadova->naziv, 80)) : null,
            $din->podpozicijaRadova ? ($din->podpozicijaRadova->sifra.' '.$din->podpozicijaRadova->naziv) : null,
        ]));

        $v = (int) ($din->verzija_br ?? 0);
        $subject = sprintf('Upit — dinamika izvođenja (v%d, stavka #%d) — %s', $v, $din->id, $project->name);
        if (Str::length($subject) > 180) {
            $subject = Str::limit($subject, 177, '…');
        }

        $lines = [
            'Poštovani,',
            '',
            'Molim odgovor u vezi sa stavkom dinamike izvođenja na projektu „'.$project->name.'”.',
            '',
            'Stavka dinamike #'.$din->id.' (verzija dinamike: '.$v.')',
        ];
        if ($kategorije !== '') {
            $lines[] = 'Kategorije: '.$kategorije;
        }
        if (trim((string) ($din->sifra_ugovaranja ?? '')) !== '') {
            $lines[] = 'Šifra ugovaranja: '.$din->sifra_ugovaranja;
        }
        $plan = $din->planUgovaranja;
        if ($plan) {
            $partnerNaziv = trim((string) ($plan->poslovniPartner?->naziv ?? ''));
            $koop = trim((string) ($plan->kooperant ?? ''));
            $izvodjac = $partnerNaziv !== '' ? $partnerNaziv : ($koop !== '' ? $koop : '—');
            $st = (string) ($plan->status ?? 'nije_ugovoreno');
            $lines[] = 'Status u planu ugovaranja: '.($st === 'ugovoreno' ? 'Ugovoreno' : 'Nije ugovoreno');
            $lines[] = 'Ugovoreni / predloženi izvođač (kooperant): '.$izvodjac;
        } else {
            $lines[] = 'Veza sa stavkom plana ugovaranja: nije povezano (nema plan_ugovaranja_id).';
        }
        $lines[] = '';
        $lines[] = 'Opis radova:';
        $lines[] = trim((string) ($din->opis_radova ?? '')) !== '' ? $din->opis_radova : '—';
        $lines[] = '';
        $poc = $din->pocetak_ir ? $din->pocetak_ir->format('d.m.Y') : '—';
        $kraj = $din->kraj_ir ? $din->kraj_ir->format('d.m.Y') : '—';
        $lines[] = 'Planirani period (IR): '.$poc.' – '.$kraj;
        $lines[] = 'Status aktivnosti: '.($din->status_aktivnosti ?? 'planirano');
        $lines[] = '';
        $lines[] = 'S poštovanjem,';
        $lines[] = '';

        return [
            'subject' => $subject,
            'body' => implode("\n", $lines),
        ];
    }

    /**
     * Predmet i telo kada se iz dinamike prosleđuje više stavki u jedan mail (opšti upit).
     *
     * @param  \Illuminate\Support\Collection<int, DinamikaIzvodjenja>  $stavke
     * @return array{subject: string, body: string}
     */
    private function dinamikaMultiInquiryPrefillForMail(Project $project, $stavke): array
    {
        $n = $stavke->count();
        $subject = sprintf('Upit — dinamika izvođenja (%d stavki) — %s', $n, $project->name);
        if (Str::length($subject) > 200) {
            $subject = Str::limit($subject, 197, '…');
        }

        $lines = [
            'Poštovani,',
            '',
            'Molim odgovor u vezi sa stavkama dinamike izvođenja na projektu „'.$project->name.'”.',
            '',
        ];

        foreach ($stavke as $din) {
            $lines = array_merge($lines, $this->dinamikaInquiryBodyBlockLines($din));
            $lines[] = '';
        }

        $lines[] = 'S poštovanjem,';
        $lines[] = '';

        return [
            'subject' => $subject,
            'body' => implode("\n", $lines),
        ];
    }

    /**
     * Jedan blok teksta za jednu stavku (koristi se u višestavčnom upitu).
     *
     * @return list<string>
     */
    private function dinamikaInquiryBodyBlockLines(DinamikaIzvodjenja $din): array
    {
        $kategorije = implode(' / ', array_filter([
            $din->grupaRadova ? ($din->grupaRadova->sifra.' '.$din->grupaRadova->naziv) : null,
            $din->vrstaRadova ? ($din->vrstaRadova->sifra.' '.$din->vrstaRadova->naziv) : null,
            $din->pozicijaRadova ? ($din->pozicijaRadova->sifra.' '.Str::limit($din->pozicijaRadova->naziv, 80)) : null,
            $din->podpozicijaRadova ? ($din->podpozicijaRadova->sifra.' '.$din->podpozicijaRadova->naziv) : null,
        ]));

        $v = (int) ($din->verzija_br ?? 0);
        $block = [
            '--- Stavka #'.$din->id.' (verzija dinamike: '.$v.') ---',
        ];
        if ($kategorije !== '') {
            $block[] = 'Kategorije: '.$kategorije;
        }
        if (trim((string) ($din->sifra_ugovaranja ?? '')) !== '') {
            $block[] = 'Šifra ugovaranja: '.$din->sifra_ugovaranja;
        }
        $plan = $din->planUgovaranja;
        if ($plan) {
            $partnerNaziv = trim((string) ($plan->poslovniPartner?->naziv ?? ''));
            $koop = trim((string) ($plan->kooperant ?? ''));
            $izvodjac = $partnerNaziv !== '' ? $partnerNaziv : ($koop !== '' ? $koop : '—');
            $st = (string) ($plan->status ?? 'nije_ugovoreno');
            $block[] = 'Status u planu ugovaranja: '.($st === 'ugovoreno' ? 'Ugovoreno' : 'Nije ugovoreno');
            $block[] = 'Ugovoreni / predloženi izvođač (kooperant): '.$izvodjac;
        } else {
            $block[] = 'Veza sa stavkom plana ugovaranja: nije povezano (nema plan_ugovaranja_id).';
        }
        $block[] = '';
        $block[] = 'Opis radova:';
        $block[] = trim((string) ($din->opis_radova ?? '')) !== '' ? $din->opis_radova : '—';
        $block[] = '';
        $poc = $din->pocetak_ir ? $din->pocetak_ir->format('d.m.Y') : '—';
        $kraj = $din->kraj_ir ? $din->kraj_ir->format('d.m.Y') : '—';
        $block[] = 'Planirani period (IR): '.$poc.' – '.$kraj;
        $block[] = 'Status aktivnosti: '.($din->status_aktivnosti ?? 'planirano');

        return $block;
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
        if (! Auth::check()) {
            abort(403);
        }
        if (! $this->userCanAccess($project)) {
            abort(403);
        }

        $path = trim((string) $request->query('path', ''), '/');
        if (str_contains($path, '..')) {
            return response()->json(['dirs' => [], 'files' => [], 'message' => 'Neispravna putanja.'], 422);
        }

        $user = Auth::user();
        if ($path !== '' && ! ProjectFolderAccess::canAccess($user, $project, $path)) {
            return response()->json([
                'dirs' => [],
                'files' => [],
                'message' => 'Nemate pristup ovom folderu.',
            ], 403);
        }

        try {
            // Same approach as project documentation browsing: use ProjectStorage disk.
            $disk = (new ProjectStorage())->getDiskForProject($project);
            $contents = collect($disk->listContents($path ?: '', false) ?? []);

            $dirs = $contents->filter(fn ($item) => $item->type() === 'dir')
                ->map(fn ($dir) => [
                    'id' => $dir->extraMetadata()['id'] ?? null,
                    'name' => basename($dir->path()),
                    'path' => $dir->path(),
                ])
                ->filter(fn (array $dir) => ProjectFolderAccess::canAccess(
                    $user,
                    $project,
                    trim((string) ($dir['path'] ?? ''), '/')
                ))
                ->values()
                ->toArray();

            $files = $contents->filter(fn ($item) => $item->type() === 'file')
                ->map(fn ($file) => [
                    'id' => $file->extraMetadata()['id'] ?? null,
                    'name' => basename($file->path()),
                    'path' => $file->path(),
                    'url' => ! empty($file->extraMetadata()['id'] ?? null)
                        ? ('https://drive.google.com/file/d/'.$file->extraMetadata()['id'].'/view')
                        : null,
                ])->values()->toArray();

            return response()->json(['dirs' => $dirs, 'files' => $files, 'path' => $path]);
        } catch (\Throwable $e) {
            return response()->json(['dirs' => [], 'files' => [], 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Kreiraj novi folder na Drive dokumentaciji projekta (AJAX iz pickera priloga).
     */
    public function driveCreateFolder(Project $project, Request $request)
    {
        if (! Auth::check()) {
            abort(403);
        }
        if (! $this->userCanAccess($project)) {
            abort(403);
        }

        $data = $request->validate([
            'parent_path' => 'nullable|string|max:1000',
            'folder_name' => 'required|string|max:180',
        ]);

        $parent = $this->normalizeAttachmentDrivePath($data['parent_path'] ?? '') ?? '';
        $name = trim(str_replace(['\\', '/'], '', (string) $data['folder_name']));
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;
        if ($name === '' || $name === '.' || $name === '..') {
            return response()->json(['ok' => false, 'message' => 'Neispravno ime foldera.'], 422);
        }

        $fullPath = $parent !== '' ? trim($parent.'/'.$name, '/') : $name;
        $user = Auth::user();

        // Samo roditelj: novi podfolder nasleđuje pristup (ne mora u access-rules / panel).
        if ($parent !== '') {
            if (! ProjectFolderAccess::canAccess($user, $project, $parent)) {
                return response()->json(['ok' => false, 'message' => 'Nemate pristup odredišnom folderu.'], 403);
            }
        } elseif (! ProjectFolderAccess::canAccess($user, $project, $fullPath)) {
            // Root: i dalje samo dozvoljena top-level imena / full-access uloge.
            return response()->json([
                'ok' => false,
                'message' => 'Nemate pravo da kreirate folder na root putanji (proveri dozvole uloge).',
            ], 403);
        }

        try {
            $disk = (new ProjectStorage())->getDiskForProject($project);
            $exists = false;
            try {
                $exists = method_exists($disk, 'directoryExists') && $disk->directoryExists($fullPath);
            } catch (\Throwable) {
                $exists = false;
            }
            if (! $exists) {
                try {
                    $parentContents = collect($disk->listContents($parent ?: '', false) ?? []);
                    $exists = $parentContents->contains(function ($item) use ($name) {
                        return $item->type() === 'dir' && basename($item->path()) === $name;
                    });
                } catch (\Throwable) {
                    $exists = false;
                }
            }
            if ($exists) {
                return response()->json([
                    'ok' => true,
                    'already_exists' => true,
                    'name' => $name,
                    'parent_path' => $parent,
                    'path' => $fullPath,
                    'message' => 'Folder već postoji.',
                ]);
            }
            $disk->makeDirectory($fullPath);
            if (class_exists(\App\Support\ProjectFolderCache::class)) {
                \App\Support\ProjectFolderCache::forget($project->id, $parent);
            }

            // Registruj putanju u strukturi (bez role/config) — da mapiranje Drive ID radi;
            // pristup i dalje nasleđuje roditelja.
            try {
                \App\Models\StructureFolder::firstOrCreate(
                    ['path' => $fullPath],
                    ['name' => $name]
                );
            } catch (\Throwable) {
                // ne blokiraj kreiranje na Drive-u ako structure insert padne
            }

            return response()->json([
                'ok' => true,
                'already_exists' => false,
                'name' => $name,
                'parent_path' => $parent,
                'path' => $fullPath,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Kreiranje foldera nije uspelo: '.$e->getMessage(),
            ], 500);
        }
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
            'dopunske_ponude' => '2.0 Komunikacija/2.01 IZLAZ/2.01.09 Dopunske ponude',
            default => '2.0 Komunikacija',
        };
    }

    /**
     * Relativna putanja unutar Drive dokumentacije projekta (bez ..).
     */
    private function normalizeAttachmentDrivePath(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $path = trim(str_replace('\\', '/', (string) $raw), '/');
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }

        return $path;
    }

    private function uploadToDrive(Project $project, string $folderPath, \Illuminate\Http\UploadedFile $file): array
    {
        $content = file_get_contents($file->getRealPath());
        if ($content === false) {
            throw new \RuntimeException('Ne mogu da pročitam prilog: '.$file->getClientOriginalName());
        }

        return $this->uploadBytesToDrive(
            $project,
            $folderPath,
            $file->getClientOriginalName(),
            $file->getMimeType(),
            $content
        );
    }

    /**
     * @param  array{path:string,original_name:string,mime:?string,size:int}  $snapshot
     */
    private function uploadAttachmentSnapshotToDrive(Project $project, string $folderPath, array $snapshot): array
    {
        $content = file_get_contents($snapshot['path']);
        if ($content === false) {
            throw new \RuntimeException('Ne mogu da pročitam prilog: '.($snapshot['original_name'] ?? 'fajl'));
        }

        return $this->uploadBytesToDrive(
            $project,
            $folderPath,
            (string) ($snapshot['original_name'] ?? 'fajl'),
            $snapshot['mime'] ?? null,
            $content
        );
    }

    private function uploadBytesToDrive(
        Project $project,
        string $folderPath,
        string $fileName,
        ?string $mimeType,
        string $content
    ): array {
        $service = $this->getDriveServiceForProject($project);
        $rootId = $this->resolveProjectDriveRootId($project);
        if (empty($rootId)) {
            throw new \RuntimeException('Drive dokumentacija nije povezana za ovaj projekat (google_folder_id nije podešen).');
        }
        $folderId = $this->getOrCreateFolderId($service, $folderPath, $rootId, true);
        if (!$folderId) {
            throw new \RuntimeException('Ne mogu da napravim/pročitam Drive folder: ' . $folderPath);
        }

        $mimeType = $mimeType ?: 'application/octet-stream';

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

        // Po zahtevu: link sačuvan u poruci/evidenciji mora da važi „Anyone with the link – Viewer".
        $this->ensureAnyoneWithLinkCanView($service, $created->id);

        return [
            'id' => $created->id,
            'name' => $created->name,
            'webViewLink' => $created->webViewLink,
            'folder_id' => $folderId,
        ];
    }

    /**
     * Kopija uploadovanih priloga u temp fajlove — jedan upload na Drive i više To primaoca.
     *
     * @param  list<\Illuminate\Http\UploadedFile>  $attachments
     * @return list<array{path:string,original_name:string,mime:?string,size:int}>
     */
    private function snapshotMailAttachments(array $attachments): array
    {
        $snapshots = [];
        foreach (MailService::normalizeAttachments($attachments) as $file) {
            $path = $file->getRealPath();
            if (! $path || ! is_readable($path)) {
                continue;
            }
            $content = file_get_contents($path);
            if ($content === false) {
                continue;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'comm_mail_att_');
            if ($tmp === false || file_put_contents($tmp, $content) === false) {
                if ($tmp !== false) {
                    @unlink($tmp);
                }
                continue;
            }
            $snapshots[] = [
                'path' => $tmp,
                'original_name' => $file->getClientOriginalName() ?: 'fajl',
                'mime' => $file->getMimeType(),
                'size' => (int) ($file->getSize() ?: 0),
            ];
        }

        return $snapshots;
    }

    /**
     * @param  array{path:string,original_name:string,mime:?string,size:int}  $snapshot
     */
    private function mailAttachmentFileFromSnapshot(array $snapshot): \Illuminate\Http\UploadedFile
    {
        return new \Illuminate\Http\UploadedFile(
            $snapshot['path'],
            $snapshot['original_name'],
            $snapshot['mime'],
            null,
            true
        );
    }

    /**
     * @param  array<string, bool>  $logTargets
     */
    private function resolveAttachmentDriveFolderForSend(Project $project, array $logTargets, ?string $customPathRaw): string
    {
        $customPath = $this->normalizeAttachmentDrivePath($customPathRaw);
        if ($customPath !== null) {
            if (! ProjectFolderAccess::canAccess(Auth::user(), $project, $customPath)) {
                throw new \InvalidArgumentException('Nemate pristup izabranom Drive folderu za priloge.');
            }

            return $customPath;
        }

        $listKey = collect($logTargets)->filter()->keys()->first() ?: 'rfi';
        $baseFolder = $this->listKeyToDriveBaseFolder((string) $listKey);
        $seq = in_array($listKey, ['obavestenja', 'dopisi', 'td', 'dopunske_ponude'], true)
            ? $this->computeSeqFor($project, $listKey)
            : '';

        return $seq ? trim($baseFolder.'/'.$seq, '/') : $baseFolder;
    }

    /**
     * @param  list<array<string, mixed>>  $driveUploadedAttachments
     */
    private function persistCommAttachmentRows(array $createdMsgs, array $driveUploadedAttachments): void
    {
        if (empty($createdMsgs) || empty($driveUploadedAttachments) || ! $this->tableExists('project_comm_attachments')) {
            return;
        }

        foreach ($createdMsgs as $msg) {
            $type = $msg->getTable();
            foreach ($driveUploadedAttachments as $item) {
                $row = [
                    'message_table' => $type,
                    'message_id' => $msg->id,
                    'original_name' => $item['original_name'] ?? 'fajl',
                    'mime' => $item['mime'] ?? null,
                    'size' => $item['size'] ?? null,
                    'path' => '',
                    'url' => $this->driveSharingUrl($item['id'] ?? null, $item['webViewLink'] ?? null),
                ];
                if (! empty($item['failed'])) {
                    if ($this->cols('project_comm_attachments', ['source'])) {
                        $row['source'] = 'local';
                    }
                } else {
                    if ($this->cols('project_comm_attachments', ['source'])) {
                        $row['source'] = 'drive';
                    }
                    if ($this->cols('project_comm_attachments', ['drive_file_id'])) {
                        $row['drive_file_id'] = $item['id'] ?? null;
                    }
                    if ($this->cols('project_comm_attachments', ['drive_folder_id'])) {
                        $row['drive_folder_id'] = $item['folder_id'] ?? null;
                    }
                }
                ProjectCommAttachment::create($row);
            }
        }
    }

    private function cleanupMailAttachmentSnapshots(array $snapshots): void
    {
        foreach ($snapshots as $snapshot) {
            if (! empty($snapshot['path']) && is_file($snapshot['path'])) {
                @unlink($snapshot['path']);
            }
        }
    }

    /**
     * Postavlja Drive permission „Anyone with the link – Viewer" na fajl.
     * Bezbedno: ako fajl već ima istu permision-u ili korisnik nema prava da je menja,
     * ne ruši slanje poruke nego loguje upozorenje.
     */
    private function driveSharingUrl(?string $fileId, ?string $webViewLink = null): ?string
    {
        $id = trim((string) $fileId);
        if ($id !== '') {
            return 'https://drive.google.com/file/d/'.$id.'/view?usp=sharing';
        }
        $link = trim((string) $webViewLink);

        return $link !== '' ? $link : null;
    }

    private function ensureAnyoneWithLinkCanView($service, ?string $fileId): void
    {
        if (!$fileId) {
            return;
        }
        try {
            $permission = new \Google\Service\Drive\Permission([
                'type' => 'anyone',
                'role' => 'reader',
            ]);
            $service->permissions->create($fileId, $permission, [
                'supportsAllDrives' => true,
                'sendNotificationEmail' => false,
            ]);
        } catch (\Throwable $e) {
            \Log::warning('Drive permission set failed for communication attachment', [
                'file_id' => $fileId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function computeSeqFor(Project $project, string $listKey): string
    {
        $n = match ($listKey) {
            'obavestenja' => ProjectCommMailObavestenja::where('project_id', $project->id)->count(),
            'dopisi' => ProjectCommMailDopisi::where('project_id', $project->id)->count(),
            'td' => ProjectCommMailTd::where('project_id', $project->id)->count(),
            'dopunske_ponude' => ProjectCommMailDopunskePonude::where('project_id', $project->id)->count(),
            default => null,
        };
        if ($n === null) return '';
        return str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT);
    }

    public function buildExcelTable(Project $project, Request $request)
    {
        if (!Auth::check()) {
            abort(403, 'Niste autorizovani.');
        }
        if (!$this->userCanAccess($project)) {
            abort(403, 'Nemate pristup komunikaciji za ovaj projekat.');
        }

        $data = $request->validate([
            'filename' => 'nullable|string|max:80',
            'headers' => 'required|array|min:1|max:12',
            'headers.*' => 'nullable|string|max:80',
            'rows' => 'required|array|min:1|max:80',
            'rows.*' => 'nullable',
            'statuses' => 'nullable|array|max:80',
            'statuses.*' => 'nullable|string|max:8',
            'with_status' => 'nullable',
            'list' => 'nullable|string|max:40',
            'attachment_drive_path' => 'nullable|string|max:500',
        ]);

        $headers = array_values(array_map(fn ($h) => trim((string) $h), $data['headers']));
        $width = count($headers);
        // Trust client flag (same UI that shows A/B). Also enable if any A/B status arrived.
        $withStatus = $request->boolean('with_status');
        $normalizeAb = static function ($raw): string {
            $s = strtoupper(trim((string) $raw));
            // B, or selectedIndex of second option (0=A, 1=B) if value leaked as index.
            if ($s === 'B' || $s === '1') {
                return 'B';
            }

            return 'A';
        };
        if (! $withStatus) {
            foreach (($data['statuses'] ?? []) as $st) {
                $s = strtoupper(trim((string) $st));
                if ($s === 'A' || $s === 'B') {
                    $withStatus = true;
                    break;
                }
            }
            foreach ($data['rows'] as $row) {
                if (is_array($row) && isset($row['status'])) {
                    $s = strtoupper(trim((string) $row['status']));
                    if ($s === 'A' || $s === 'B') {
                        $withStatus = true;
                        break;
                    }
                }
            }
        }
        if ($withStatus) {
            $headers = array_merge(['Status'], $headers);
        }
        $rows = [];
        foreach ($data['rows'] as $index => $row) {
            $rowStatus = null;
            // New format: {status, cells:[...]} ; old format: ["c1","c2",...]
            if (is_array($row) && array_key_exists('cells', $row)) {
                $rowStatus = $row['status'] ?? null;
                $cellSrc = (array) ($row['cells'] ?? []);
            } else {
                $cellSrc = (array) $row;
            }
            $cells = array_values(array_map(fn ($c) => trim((string) $c), $cellSrc));
            $cells = array_pad(array_slice($cells, 0, $width), $width, '');
            if (implode('', $cells) === '') {
                continue;
            }
            if ($withStatus) {
                $rawStatus = $rowStatus ?? ($data['statuses'][$index] ?? 'A');
                $cells = array_merge([$normalizeAb($rawStatus)], $cells);
            }
            $rows[] = $cells;
        }
        if ($rows === []) {
            return response()->json(['message' => 'Unesite bar jedan red u tabelu.'], 422);
        }

        $base = trim((string) ($data['filename'] ?? ''));
        $base = preg_replace('/\.xlsx$/i', '', $base) ?? '';
        $base = preg_replace('/[^\p{L}\p{N}\-_ ]/u', '', $base) ?? '';
        $base = trim($base);
        if ($base === '') {
            $base = 'tabela';
        }
        $filename = $base.'.xlsx';

        $allowedLists = ['rfi', 'rfc', 'ms', 'mts', 'trm', 'obavestenja', 'dopisi', 'td', 'dopunske_ponude'];
        $listKey = in_array((string) ($data['list'] ?? ''), $allowedLists, true) ? (string) $data['list'] : 'rfc';
        $listLabel = $this->listKeyToLabel($listKey);
        $docTitle = $base !== 'tabela' ? mb_strtoupper($base) : mb_strtoupper($listLabel);
        $colCount = max(1, count($headers));
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colCount);
        $headerRow = 4;
        $dataStartRow = 5;

        $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $ws = $sheet->getActiveSheet();
        $ws->setTitle('Tabela');

        // Stilizovano zaglavlje firme (isto kao Plan ugovaranja / Lista podizvođača).
        $ws->mergeCells('A1:A3');
        $headerTextLastCol = $colCount >= 2 ? $lastCol : 'B';
        if ($colCount >= 2) {
            $ws->mergeCells('B1:'.$headerTextLastCol.'1');
            $ws->mergeCells('B2:'.$headerTextLastCol.'2');
            $ws->mergeCells('B3:'.$headerTextLastCol.'3');
        }
        $brand = app(\App\Services\CompanyBrandService::class);
        $ws->setCellValueExplicit('B1', $brand->displayName(), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $ws->setCellValueExplicit('B2', $docTitle, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $ws->setCellValueExplicit(
            'B3',
            'PROJEKAT: '.((string) ($project->name ?? '—')),
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
        );
        $ws->getStyle('B1:'.$headerTextLastCol.'3')->getFont()->setBold(true);
        $ws->getStyle('B1:'.$headerTextLastCol.'3')->getAlignment()
            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        $ws->getRowDimension(1)->setRowHeight(18);
        $ws->getRowDimension(2)->setRowHeight(18);
        $ws->getRowDimension(3)->setRowHeight(18);
        $ws->getColumnDimension('A')->setWidth(18);

        $logoPath = $brand->logoAbsolutePath();
        if (is_file($logoPath)) {
            $drawing = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
            $drawing->setName('Logo');
            $drawing->setDescription($brand->displayName());
            $drawing->setPath($logoPath);
            $drawing->setHeight(35);
            $drawing->setCoordinates('A1');
            $drawing->setOffsetX(1);
            $drawing->setOffsetY(1);
            $drawing->setWorksheet($ws);
        }

        foreach ($headers as $col => $header) {
            $cell = $ws->getCell([$col + 1, $headerRow]);
            $cell->setValueExplicit(
                $header !== '' ? $header : 'Kolona '.($col + 1),
                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
            );
            $ws->getColumnDimensionByColumn($col + 1)->setAutoSize(true);
        }
        $headerRange = 'A'.$headerRow.':'.$lastCol.$headerRow;
        $ws->getStyle($headerRange)->getFont()->setBold(true);
        $ws->getStyle($headerRange)->getAlignment()
            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $ws->getStyle($headerRange)->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('9ACD32');

        foreach ($rows as $r => $cells) {
            foreach ($cells as $col => $value) {
                $ws->setCellValueExplicit(
                    [$col + 1, $r + $dataStartRow],
                    (string) $value,
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                );
            }
        }

        $lastDataRow = $dataStartRow + max(0, count($rows) - 1);
        $tableRange = 'A'.$headerRow.':'.$lastCol.$lastDataRow;
        $ws->getStyle($tableRange)->getBorders()->getAllBorders()
            ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);

        if ($withStatus) {
            $ws->setAutoFilter('A'.$headerRow.':'.$lastCol.$lastDataRow);
            $ws->getStyle('A'.$dataStartRow.':A'.$lastDataRow)->getFont()->setBold(true);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'comm-xlsx-');
        if ($tmp === false) {
            return response()->json(['message' => 'Tabela se ne može sačuvati.'], 500);
        }
        $path = $tmp.'.xlsx';
        @unlink($tmp);
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);
        $binary = file_get_contents($path);
        @unlink($path);
        $sheet->disconnectWorksheets();
        if ($binary === false) {
            return response()->json(['message' => 'Tabela se ne može sačuvati.'], 500);
        }

        $customPath = $this->normalizeAttachmentDrivePath($data['attachment_drive_path'] ?? null);
        if ($customPath !== null) {
            if (! ProjectFolderAccess::canAccess(Auth::user(), $project, $customPath)) {
                return response()->json(['message' => 'Nemate pristup izabranom Drive folderu za prilog.'], 403);
            }
            $driveFolder = $customPath;
        } else {
            $driveFolder = $this->listKeyToDriveBaseFolder($listKey);
        }

        try {
            $up = $this->uploadBytesToDrive($project, $driveFolder, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $binary);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Tabela nije sačuvana na Drive: '.$e->getMessage()], 500);
        }

        $url = $this->driveSharingUrl($up['id'] ?? null, $up['webViewLink'] ?? null);
        if (! $url) {
            return response()->json(['message' => 'Tabela je sačuvana, ali Drive nije vratio link za prilog.'], 500);
        }

        $upitPayload = null;
        if (Schema::hasTable('project_comm_excel_upiti') && Schema::hasTable('project_comm_excel_rows')) {
            try {
                $headerLabels = array_map(
                    fn ($h, $i) => $h !== '' ? $h : ('Kolona '.($i + 1)),
                    $headers,
                    array_keys($headers)
                );
                // U DB čuvamo header-e bez ubačenog Status (status je posebna kolona na redu).
                $dbHeaders = $withStatus ? array_slice($headerLabels, 1) : $headerLabels;

                $upit = ProjectCommExcelUpit::create([
                    'project_id' => $project->id,
                    'user_id' => Auth::id(),
                    'title' => $base,
                    'list_key' => $listKey,
                    'headers' => $dbHeaders,
                    'with_status' => $withStatus,
                    'drive_file_id' => $up['id'] ?? null,
                    'drive_url' => $url,
                ]);

                $rowModels = [];
                foreach ($rows as $index => $cells) {
                    $status = null;
                    $dbCells = $cells;
                    if ($withStatus) {
                        $status = $normalizeAb($cells[0] ?? 'A');
                        $dbCells = array_values(array_slice($cells, 1));
                    }
                    $rowModels[] = [
                        'upit_id' => $upit->id,
                        'row_index' => $index,
                        'status' => $withStatus ? $status : null,
                        'cells' => json_encode(array_values($dbCells), JSON_UNESCAPED_UNICODE),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
                if ($rowModels !== []) {
                    ProjectCommExcelRow::query()->insert($rowModels);
                }
                $upit->load(['rows', 'user:id,name']);
                $upitPayload = $this->serializeExcelUpit($upit);
            } catch (\Throwable $e) {
                Log::warning('Comm excel DB save failed', [
                    'project_id' => $project->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return response()->json([
            'id' => $up['id'] ?? null,
            'name' => $up['name'] ?? $filename,
            'url' => $url,
            'upit' => $upitPayload,
        ]);
    }

    public function filterExcelUpit(Project $project, ProjectCommExcelUpit $upit, Request $request)
    {
        if (! Auth::check()) {
            abort(403);
        }
        if (! $this->userCanAccess($project)) {
            abort(403);
        }
        if ((int) $upit->project_id !== (int) $project->id) {
            abort(404);
        }

        $data = $request->validate([
            'column' => 'nullable|integer|min:0|max:40',
            'q' => 'nullable|string|max:200',
            'status' => 'nullable|string|in:A,B,a,b',
            'mode' => 'nullable|string|in:contains,equals',
        ]);

        $column = array_key_exists('column', $data) && $data['column'] !== null
            ? (int) $data['column']
            : null;
        $q = trim((string) ($data['q'] ?? ''));
        $mode = (string) ($data['mode'] ?? 'contains');
        $statusFilter = strtoupper(trim((string) ($data['status'] ?? '')));
        if ($statusFilter !== '' && ! in_array($statusFilter, ['A', 'B'], true)) {
            $statusFilter = '';
        }

        $headers = array_values(array_map('strval', (array) ($upit->headers ?? [])));
        $rows = $upit->rows()->get();
        $filtered = $rows->filter(function (ProjectCommExcelRow $row) use ($column, $q, $mode, $statusFilter) {
            if ($statusFilter !== '') {
                if (strtoupper((string) ($row->status ?? '')) !== $statusFilter) {
                    return false;
                }
            }
            if ($q === '' || $column === null) {
                return true;
            }
            $cells = array_values((array) ($row->cells ?? []));
            $value = mb_strtolower(trim((string) ($cells[$column] ?? '')));
            $needle = mb_strtolower($q);
            if ($mode === 'equals') {
                return $value === $needle;
            }

            return $needle === '' || str_contains($value, $needle);
        })->values();

        return response()->json([
            'ok' => true,
            'upit_id' => (int) $upit->id,
            'headers' => $headers,
            'with_status' => (bool) $upit->with_status,
            'total' => $rows->count(),
            'matched' => $filtered->count(),
            'rows' => $filtered->map(fn (ProjectCommExcelRow $row) => [
                'id' => (int) $row->id,
                'row_index' => (int) $row->row_index,
                'status' => $row->status,
                'cells' => array_values((array) ($row->cells ?? [])),
            ])->all(),
        ]);
    }

    private function serializeExcelUpit(ProjectCommExcelUpit $upit): array
    {
        return [
            'id' => (int) $upit->id,
            'title' => (string) $upit->title,
            'list_key' => (string) ($upit->list_key ?? ''),
            'headers' => array_values(array_map('strval', (array) ($upit->headers ?? []))),
            'with_status' => (bool) $upit->with_status,
            'drive_url' => $upit->drive_url,
            'created_at' => optional($upit->created_at)->format('d.m.Y H:i'),
            'user_name' => (string) ($upit->user?->name ?? ''),
            'rows_count' => $upit->relationLoaded('rows') ? $upit->rows->count() : (int) $upit->rows()->count(),
            'rows' => ($upit->relationLoaded('rows') ? $upit->rows : collect())->map(fn (ProjectCommExcelRow $row) => [
                'id' => (int) $row->id,
                'row_index' => (int) $row->row_index,
                'status' => $row->status,
                'cells' => array_values((array) ($row->cells ?? [])),
            ])->values()->all(),
        ];
    }

    public function send(Project $project, Request $request)
    {
        if (!Auth::check()) {
            abort(403, 'Niste autorizovani.');
        }
        if (!$this->userCanAccess($project)) {
            abort(403, 'Nemate pristup komunikaciji za ovaj projekat.');
        }

        $this->normalizeMailRecipientsInput($request);

        $activePlanRule = Rule::exists('communication_plans', 'id')->where(function ($q) use ($project) {
            $q->where('project_id', $project->id)
                ->whereNull('deleted_at')
                ->where(function ($q2) {
                    $q2->where('inactive', false)->orWhereNull('inactive');
                });
        });

        $data = $request->validate([
            'to_recipients' => 'required|array|min:1',
            'to_recipients.*' => ['integer', $activePlanRule],
            'cc_recipients' => 'nullable|array',
            'cc_recipients.*' => ['integer', $activePlanRule],
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:50000',
            'status' => 'nullable|string|in:poslato,u_toku,potvrdjeno,draft',
            'await_approval' => 'nullable|boolean',
            'reminder_at' => 'nullable|date',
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
            'log_dopunske_ponude' => 'nullable|boolean',
            'ms_group' => 'nullable|string|in:AG,TS,EE,TT,VIK',
            'attachments' => 'nullable',
            'attachments.*' => 'file|max:20480',
            'attachment_drive_path' => 'nullable|string|max:500',
            'dopunska_ponuda' => 'nullable|boolean',
            'dinamika_ids' => 'nullable|array',
            'dinamika_ids.*' => [
                'integer',
                Rule::exists('dinamika_izvodjenjas', 'id')->where(fn ($q) => $q->where('project_id', $project->id)),
            ],
        ], [
            'to_recipients.required' => 'Izaberite bar jednog primaoca (To) iz matrice komunikacije.',
            'to_recipients.min' => 'Izaberite bar jednog primaoca (To) iz matrice komunikacije.',
            'attachments.*.max' => 'Prilog je prevelik (maks. 20 MB po fajlu). Za veće dokumente koristite „Dodaj sa Drive” (link u poruci).',
            'attachments.*.file' => 'Jedan od priloga nije validan fajl.',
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
            'dopunske_ponude' => (bool) ($data['log_dopunske_ponude'] ?? false),
        ];

        // Ako je dopunska ponuda mod aktivan, automatski uključi evidenciju u "Dopunske ponude".
        if ((bool) ($data['dopunska_ponuda'] ?? false)) {
            $logTargets['dopunske_ponude'] = true;
        }

        if (!in_array(true, $logTargets, true)) {
            // Default: if nothing checked, log into RFI (most common)
            $logTargets['rfi'] = true;
        }

        if ($logTargets['ms'] && empty($data['ms_group'])) {
            return back()
                ->withInput()
                ->with('error', 'Za evidenciju u MS potrebno je izabrati grupu radova (AG/TS/EE/TT/VIK).');
        }

        $awaitApproval = (bool) ($data['await_approval'] ?? false);
        $sender = Auth::user();
        if (! $awaitApproval && empty($sender->google_refresh_token)) {
            return back()->with('error', 'Korisnik nema povezan Gmail nalog. Molimo povežite Gmail nalog u profilu.');
        }

        $toRecipients = $this->activeCommunicationPlanOnProject($project)
            ->whereIn('id', $data['to_recipients'])
            ->get(['id', 'name', 'email', 'position', 'company_name', 'inactive'])
            ->filter(fn ($p) => ! empty($p->email));
        if ($toRecipients->isEmpty()) {
            return back()->with('error', 'Nema validnih email adresa za izabrane primaoce.');
        }

        $ccRecipients = collect();
        if (! empty($data['cc_recipients'] ?? [])) {
            $ccRecipients = $this->activeCommunicationPlanOnProject($project)
                ->whereIn('id', $data['cc_recipients'])
                ->get(['id', 'name', 'email'])
                ->filter(fn ($p) => ! empty($p->email));
        }

        $attachments = MailService::normalizeAttachments($request->file('attachments', []));
        try {
            MailService::assertAttachmentsWithinLimits($attachments);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $attachmentSnapshots = $this->snapshotMailAttachments($attachments);
        $attachmentsForMail = array_map(fn (array $snap) => $this->mailAttachmentFileFromSnapshot($snap), $attachmentSnapshots);
        $driveUploadedAttachments = [];
        $driveUploadWarnings = [];

        if (! empty($attachmentSnapshots) && $this->tableExists('project_comm_attachments')) {
            try {
                $driveFolder = $this->resolveAttachmentDriveFolderForSend(
                    $project,
                    $logTargets,
                    $data['attachment_drive_path'] ?? null
                );
                foreach ($attachmentSnapshots as $snapshot) {
                    try {
                        $up = $this->uploadAttachmentSnapshotToDrive($project, $driveFolder, $snapshot);
                        $driveUploadedAttachments[] = array_merge($up, [
                            'original_name' => $snapshot['original_name'],
                            'mime' => $snapshot['mime'],
                            'size' => $snapshot['size'],
                        ]);
                    } catch (\Throwable $e) {
                        \Log::warning('Communication mail: Drive upload failed', [
                            'project_id' => $project->id,
                            'file' => $snapshot['original_name'] ?? null,
                            'error' => $e->getMessage(),
                        ]);
                        $driveUploadWarnings[] = ($snapshot['original_name'] ?? 'fajl').': '.$e->getMessage();
                        $driveUploadedAttachments[] = [
                            'failed' => true,
                            'original_name' => $snapshot['original_name'],
                            'mime' => $snapshot['mime'],
                            'size' => $snapshot['size'],
                        ];
                    }
                }
            } catch (\InvalidArgumentException $e) {
                $this->cleanupMailAttachmentSnapshots($attachmentSnapshots);

                return back()->withInput()->with('error', $e->getMessage());
            }
        }

        $ccEmailsAll = $ccRecipients->pluck('email')->filter()->unique()->values()->all();

        // Picked drive docs (from 4.0 Izvođenje): store as links + append to body
        $pickedDriveLinks = [];
        $pickedDocIds = array_values(array_unique(array_filter((array)($data['drive_doc_ids'] ?? []))));
        if (!empty($pickedDocIds)) {
            $service = $this->getDriveServiceForProject($project);
            foreach ($pickedDocIds as $fid) {
                try {
                    $f = $service->files->get($fid, ['fields' => 'id,name,webViewLink']);
                    if ($f && $f->id) {
                        // Osiguraj da link otvara svako sa linkom (Viewer), inače primaoci dobijaju pristupne greške.
                        $this->ensureAnyoneWithLinkCanView($service, $f->id);
                        $shareUrl = $this->driveSharingUrl($f->id, $f->webViewLink);
                        if ($shareUrl) {
                            $pickedDriveLinks[] = ['id' => $f->id, 'name' => $f->name, 'url' => $shareUrl];
                        }
                    }
                } catch (\Throwable $e) {
                    // ignore
                }
            }
        }

        $bodyFinal = (string) $data['body'];
        if (!empty($pickedDriveLinks)) {
            // Ako su linkovi već ubačeni u editor („Dodaj u poruku”), ne dupliraj.
            $alreadyInBody = false;
            foreach ($pickedDriveLinks as $l) {
                $url = (string) ($l['url'] ?? '');
                if ($url !== '' && str_contains($bodyFinal, $url)) {
                    $alreadyInBody = true;
                    break;
                }
            }
            if (! $alreadyInBody) {
                $bodyFinal .= '<br><br><strong>Dokumentacija (Drive):</strong><br>';
                foreach ($pickedDriveLinks as $l) {
                    $name = e((string) ($l['name'] ?? 'Dokument'));
                    $url = e((string) ($l['url'] ?? ''));
                    $bodyFinal .= "{$name}: <a href=\"{$url}\" target=\"_blank\" rel=\"noopener\">{$url}</a><br>";
                }
            }
        }

        // Draft: upis u označene liste bez Gmail slanja (čekaj odobrenje).
        if ($awaitApproval) {
            $draftCount = 0;
            $draftErrors = [];
            $reminderAt = ! empty($data['reminder_at']) ? \Carbon\Carbon::parse($data['reminder_at'])->startOfDay() : null;
            $draftGroup = (string) Str::uuid();

            foreach ($toRecipients as $p) {
                try {
                    $ccForThisTo = array_values(array_filter($ccEmailsAll, fn ($e) => $e !== $p->email));
                    $createdMsgs = $this->persistCommMailLists(
                        $project,
                        $sender,
                        $p,
                        (string) $data['subject'],
                        $bodyFinal,
                        $logTargets,
                        'draft',
                        $reminderAt,
                        $ccForThisTo,
                        $data,
                        [
                            'await_approval' => true,
                            'draft_group' => $draftGroup,
                        ]
                    );
                    if (! empty($pickedDriveLinks) && $this->tableExists('project_comm_attachments')) {
                        foreach ($createdMsgs as $msg) {
                            $type = $msg->getTable();
                            foreach ($pickedDriveLinks as $l) {
                                $row = [
                                    'message_table' => $type,
                                    'message_id' => $msg->id,
                                    'original_name' => $l['name'] ?? 'Drive dokument',
                                    'path' => '',
                                    'url' => $l['url'] ?? null,
                                ];
                                if ($this->cols('project_comm_attachments', ['source'])) {
                                    $row['source'] = 'drive_pick';
                                }
                                if ($this->cols('project_comm_attachments', ['drive_file_id'])) {
                                    $row['drive_file_id'] = $l['id'] ?? null;
                                }
                                ProjectCommAttachment::create($row);
                            }
                        }
                    }
                    if (! empty($driveUploadedAttachments)) {
                        $this->persistCommAttachmentRows($createdMsgs, $driveUploadedAttachments);
                    }
                    $draftCount++;
                } catch (\Throwable $e) {
                    $draftErrors[] = ($p->email ?: 'primaoc').': '.$e->getMessage();
                }
            }

            $this->cleanupMailAttachmentSnapshots($attachmentSnapshots);

            if ($draftCount > 0 && $draftErrors === []) {
                return back()->with('success', "Sačuvano kao draft (čeka odobrenje): {$draftCount} primaoc(a). Poruka je u označenoj listi — pošalji posle odobrenja.");
            }
            if ($draftCount > 0) {
                return back()->with('warning', "Sačuvano {$draftCount} draft(ova). Greške: ".implode(' | ', $draftErrors));
            }

            return back()->withInput()->with('error', 'Draft nije sačuvan. '.($draftErrors !== [] ? implode(' | ', $draftErrors) : ''));
        }

        $mailService = new MailService();
        $sent = 0;
        $errors = [];

        foreach ($toRecipients as $p) {
            try {
                // 1: Send email (1 per recipient)
                $ccForThisTo = array_values(array_filter($ccEmailsAll, fn ($e) => $e !== $p->email));
                $mailService->sendUpit($sender, $p->email, $data['subject'], $bodyFinal, $attachmentsForMail, $ccForThisTo, true);
                $sent++;

                // 2: Persist to selected lists
                $statusInput = $this->normalizeStatus((string) ($data['status'] ?? 'poslato'));
                $reminderAt = !empty($data['reminder_at']) ? \Carbon\Carbon::parse($data['reminder_at'])->startOfDay() : null;

                $createdMsgs = $this->persistCommMailLists(
                    $project,
                    $sender,
                    $p,
                    (string) $data['subject'],
                    $bodyFinal,
                    $logTargets,
                    $statusInput,
                    $reminderAt,
                    $ccForThisTo,
                    $data
                );

                // 3a) Save picked drive docs as attachment-links in DB
                if (!empty($pickedDriveLinks) && $this->tableExists('project_comm_attachments')) {
                    foreach ($createdMsgs as $msg) {
                        $type = $msg->getTable();
                        foreach ($pickedDriveLinks as $l) {
                            $row = [
                                'message_table' => $type,
                                'message_id' => $msg->id,
                                'original_name' => $l['name'] ?? 'Drive dokument',
                                // Some DBs have legacy NOT NULL path column
                                'path' => '',
                                'url' => $l['url'] ?? null,
                            ];
                            if ($this->cols('project_comm_attachments', ['source'])) $row['source'] = 'drive_pick';
                            if ($this->cols('project_comm_attachments', ['drive_file_id'])) $row['drive_file_id'] = $l['id'] ?? null;
                            ProjectCommAttachment::create($row);
                        }
                    }
                }

                // 3b) Lokalni prilozi su već na Drive-u (jednom pre slanja) — upiši iste linkove u evidenciju.
                if (! empty($driveUploadedAttachments)) {
                    $this->persistCommAttachmentRows($createdMsgs, $driveUploadedAttachments);
                }
            } catch (\Throwable $e) {
                $errors[] = "{$p->email}: " . MailService::friendlySendError($e);
            }
        }

        $this->cleanupMailAttachmentSnapshots($attachmentSnapshots);

        // Dopunska ponuda mod: vezivanje stavki dinamike za poslate poruke u listi "Dopunske ponude"
        // se evidentira preko meta polja postojećih mail tabela (project_comm_mail_dopunske_ponude),
        // a podaci o stavkama su već uklopljeni u tekst poruke.

        $driveWarningText = $driveUploadWarnings !== []
            ? ' Prilozi nisu sačuvani na Drive: '.implode(' | ', $driveUploadWarnings)
            : '';

        if ($sent > 0 && empty($errors)) {
            if ($driveWarningText !== '') {
                return back()->with('warning', "Uspešno poslato {$sent} email(ova).{$driveWarningText}");
            }

            return back()->with('success', "Uspešno poslato {$sent} email(ova).");
        }
        if ($sent > 0) {
            return back()->with('warning', "Poslato {$sent} email(ova). Greške: ".implode(' | ', $errors).$driveWarningText);
        }
        $detail = $errors !== [] ? implode(' | ', $errors) : 'Proverite primaoce, Gmail nalog i veličinu priloga (max 20 MB).';
        return back()->with('error', 'Nijedan email nije poslat. ' . $detail);
    }

    /**
     * Ručni unos u evidenciju (bez Gmail slanja) — bez primalaca.
     */
    public function storeManual(Request $request, Project $project)
    {
        if (! Auth::check()) {
            abort(403, 'Niste autorizovani.');
        }
        if (! $this->userCanAccess($project)) {
            abort(403, 'Nemate pristup komunikaciji za ovaj projekat.');
        }

        $data = $request->validate([
            'subject' => 'required|string|max:255',
            'body' => 'nullable|string|max:50000',
            'status' => 'nullable|string|in:poslato,u_toku,potvrdjeno',
            'reminder_at' => 'nullable|date',
            'log_rfi' => 'nullable|boolean',
            'log_rfc' => 'nullable|boolean',
            'log_ms' => 'nullable|boolean',
            'log_mts' => 'nullable|boolean',
            'log_trm' => 'nullable|boolean',
            'log_obavestenja' => 'nullable|boolean',
            'log_dopisi' => 'nullable|boolean',
            'log_td' => 'nullable|boolean',
            'log_dopunske_ponude' => 'nullable|boolean',
            'ms_group' => 'nullable|string|in:AG,TS,EE,TT,VIK',
        ]);

        $logTargets = [
            'rfi' => (bool) ($data['log_rfi'] ?? false),
            'rfc' => (bool) ($data['log_rfc'] ?? false),
            'ms' => (bool) ($data['log_ms'] ?? false),
            'mts' => (bool) ($data['log_mts'] ?? false),
            'trm' => (bool) ($data['log_trm'] ?? false),
            'obavestenja' => (bool) ($data['log_obavestenja'] ?? false),
            'dopisi' => (bool) ($data['log_dopisi'] ?? false),
            'td' => (bool) ($data['log_td'] ?? false),
            'dopunske_ponude' => (bool) ($data['log_dopunske_ponude'] ?? false),
        ];
        if (! in_array(true, $logTargets, true)) {
            $logTargets['rfi'] = true;
        }
        if ($logTargets['ms'] && empty($data['ms_group'])) {
            return back()->withInput()->with('error', 'Za evidenciju u MS potrebno je izabrati grupu radova (AG/TS/EE/TT/VIK).');
        }

        $statusInput = (string) ($data['status'] ?? 'poslato');
        $reminderAt = ! empty($data['reminder_at']) ? \Carbon\Carbon::parse($data['reminder_at'])->startOfDay() : null;
        $sender = Auth::user();

        $meta = [
            'manual_entry' => true,
            'manual_source' => 'rucni_unos',
        ];
        if ($logTargets['ms'] && ! empty($data['ms_group'])) {
            $meta['ms_group'] = (string) $data['ms_group'];
        }
        if ($reminderAt) {
            $meta['reminder_at'] = $reminderAt->toDateString();
        }

        $payloadBase = [
            'project_id' => $project->id,
            'sent_by' => $sender->id,
            'to_email' => 'rucni-unos@local',
            'to_name' => 'Ručni unos',
            'to_position' => 'Ručni unos',
            'subject' => $data['subject'],
            'body' => (string) ($data['body'] ?? ''),
            'meta' => $meta,
        ];

        $mkPayloadFor = function (string $table) use ($payloadBase, $statusInput, $reminderAt) {
            $row = $payloadBase;
            try {
                if (Schema::hasColumn($table, 'status')) {
                    $row['status'] = $statusInput;
                }
                if (Schema::hasColumn($table, 'reminder_at')) {
                    $row['reminder_at'] = $reminderAt;
                }
            } catch (\Throwable $e) {
                // ignore
            }

            return $row;
        };

        $created = 0;
        if ($logTargets['rfi'] && $this->tableExists('project_comm_mail_rfi')) {
            ProjectCommMailRfi::create($mkPayloadFor('project_comm_mail_rfi'));
            $created++;
        }
        if ($logTargets['rfc'] && $this->tableExists('project_comm_mail_rfc')) {
            ProjectCommMailRfc::create($mkPayloadFor('project_comm_mail_rfc'));
            $created++;
        }
        if ($logTargets['ms'] && $this->tableExists('project_comm_mail_ms')) {
            ProjectCommMailMs::create($mkPayloadFor('project_comm_mail_ms'));
            $created++;
        }
        if ($logTargets['mts'] && $this->tableExists('project_comm_mail_mts')) {
            ProjectCommMailMts::create($mkPayloadFor('project_comm_mail_mts'));
            $created++;
        }
        if ($logTargets['trm'] && $this->tableExists('project_comm_mail_trm')) {
            ProjectCommMailTrm::create($mkPayloadFor('project_comm_mail_trm'));
            $created++;
        }
        if ($logTargets['obavestenja'] && $this->tableExists('project_comm_mail_obavestenja')) {
            ProjectCommMailObavestenja::create($mkPayloadFor('project_comm_mail_obavestenja'));
            $created++;
        }
        if ($logTargets['dopisi'] && $this->tableExists('project_comm_mail_dopisi')) {
            ProjectCommMailDopisi::create($mkPayloadFor('project_comm_mail_dopisi'));
            $created++;
        }
        if ($logTargets['td'] && $this->tableExists('project_comm_mail_td')) {
            ProjectCommMailTd::create($mkPayloadFor('project_comm_mail_td'));
            $created++;
        }
        if ($logTargets['dopunske_ponude'] && $this->tableExists('project_comm_mail_dopunske_ponude')) {
            ProjectCommMailDopunskePonude::create($mkPayloadFor('project_comm_mail_dopunske_ponude'));
            $created++;
        }

        if ($created === 0) {
            return back()->withInput()->with('error', 'Liste za evidenciju nisu dostupne (migracije nisu puštene).');
        }

        $listLabels = [];
        foreach ($logTargets as $key => $enabled) {
            if ($enabled) {
                $listLabels[] = $this->listKeyToLabel($key);
            }
        }

        $this->notifyManualEntryToMatrix(
            $project,
            (string) $data['subject'],
            (string) ($sender->name ?? 'Korisnik'),
            $listLabels,
        );

        return back()->with('success', 'Ručno sačuvano u evidenciju. Obaveštenje je poslato matrici komunikacije.');
    }

    /**
     * Odmah obavesti sve aktivne članove matrice komunikacije projekta.
     *
     * @param  list<string>  $listLabels
     */
    private function notifyManualEntryToMatrix(
        Project $project,
        string $subject,
        string $enteredByName,
        array $listLabels = [],
    ): void {
        try {
            $rows = $this->activeCommunicationPlanOnProject($project)
                ->with('user')
                ->get();

            $userIds = [];
            $emails = [];
            foreach ($rows as $row) {
                if (! empty($row->user_id)) {
                    $userIds[] = (int) $row->user_id;
                }
                $email = mb_strtolower(trim((string) ($row->email ?: $row->user?->email ?: '')));
                if ($email !== '') {
                    $emails[] = $email;
                }
            }

            $userIds = array_values(array_unique(array_filter($userIds)));
            $emails = array_values(array_unique(array_filter($emails)));

            if ($userIds === [] && $emails === []) {
                return;
            }

            $usersQuery = User::query()->where(function ($q) use ($userIds, $emails) {
                if ($userIds !== []) {
                    $q->whereIn('id', $userIds);
                }
                if ($emails !== []) {
                    $userIds === []
                        ? $q->whereIn(DB::raw('LOWER(email)'), $emails)
                        : $q->orWhereIn(DB::raw('LOWER(email)'), $emails);
                }
            });
            if (Schema::hasColumn('users', 'is_active')) {
                $usersQuery->where('is_active', true);
            }

            $recipients = NotificationSubscriptions::filterUsers(
                $usersQuery->get()->unique('id')->values(),
                ProjectCommManualEntryNotification::class
            );

            $projectName = (string) ($project->name ?? $project->naziv ?? 'Projekat');
            $notification = new ProjectCommManualEntryNotification(
                projectId: (int) $project->id,
                projectName: $projectName,
                subject: $subject,
                enteredByName: $enteredByName,
                listLabels: $listLabels,
            );

            foreach ($recipients as $user) {
                try {
                    $user->notify($notification);
                } catch (\Throwable $e) {
                    Log::warning('Project comm manual entry notify failed', [
                        'project_id' => $project->id,
                        'user_id' => $user->id ?? null,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Project comm manual entry notify aborted', [
                'project_id' => $project->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

