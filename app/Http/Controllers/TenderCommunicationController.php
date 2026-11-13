<?php

namespace App\Http\Controllers;

use App\Models\CommunicationPlan;
use App\Models\KontaktOsoba;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\ProjectCommAttachment;
use App\Models\ProjectCommMailDopisi;
use App\Models\ProjectCommMailDopunskePonude;
use App\Models\ProjectCommMailMs;
use App\Models\ProjectCommMailMts;
use App\Models\ProjectCommMailObavestenja;
use App\Models\ProjectCommMailRfc;
use App\Models\ProjectCommMailRfi;
use App\Models\ProjectCommMailTd;
use App\Models\ProjectCommMailTrm;
use App\Models\Tender;
use App\Services\Communication\PartnerMailContact;
use App\Services\MailService;
use App\Services\Project\PodizvodjacKontaktDirectoryService;
use App\Support\TenderTeamAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TenderCommunicationController extends Controller
{
    public function show(Tender $tender)
    {
        $this->abortUnlessCanOpen($tender);

        $project = Project::query()->where('tender_id', $tender->id)->first();
        $contacts = CommunicationPlan::query()
            ->where('tender_id', $tender->id)
            ->whereNull('user_id')
            ->orderBy('company_name')
            ->orderBy('name')
            ->get();

        return view('tenders.komunikacija', [
            'tender' => $tender,
            'project' => $project,
            'contacts' => $contacts,
            'recipients' => $this->recipientsFor($tender, $project),
            'sentMails' => $this->recentMails($tender),
        ]);
    }

    public function send(Request $request, Tender $tender)
    {
        $this->abortUnlessCanOpen($tender);

        if (! Schema::hasColumn('project_comm_mail_rfi', 'tender_id')) {
            return back()->with('error', 'Slanje sa tendera još nije uključeno u bazi. Pokrenite migraciju.');
        }

        $project = Project::query()->where('tender_id', $tender->id)->first();
        $planRule = Rule::exists('communication_plans', 'id')->where(function ($query) use ($tender, $project) {
            $query->where(function ($inner) use ($tender, $project) {
                $inner->where('tender_id', $tender->id);
                if ($project) {
                    $inner->orWhere('project_id', $project->id);
                }
            })->whereNull('deleted_at')->where(function ($inner) {
                $inner->where('inactive', false)->orWhereNull('inactive');
            });
        });

        $data = $request->validate([
            'to_recipients' => 'required|array|min:1',
            'to_recipients.*' => ['integer', $planRule],
            'cc_recipients' => 'nullable|array',
            'cc_recipients.*' => ['integer', $planRule],
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:50000',
            'status' => 'nullable|string|in:poslato,u_toku,potvrdjeno,draft',
            'await_approval' => 'nullable|boolean',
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
            'attachments' => 'nullable',
            'attachments.*' => 'file|max:20480',
        ], [
            'to_recipients.required' => 'Izaberite bar jednog primaoca (To).',
            'to_recipients.min' => 'Izaberite bar jednog primaoca (To).',
        ]);

        $logTargets = $this->logTargets($data);
        if ($logTargets['ms'] && empty($data['ms_group'])) {
            return back()->withInput()->with('error', 'Za evidenciju u MS izaberite grupu radova (AG/TS/EE/TT/VIK).');
        }

        $awaitApproval = (bool) ($data['await_approval'] ?? false);
        $sender = auth()->user();
        if (! $awaitApproval && empty($sender->google_refresh_token)) {
            return back()->withInput()->with('error', 'Korisnik nema povezan Gmail nalog. Povežite Gmail u profilu, ili sačuvajte poruku kao draft.');
        }

        $people = $this->recipientsFor($tender, $project)->keyBy('id');
        $toPeople = collect($data['to_recipients'])->map(fn ($id) => $people->get((int) $id))->filter(fn ($p) => $p && trim((string) $p->email) !== '');
        if ($toPeople->isEmpty()) {
            return back()->withInput()->with('error', 'Izabrani primaoci nemaju email adresu.');
        }

        $ccEmails = collect($data['cc_recipients'] ?? [])
            ->map(fn ($id) => $people->get((int) $id))
            ->filter(fn ($p) => $p && trim((string) $p->email) !== '')
            ->pluck('email')
            ->map(fn ($email) => trim((string) $email))
            ->unique()
            ->values()
            ->all();

        try {
            $attachments = MailService::normalizeAttachments($request->file('attachments', []));
            MailService::assertAttachmentsWithinLimits($attachments);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $storedFiles = $this->storeUploadedFiles($tender, $attachments);
        $status = $awaitApproval ? 'draft' : $this->normalizeStatus((string) ($data['status'] ?? 'poslato'));
        $reminderAt = ! empty($data['reminder_at']) ? \Carbon\Carbon::parse($data['reminder_at'])->startOfDay() : null;
        $mailService = new MailService();
        $sent = 0;
        $saved = 0;
        $errors = [];

        foreach ($toPeople as $person) {
            $ccForThis = array_values(array_filter($ccEmails, fn ($email) => $email !== trim((string) $person->email)));
            try {
                if (! $awaitApproval) {
                    $mailService->sendUpit($sender, $person->email, $data['subject'], (string) $data['body'], $attachments, $ccForThis, true);
                    $sent++;
                }
                $created = $this->persistLists($tender, $project, $sender, $person, $data, $logTargets, $status, $reminderAt, $ccForThis, $awaitApproval);
                $this->attachStoredFiles($created, $storedFiles);
                $saved++;
            } catch (\Throwable $e) {
                $errors[] = trim((string) $person->email).': '.MailService::friendlySendError($e);
            }
        }

        if ($awaitApproval && $saved > 0 && $errors === []) {
            return back()->with('success', 'Sačuvano kao draft (čeka odobrenje): '.$saved.' primalac(a).');
        }
        if ($sent > 0 && $errors === []) {
            return back()->with('success', 'Poslato '.$sent.' email(ova). Poruka je u evidenciji.');
        }
        if ($sent > 0 || $saved > 0) {
            return back()->with('error', 'Deo poruka nije prošao. '.implode(' | ', $errors));
        }

        return back()->withInput()->with('error', 'Email nije poslat. '.($errors !== [] ? implode(' | ', $errors) : ''));
    }

    public function approve(Tender $tender, string $list, int $mail)
    {
        $this->abortUnlessCanOpen($tender);

        $model = $this->listModels()[$list] ?? null;
        if (! $model) {
            return back()->with('error', 'Lista evidencije nije prepoznata.');
        }

        $row = $model::query()->where('tender_id', $tender->id)->whereKey($mail)->first();
        if (! $row) {
            return back()->with('error', 'Poruka nije pronađena na ovom tenderu.');
        }
        if ($this->normalizeStatus((string) ($row->status ?? '')) !== 'draft') {
            return back()->with('error', 'Ova poruka nije draft.');
        }

        $sender = auth()->user();
        if (empty($sender->google_refresh_token)) {
            return back()->with('error', 'Korisnik nema povezan Gmail nalog. Povežite Gmail u profilu.');
        }

        $toEmail = trim((string) ($row->to_email ?? ''));
        if ($toEmail === '' || ! filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error', 'Draft nema validnu email adresu.');
        }

        $meta = is_array($row->meta) ? $row->meta : [];
        $cc = [];
        foreach ((array) ($meta['cc'] ?? []) as $email) {
            $email = trim((string) $email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && $email !== $toEmail) {
                $cc[] = $email;
            }
        }

        $attachments = [];
        if (method_exists($row, 'attachments')) {
            $row->loadMissing('attachments');
            foreach ($row->attachments as $attachment) {
                $path = (string) ($attachment->path ?? '');
                if ($path !== '' && is_file($path)) {
                    $attachments[] = new \Illuminate\Http\UploadedFile(
                        $path,
                        (string) ($attachment->original_name ?? basename($path)),
                        $attachment->mime ?: null,
                        null,
                        true
                    );
                }
            }
        }

        try {
            (new MailService())->sendUpit($sender, $toEmail, (string) $row->subject, (string) ($row->body ?? ''), $attachments, $cc, true);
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

    public function searchPartners(Request $request, Tender $tender, PodizvodjacKontaktDirectoryService $directory)
    {
        $this->abortUnlessCanOpen($tender);

        return response()->json([
            'firme' => $directory->searchFirms((string) $request->query('q', '')),
        ]);
    }

    public function storePartnerContact(Request $request, Tender $tender, PartnerMailContact $contacts)
    {
        $this->abortUnlessCanOpen($tender);

        $added = $this->storeSelectedContacts(
            $request,
            $contacts,
            Project::query()->where('tender_id', $tender->id)->first(),
            $tender
        );

        return back()->with(
            $added > 0 ? 'success' : 'error',
            $added > 0
                ? 'Dodato na listu za mail: '.$added.' kontakt(a) iz poslovnog partnera.'
                : 'Izaberite kontakt osobu koja ima email adresu.'
        );
    }

    public function searchProjectPartners(Request $request, Project $project, PodizvodjacKontaktDirectoryService $directory)
    {
        $this->abortUnlessCanAddToProject($project);

        return response()->json([
            'firme' => $directory->searchFirms((string) $request->query('q', '')),
        ]);
    }

    public function storeProjectPartnerContact(Request $request, Project $project, PartnerMailContact $contacts)
    {
        $this->abortUnlessCanAddToProject($project);

        $tender = $project->tender_id ? Tender::query()->find($project->tender_id) : null;
        $added = $this->storeSelectedContacts($request, $contacts, $project, $tender);

        return back()->with(
            $added > 0 ? 'success' : 'error',
            $added > 0
                ? 'Dodato na listu za mail: '.$added.' kontakt(a) iz poslovnog partnera.'
                : 'Izaberite kontakt osobu koja ima email adresu.'
        );
    }

    private function storeSelectedContacts(Request $request, PartnerMailContact $contacts, ?Project $project, ?Tender $tender): int
    {
        $data = $request->validate([
            'partner_id' => 'required|integer|exists:poslovni_partners,id',
            'kontakt_ids' => 'required|array|min:1',
            'kontakt_ids.*' => 'integer',
        ]);

        $partner = PoslovniPartner::query()->findOrFail((int) $data['partner_id']);
        $ids = collect($data['kontakt_ids'])->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique();
        $rows = KontaktOsoba::query()
            ->where('partner_id', $partner->id)
            ->whereIn('id', $ids)
            ->get();

        $added = 0;
        foreach ($rows as $kontakt) {
            if ($contacts->add($partner, $kontakt, $project, $tender)) {
                $added++;
            }
        }

        return $added;
    }

    /** @return array<string, class-string> */
    private function listModels(): array
    {
        return [
            'rfi' => ProjectCommMailRfi::class,
            'rfc' => ProjectCommMailRfc::class,
            'ms' => ProjectCommMailMs::class,
            'mts' => ProjectCommMailMts::class,
            'trm' => ProjectCommMailTrm::class,
            'obavestenja' => ProjectCommMailObavestenja::class,
            'dopisi' => ProjectCommMailDopisi::class,
            'td' => ProjectCommMailTd::class,
            'dopunske_ponude' => ProjectCommMailDopunskePonude::class,
        ];
    }

    private function recipientsFor(Tender $tender, ?Project $project)
    {
        return CommunicationPlan::query()
            ->where(function ($query) use ($tender, $project) {
                $query->where('tender_id', $tender->id);
                if ($project) {
                    $query->orWhere('project_id', $project->id);
                }
            })
            ->where(function ($query) {
                $query->where('inactive', false)->orWhereNull('inactive');
            })
            ->orderBy('company_name')
            ->orderBy('name')
            ->get();
    }

    private function recentMails(Tender $tender)
    {
        if (! Schema::hasTable('project_comm_mail_rfi') || ! Schema::hasColumn('project_comm_mail_rfi', 'tender_id')) {
            return collect();
        }

        $rows = collect();
        foreach ($this->listModels() as $key => $model) {
            $table = (new $model)->getTable();
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($model::query()->where('tender_id', $tender->id)->latest()->limit(12)->get() as $row) {
                $row->list_key = $key;
                $rows->push($row);
            }
        }

        return $rows->sortByDesc(fn ($row) => $row->created_at)->take(20)->values();
    }

    /** @param  array<string, mixed>  $data */
    private function logTargets(array $data): array
    {
        $targets = [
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
        if (! in_array(true, $targets, true)) {
            $targets['rfi'] = true;
        }

        return $targets;
    }

    private function normalizeStatus(string $status): string
    {
        return match (Str::of($status)->lower()->trim()->toString()) {
            'draft', 'nacrt' => 'draft',
            'u_toku', 'u toku' => 'u_toku',
            'potvrdjeno', 'potvrđeno' => 'potvrdjeno',
            default => 'poslato',
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, bool>  $logTargets
     * @param  list<string>  $ccEmails
     * @return list<\Illuminate\Database\Eloquent\Model>
     */
    private function persistLists(Tender $tender, ?Project $project, $sender, $person, array $data, array $logTargets, string $status, $reminderAt, array $ccEmails, bool $awaitApproval): array
    {
        $meta = [
            'communication_plan_id' => $person->id ?? null,
            'company_name' => $person->company_name ?? null,
            'cc' => $ccEmails,
            'source' => 'tender',
            'await_approval' => $awaitApproval,
        ];
        if ($logTargets['ms'] && ! empty($data['ms_group'])) {
            $meta['ms_group'] = (string) $data['ms_group'];
        }
        if ($reminderAt) {
            $meta['reminder_at'] = $reminderAt->toDateString();
        }

        $created = [];
        foreach ($this->listModels() as $key => $model) {
            if (! ($logTargets[$key] ?? false)) {
                continue;
            }
            $table = (new $model)->getTable();
            if (! Schema::hasTable($table)) {
                continue;
            }
            $payload = [
                'tender_id' => $tender->id,
                'project_id' => $project?->id,
                'sent_by' => $sender->id,
                'to_email' => $person->email,
                'to_name' => $person->name,
                'to_position' => $person->position,
                'subject' => (string) $data['subject'],
                'body' => (string) $data['body'],
                'meta' => $meta,
            ];
            if (Schema::hasColumn($table, 'status')) {
                $payload['status'] = $status;
            }
            if (Schema::hasColumn($table, 'reminder_at')) {
                $payload['reminder_at'] = $reminderAt;
            }
            $created[] = $model::query()->create($payload);
        }

        if ($created === []) {
            throw new \RuntimeException('Liste za evidenciju nisu dostupne.');
        }

        return $created;
    }

    /** @param  list<\Illuminate\Http\UploadedFile>  $files */
    private function storeUploadedFiles(Tender $tender, array $files): array
    {
        if ($files === []) {
            return [];
        }

        $dir = storage_path('app/tender-communication/'.$tender->id);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return [];
        }

        $stored = [];
        foreach ($files as $file) {
            $safe = preg_replace('/[^\w.\-]+/u', '_', $file->getClientOriginalName()) ?: 'prilog';
            $target = $dir.'/'.Str::uuid().'_'.$safe;
            if (! @copy($file->getRealPath(), $target)) {
                continue;
            }
            $stored[] = [
                'path' => $target,
                'original_name' => $file->getClientOriginalName() ?: $safe,
                'mime' => $file->getClientMimeType(),
                'size' => $file->getSize(),
            ];
        }

        return $stored;
    }

    /** @param  list<\Illuminate\Database\Eloquent\Model>  $messages */
    private function attachStoredFiles(array $messages, array $stored): void
    {
        if ($stored === [] || ! Schema::hasTable('project_comm_attachments')) {
            return;
        }

        foreach ($messages as $message) {
            foreach ($stored as $file) {
                ProjectCommAttachment::query()->create([
                    'message_table' => $message->getTable(),
                    'message_id' => $message->id,
                    'original_name' => $file['original_name'],
                    'mime' => $file['mime'],
                    'size' => $file['size'],
                    'path' => $file['path'],
                ]);
            }
        }
    }

    private function abortUnlessCanOpen(Tender $tender): void
    {
        $user = auth()->user();
        abort_unless($user, 403);
        abort_unless(
            TenderTeamAccess::canManageUpitiUi($user, $tender)
                || TenderTeamAccess::canManageDocsAndOffersUi($user, $tender)
                || TenderTeamAccess::userInTenderTeam($user, $tender)
                || TenderTeamAccess::canManageTenderUi($user, $tender),
            403,
            'Nemate pristup komunikaciji za ovaj tender.'
        );
    }

    private function abortUnlessCanAddToProject(Project $project): void
    {
        abort_unless(auth()->user(), 403);
        abort_unless(
            \App\Support\CommunicationMatrixAccess::canAddContact(auth()->user(), $project),
            403,
            'Nemate dozvolu da dodate kontakt za mail.'
        );
    }
}
