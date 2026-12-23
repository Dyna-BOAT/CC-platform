<?php

namespace App\Http\Controllers\Ponude;

use App\Http\Adapter\TenderStorage;
use App\Http\Controllers\Controller;
use App\Models\DinamikaIzvodjenja;
use App\Models\Kategorije\GrupaRadova;
use App\Models\ListaPonuda;
use App\Models\ListaPonudaMaterijal;
use App\Models\OsnovneVrsteRadova;
use App\Models\PartnerKategorijeRadova;
use App\Models\PlanNabavka;
use App\Models\PonudaDokument;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Services\Ponude\PonudaObradaActivityLogger;
use App\Models\Tender;
use App\Models\TenderDocument;
use App\Models\User;
use App\Notifications\InvestitorOdgovorioNaUpitNotification;
use App\Notifications\OdgovorNaUpitZaObraduNotification;
use App\Notifications\PonudaIzNabavkeNotification;
use App\Notifications\SaglasnostInvestitoraNotification;
use App\Services\MailService;
use App\Services\Ponude\GmailUpitReplyService;
use App\Services\Ponude\ListaPonudaDocumentUploader;
use App\Services\Ponude\ListaPonudaSearchService;
use App\Services\Ponude\ListaUpitStakeholderNotifier;
use App\Services\Ponude\PartnerEmailUpitStatsService;
use App\Services\Ponude\UlaznePonudeListaSyncService;
use App\Support\ListaUpitStakeholderRecipients;
use App\Support\NotificationSubscriptions;
use App\Support\TenderListVisibility;
use App\Support\TenderTeamAccess;
use App\Support\UpitObradaAccess;
use App\Support\UpitPonudaAccess;
use App\Support\UpitTenderDocumentationAccess;
use App\Support\WorksSiteRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

class ListaPonudaController extends Controller
{
    public function index(Tender $tender)
    {
        $lista = ListaPonuda::where('tender_id', $tender->id);

        return $lista;
    }


    public function show(Request $request, $tenderId)
    {
        $tender = Tender::with('project')->findOrFail($tenderId);
        $restrictedOfferView = TenderTeamAccess::isDocumentationRestrictedUser($request->user());
        if ($restrictedOfferView) {
            abort_unless(
                TenderTeamAccess::canReviewIncomingDocumentation($request->user(), $tender),
                403,
                'Nemate pristup evidenciji ponuda ovog tendera.'
            );
        }

        if (! $restrictedOfferView && ($redirect = $this->redirectToOdgovorPage($request, (int) $tenderId))) {
            return $redirect;
        }

        $poslovniPartneri = PoslovniPartner::query()->visibleInLists()->get();
        $grupeRadova = GrupaRadova::all();
        // dd($poslovniPartneri);
        $ponude = ListaPonuda::where('tender_id', $tenderId)
            ->with([
                'project',
                'poslovniPartner',
                'user',
                'planUgovaranja',
                'documents.poslovniPartner',
                'grupaRadova',
                'grupeRadova',
                'vrstaRadova',
                'pozicijaRadova',
                'materijali',
            ])
            ->when($request->filled('email_status'), function ($q) use ($request) {
                if ($request->input('email_status') === 'nepoznato') {
                    $q->whereNull('email_status');
                } else {
                    $q->where('email_status', $request->input('email_status'));
                }
            })
            ->orderBy('created_at', 'desc')
            ->paginate(10)
            ->appends($request->except('page'));
        $project = $tender?->project;
        $maskForeignOffers = $restrictedOfferView && WorksSiteRoles::limitsOfferView($request->user());
        $ownsOfferOnTender = $maskForeignOffers && ListaPonuda::query()
            ->where('tender_id', $tenderId)
            ->where('user_id', $request->user()->id)
            ->exists();
        if ($restrictedOfferView && ! $ownsOfferOnTender) {
            return view('ponuda.lista-restricted', compact('ponude', 'tender', 'project'));
        }

        // $korisnici koji su slali upite za ovaj tender (za filter "Poslao")
        $posiljaoci = \App\Models\User::whereIn('id', function ($q) use ($tenderId) {
                $q->select('user_id')
                    ->from('lista_ponudas')
                    ->where('tender_id', $tenderId)
                    ->whereNotNull('user_id');
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
        // $ponude = ListaPonuda::all();
        // dd($ponude);
        $importPreview = null;
        try {
            $importPreview = app(UlaznePonudeListaSyncService::class)->preview($tender);
        } catch (\Throwable $e) {
            \Log::warning('Ulazne ponude preview failed', ['tender_id' => $tenderId, 'error' => $e->getMessage()]);
        }

        $failedEmailCount = ListaPonuda::where('tender_id', $tenderId)
            ->whereIn('email_status', [
                ListaPonuda::EMAIL_STATUS_NIJE_POSLATO,
                ListaPonuda::EMAIL_STATUS_DELIMICNO,
            ])
            ->count();

        return view('ponuda.lista', compact('ponude', 'tender', 'project', 'poslovniPartneri', 'grupeRadova', 'posiljaoci', 'importPreview', 'failedEmailCount', 'maskForeignOffers'));
    }

    public function gmailReplies(ListaPonuda $ponuda, GmailUpitReplyService $replies)
    {
        $access = $this->gmailReplyAccess($ponuda);
        if (! $access) {
            return response()->json([
                'message' => 'Odgovore iz Gmail inboxa može pregledati korisnik koji je poslao upit ili administrator.',
            ], 403);
        }

        [$mailboxUser, $viewedAsAdmin] = $access;

        $mockReply = $this->storedMockReply($ponuda);
        if ($mockReply !== null) {
            return response()->json([
                'replies' => [$mockReply],
                'count' => 1,
                'subject' => $ponuda->email_subject,
                'viewed_as_admin' => $viewedAsAdmin,
                'mailbox_owner' => $viewedAsAdmin ? $mailboxUser->name : null,
            ]);
        }

        if (
            ! in_array($ponuda->email_status, [
                ListaPonuda::EMAIL_STATUS_POSLATO,
                ListaPonuda::EMAIL_STATUS_DELIMICNO,
            ], true)
            || ! filled($ponuda->email_subject)
        ) {
            return response()->json([
                'message' => 'Za ovaj red nema uspešno poslatog email upita sa sačuvanim predmetom.',
            ], 422);
        }

        try {
            $items = $replies->replies($mailboxUser, $ponuda, $viewedAsAdmin);
        } catch (\Throwable $e) {
            \Log::warning('Gmail replies lookup failed', [
                'lista_ponuda_id' => $ponuda->id,
                'viewer_id' => Auth::id(),
                'mailbox_user_id' => $mailboxUser->id,
                'error' => $e->getMessage(),
            ]);

            $message = $e->getMessage();
            if ($viewedAsAdmin && str_contains($message, 'Gmail nalog nije povezan')) {
                $message = 'Gmail nalog korisnika koji je poslao upit nije povezan, pa odgovori nisu dostupni.';
            }

            $payload = ['message' => $message];
            if (! $viewedAsAdmin) {
                $payload['reconnect_url'] = route('google.user');
            }

            return response()->json($payload, 422);
        }

        if ($viewedAsAdmin) {
            $items = array_map(function (array $item) {
                $item['gmail_url'] = '';

                return $item;
            }, $items);
        }

        return response()->json([
            'replies' => $items,
            'count' => count($items),
            'subject' => $ponuda->email_subject,
            'viewed_as_admin' => $viewedAsAdmin,
            'mailbox_owner' => $viewedAsAdmin ? $mailboxUser->name : null,
        ]);
    }

    /**
     * Pošiljalac upita čita svoj inbox. Administrator čita isti inbox pošiljaoca,
     * samo za predmet tog upita.
     *
     * @return array{0: User, 1: bool}|null
     */
    private function redirectToOdgovorPage(Request $request, int $tenderId): ?\Illuminate\Http\RedirectResponse
    {
        if (! $request->filled('odgovor')) {
            return null;
        }

        $target = ListaPonuda::query()
            ->where('tender_id', $tenderId)
            ->whereKey((int) $request->input('odgovor'))
            ->first(['id', 'created_at']);
        if (! $target) {
            return null;
        }

        $before = ListaPonuda::query()
            ->where('tender_id', $tenderId)
            ->where(function ($query) use ($target) {
                $query->where('created_at', '>', $target->created_at)
                    ->orWhere(function ($sameTime) use ($target) {
                        $sameTime->where('created_at', $target->created_at)
                            ->where('id', '>', $target->id);
                    });
            })
            ->count();
        $page = intdiv($before, 10) + 1;
        $current = max(1, (int) $request->input('page', 1));
        if ($current === $page) {
            return null;
        }

        return redirect()->route('lista-upita-ponuda', array_merge(
            $request->except('page'),
            [
                'tender' => $tenderId,
                'page' => $page,
                'odgovor' => $target->id,
            ]
        ));
    }

    /**
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function tehnickaPripremaReferenti(ListaPonuda $ponuda)
    {
        return UpitObradaAccess::users($ponuda, 'tp');
    }

    private function gmailReplyAccess(ListaPonuda $ponuda): ?array
    {
        $viewer = Auth::user();
        if (! $viewer) {
            return null;
        }

        $senderId = (int) ($ponuda->user_id ?? 0);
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

    public function gmailReplyAttachment(
        Request $request,
        ListaPonuda $ponuda,
        GmailUpitReplyService $replies
    ) {
        $access = $this->gmailReplyAccess($ponuda);
        if (! $access) {
            abort(403, 'Prilog može otvoriti korisnik koji je poslao upit ili administrator.');
        }

        [$user] = $access;

        $data = $request->validate([
            'message_id' => ['required', 'string', 'max:128'],
            'attachment_id' => ['required', 'string', 'max:512'],
            'attachment_name' => ['nullable', 'string', 'max:255'],
            'attachment_mime' => ['nullable', 'string', 'max:255'],
        ]);
        $attachment = $replies->attachment(
            $user,
            $ponuda,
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

    public function importGmailReplyAttachments(
        Request $request,
        ListaPonuda $ponuda,
        GmailUpitReplyService $replies,
        ListaPonudaDocumentUploader $uploader
    ) {
        $access = $this->gmailReplyAccess($ponuda);
        if (! $access) {
            return response()->json([
                'message' => 'Priloge može dodati korisnik koji je poslao upit ili administrator.',
            ], 403);
        }

        [$user] = $access;

        $data = $request->validate([
            'attachments' => ['required', 'array', 'min:1', 'max:10'],
            'attachments.*.message_id' => ['required', 'string', 'max:128'],
            'attachments.*.attachment_id' => ['required', 'string', 'max:512'],
            'attachments.*.name' => ['nullable', 'string', 'max:255'],
            'attachments.*.mime' => ['nullable', 'string', 'max:255'],
        ]);

        $ponuda->loadMissing(['project', 'poslovniPartner']);
        $tempPaths = [];
        $files = [];

        try {
            foreach ($data['attachments'] as $selected) {
                $attachment = $replies->attachment(
                    $user,
                    $ponuda,
                    $selected['message_id'],
                    $selected['attachment_id'],
                    $selected['name'] ?? null,
                    $selected['mime'] ?? null
                );
                if ($attachment['size'] > 50 * 1024 * 1024) {
                    throw new \RuntimeException('Prilog „'.$attachment['name'].'” je veći od 50 MB.');
                }

                $extension = pathinfo($attachment['name'], PATHINFO_EXTENSION);
                $tempPath = tempnam(sys_get_temp_dir(), 'gmail_offer_');
                if ($tempPath === false) {
                    throw new \RuntimeException('Nije moguće pripremiti Gmail prilog.');
                }
                if ($extension !== '') {
                    $pathWithExtension = $tempPath.'.'.preg_replace('/[^A-Za-z0-9]/', '', $extension);
                    rename($tempPath, $pathWithExtension);
                    $tempPath = $pathWithExtension;
                }
                if (file_put_contents($tempPath, $attachment['data']) === false) {
                    throw new \RuntimeException('Nije moguće sačuvati Gmail prilog za upload.');
                }

                $tempPaths[] = $tempPath;
                $files[] = new \Illuminate\Http\UploadedFile(
                    $tempPath,
                    $attachment['name'],
                    $attachment['mime'],
                    null,
                    true
                );
            }

            $uploadedFiles = $uploader->upload($files, $ponuda, $ponuda->project);
            $added = 0;
            $updated = 0;
            foreach ($uploadedFiles as $file) {
                $existing = PonudaDokument::query()
                    ->where('lista_ponuda_id', $ponuda->id)
                    ->where('filename', $file['name'])
                    ->latest('id')
                    ->first();
                $values = [
                    'user_id' => $user->id,
                    'filename' => $file['name'],
                    'google_file_id' => $file['file_id'],
                    'path' => $file['file_id'],
                    'poslovni_partner_name' => $ponuda->poslovniPartner?->naziv
                        ?? $ponuda->poslovni_partner_name,
                    'poslovni_partner_id' => $ponuda->poslovni_partner_id,
                    'tender_id' => $ponuda->tender_id,
                ];

                if ($existing) {
                    $existing->update($values);
                    $updated++;
                } else {
                    PonudaDokument::create(array_merge($values, [
                        'lista_ponuda_id' => $ponuda->id,
                    ]));
                    $added++;
                }
            }

            return response()->json([
                'message' => "Dokumenti ponude su sačuvani (novi: {$added}, ažurirani: {$updated}).",
                'added' => $added,
                'updated' => $updated,
            ]);
        } catch (\Throwable $e) {
            \Log::warning('Gmail reply attachment import failed', [
                'lista_ponuda_id' => $ponuda->id,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => $e->getMessage()], 422);
        } finally {
            foreach ($tempPaths as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    /**
     * Uvoz ponuda podizvođača sa Drive foldera 1.10.2 Ulazne ponude + iz plan_ugovaranja_files (type=ponuda).
     */
    public function importUlaznePonude(Request $request, $tenderId)
    {
        $tender = Tender::with('project')->findOrFail($tenderId);

        try {
            $stats = app(UlaznePonudeListaSyncService::class)->import($tender);
        } catch (\Throwable $e) {
            \Log::error('importUlaznePonude failed', ['tender_id' => $tenderId, 'error' => $e->getMessage()]);

            return redirect()
                ->route('lista-upita-ponuda', $tenderId)
                ->with('error', 'Uvoz nije uspeo: ' . $e->getMessage());
        }

        $msg = sprintf(
            'Uvoz završen: %d novih stavki na listi. Već na listi: %d. Bez prepoznatog partnera: %d.',
            $stats['imported'],
            $stats['skipped_exists'],
            $stats['skipped_no_partner']
        );

        if (!empty($stats['errors'])) {
            $msg .= ' Greške (' . count($stats['errors']) . '): ' . implode(' | ', array_slice($stats['errors'], 0, 3));
        }

        return redirect()
            ->route('lista-upita-ponuda', $tenderId)
            ->with('success', $msg);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'tender_id' => 'required|exists:tenders,id',
            'project_id' => 'nullable|exists:projects,id',
            'user_id' => 'nullable|exists:users,id',
            'poslovni_partner_id' => 'required|exists:poslovni_partners,id',
            'naziv_ponudjaca' => 'nullable|string|max:255',
            'grupa_radova_id' => 'nullable|integer|exists:grupa_radovas,id',
            'grupe_radova_id' => 'nullable|array',
            'grupe_radova_id.*' => 'integer|exists:grupa_radovas,id',
            'grupa_radova' => 'nullable|string|max:255',
            'vrednost_radova' => 'nullable',
            'valuta_placanja' => 'nullable|in:RSD,EUR,USD',
            'tip_angazovanja' => 'nullable|in:rad,materijal,radimaterijal',
            'materijal' => 'nullable',
            'radimaterijal' => 'nullable',
            'rad' => 'nullable',
            'vrste_radova_id' => 'nullable|array',
            'vrste_radova_id.*' => 'integer|exists:vrsta_radovas,id',
            'pozicije_radova_id' => 'nullable|array',
            'pozicije_radova_id.*' => 'integer|exists:pozicija_radovas,id',
            'materijali_nazivi' => 'nullable|array',
            'materijali_nazivi.*' => 'nullable|string|max:255',
            'materijali_plan_nabavka_id' => 'nullable|array',
            'materijali_plan_nabavka_id.*' => 'nullable',
            'dokument_ponude' => 'nullable|file|max:51200',
            'dokumenti_ponude' => 'nullable|array',
            'dokumenti_ponude.*' => 'file|max:51200',
            'datum_ponude' => 'nullable|date',
            'datum_slanja_ponude' => 'nullable|date',
            'dinamika_placanja' => 'nullable|string|max:5000',
            'odgovor_tekst' => 'nullable|string|max:20000',
        ]);

        $grupaIds = (array) $request->input('grupe_radova_id', []);
        if ($request->filled('grupa_radova_id') && empty($grupaIds)) {
            $grupaIds = [(int) $request->input('grupa_radova_id')];
        }
        $vrstaIds = (array) $request->input('vrste_radova_id', []);
        $pozicijaIds = (array) $request->input('pozicije_radova_id', []);

        // normalize booleans (supports both old checkboxes and new single-select tip)
        $tip = $request->input('tip_angazovanja');
        if ($tip) {
            $data['rad'] = $tip === 'rad';
            $data['materijal'] = $tip === 'materijal';
            $data['radimaterijal'] = $tip === 'radimaterijal';
        } else {
            $data['materijal'] = $request->has('materijal');
            $data['radimaterijal'] = $request->has('radimaterijal');
            $data['rad'] = $request->has('rad');
        }

        // derive project_id if missing (linked tender project; null OK before conversion)
        if (empty($data['project_id'])) {
            $data['project_id'] = $this->resolveListaProjectId((int) $data['tender_id'], null);
        } elseif (! empty($data['project_id'])) {
            $linked = Project::query()->find($data['project_id']);
            if ($linked && empty($linked->tender_id)) {
                Project::query()->whereKey($linked->id)->update(['tender_id' => $data['tender_id']]);
            }
        }

        // derive names
        $partner = PoslovniPartner::find($data['poslovni_partner_id']);
        $data['naziv_ponudjaca'] = $data['naziv_ponudjaca'] ?? ($partner?->naziv ?? null);

        // Keep backward-compatible single grupa_radova_id (first selected group)
        $data['grupa_radova_id'] = $grupaIds[0] ?? null;
        if (!empty($data['grupa_radova_id']) && empty($data['grupa_radova'])) {
            $gr = \App\Models\Kategorije\GrupaRadova::find($data['grupa_radova_id']);
            $data['grupa_radova'] = $gr?->naziv;
        }

        $data['user_id'] = $data['user_id'] ?? Auth::id();
        $data['email_status'] = $data['email_status'] ?? ListaPonuda::EMAIL_STATUS_BEZ_MAILA;
        $data['odgovor_tekst'] = filled($data['odgovor_tekst'] ?? null)
            ? trim((string) $data['odgovor_tekst'])
            : null;

        $ponuda = ListaPonuda::create($data);

        if (!empty($grupaIds)) {
            $ponuda->grupeRadova()->sync($grupaIds);
        }
        if (!empty($vrstaIds)) {
            $ponuda->vrstaRadova()->sync($vrstaIds);
        }
        if (!empty($pozicijaIds)) {
            $ponuda->pozicijaRadova()->sync($pozicijaIds);
        }

        // Materijali (tip: materijal / rad i materijal)
        if (! empty($data['materijal']) || ! empty($data['radimaterijal'])) {
            $request->merge(! empty($data['radimaterijal']) ? ['radimaterijal' => 1] : ['materijal' => 1]);
            $this->syncListaMaterijali($ponuda, $request);
        }

        // Optional upload from "Dodaj ponudu na listu" modal (jedan ili više fajlova)
        $files = [];
        if ($request->hasFile('dokument_ponude')) {
            $files[] = $request->file('dokument_ponude');
        }
        if ($request->hasFile('dokumenti_ponude')) {
            foreach ((array) $request->file('dokumenti_ponude') as $f) {
                if ($f) {
                    $files[] = $f;
                }
            }
        }
        if (! empty($files)) {
            $uploader = app(ListaPonudaDocumentUploader::class);
            $project = ! empty($data['project_id'])
                ? Project::query()->find($data['project_id'])
                : null;
            $uploaded = $uploader->upload($files, $ponuda, $project);
            foreach ($uploaded as $file) {
                PonudaDokument::create([
                    'user_id' => Auth::id(),
                    'lista_ponuda_id' => $ponuda->id,
                    'filename' => $file['name'],
                    'google_file_id' => $file['file_id'],
                    'path' => $file['file_id'],
                    'poslovni_partner_name' => $data['naziv_ponudjaca'] ?? ($partner?->naziv ?? null),
                    'poslovni_partner_id' => $data['poslovni_partner_id'] ?? null,
                    'tender_id' => $data['tender_id'],
                ]);
            }
        }

        app(PonudaObradaActivityLogger::class)->log(
            $ponuda,
            'dodata',
            null,
            null,
            [],
            Auth::id()
        );

        return redirect()->back()->with('success', 'Ponuda uspešno dodata.');
    }

    public function upload(Request $request)
    {
        $userId = Auth::id();
        $ponudaId = $request->lista_ponuda_id;
        $files = $request->file('files');
        $ponuda = $ponudaId ? ListaPonuda::query()->with(['project', 'poslovniPartner'])->find($ponudaId) : null;

        if (! $ponuda) {
            return back()->with('error', 'Ponuda nije pronađena.');
        }

        $project = $request->filled('project_id')
            ? Project::query()->find($request->project_id)
            : null;

        try {
            $uploadedFiles = app(ListaPonudaDocumentUploader::class)->upload(
                is_array($files) ? $files : ($files ? [$files] : []),
                $ponuda,
                $project
            );
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        if ($uploadedFiles === []) {
            return back()->with('error', 'Nije učitan nijedan validan fajl.');
        }

        foreach ($uploadedFiles as $file) {
            PonudaDokument::create([
                'user_id' => $userId ?? 1,
                'lista_ponuda_id' => $ponudaId,
                'filename' => $file['name'],
                'google_file_id' => $file['file_id'],
                'path' => $file['file_id'],
                'poslovni_partner_name' => $request->poslovni_partner_name
                    ?? $ponuda->poslovniPartner?->naziv,
                'poslovni_partner_id' => $request->poslovni_partner_id
                    ?? $ponuda->poslovni_partner_id,
                'tender_id' => $request->tender_id ?? $ponuda->tender_id,
            ]);
        }

        // Sačuvaj vrednost/valutu ponude na ListaPonuda zapisu
        if ($ponudaId) {
            $ponuda = ListaPonuda::find($ponudaId);
            if ($ponuda) {
                if ($request->filled('vrednost_radova')) {
                    $ponuda->vrednost_radova = $request->vrednost_radova;
                }
                if ($request->filled('valuta_placanja')) {
                    $ponuda->valuta_placanja = $request->valuta_placanja;
                }
                $ponuda->save();
            }
        }

        return back()->with('success', 'Fajlovi uspešno uploadovani!');
    }

    public function updateVrednostRadova(Request $request, ListaPonuda $ponuda)
    {
        $validated = $request->validate([
            'vrednost_radova' => 'nullable|string|max:50',
        ]);

        $stara = $ponuda->vrednost_radova;
        $ponuda->vrednost_radova = $validated['vrednost_radova'] ?? null;
        $ponuda->save();

        app(PonudaObradaActivityLogger::class)->log(
            $ponuda,
            'vrednost',
            null,
            null,
            ['stara' => $stara, 'nova' => $ponuda->vrednost_radova]
        );

        return back()->with('success', 'Vrednost radova je ažurirana.');
    }

    public function updateTipAngazovanja(Request $request, ListaPonuda $ponuda)
    {
        $validated = $request->validate([
            'tip_angazovanja' => 'required|in:rad,materijal,radimaterijal',
        ]);

        $stari = $ponuda->radimaterijal ? 'radimaterijal' : ($ponuda->materijal ? 'materijal' : 'rad');
        $tip = $validated['tip_angazovanja'];
        $ponuda->rad = $tip === 'rad';
        $ponuda->materijal = $tip === 'materijal';
        $ponuda->radimaterijal = $tip === 'radimaterijal';
        $ponuda->save();

        app(PonudaObradaActivityLogger::class)->log(
            $ponuda,
            'tip_angazovanja',
            null,
            null,
            ['stari' => $stari, 'novi' => $tip]
        );

        return back()->with('success', 'Tip angažovanja je ažuriran.');
    }

    public function updateOdgovorTekst(Request $request, ListaPonuda $ponuda)
    {
        abort_unless(
            $ponuda->email_status === ListaPonuda::EMAIL_STATUS_BEZ_MAILA,
            422,
            'Ručni odgovor je samo za upit dodat na listu, bez slanja maila iz aplikacije.'
        );

        $data = $request->validate([
            'odgovor_tekst' => ['nullable', 'string', 'max:20000'],
        ]);

        $ponuda->odgovor_tekst = filled($data['odgovor_tekst'] ?? null)
            ? trim((string) $data['odgovor_tekst'])
            : null;
        $ponuda->save();

        return back()->with('success', 'Odgovor je sačuvan.');
    }

    public function proslediOdgovorNaObradu(ListaPonuda $ponuda)
    {
        abort_unless(filled($ponuda->tender_id), 422, 'Upit nije vezan za tender, pa odgovor nema listu.');

        $recipients = NotificationSubscriptions::filterUsers(
            $this->tehnickaPripremaReferenti($ponuda)
                ->reject(fn (User $user) => (int) $user->id === (int) Auth::id())
                ->values(),
            OdgovorNaUpitZaObraduNotification::class
        );

        if ($recipients->isEmpty()) {
            return back()->with('error', 'Na projektu nema referenta tehničke pripreme kome se obaveštenje može poslati.');
        }

        $ponuda->loadMissing(['project', 'tender.project', 'poslovniPartner']);
        $partner = $ponuda->poslovniPartner?->naziv
            ?? $ponuda->naziv_ponudjaca
            ?? 'Kooperant';
        $projectName = $ponuda->project?->name
            ?? $ponuda->tender?->project?->name;

        Notification::send($recipients, new OdgovorNaUpitZaObraduNotification(
            url: route('lista-upita-ponuda', [
                'tender' => $ponuda->tender_id,
                'odgovor' => $ponuda->id,
            ]),
            partnerName: (string) $partner,
            projectName: $projectName,
            listaPonudaId: (int) $ponuda->id,
            tenderId: (int) $ponuda->tender_id,
        ));

        if (Schema::hasColumn('lista_ponudas', 'prosledjeno_obradi_at') && ! $ponuda->prosledjeno_obradi_at) {
            $ponuda->prosledjeno_obradi_at = now();
            $ponuda->save();
        }

        $names = $recipients->pluck('name')->filter()->implode(', ');

        return back()->with('success', 'Obaveštenje je poslato referentu tehničke pripreme'.($names !== '' ? ': '.$names : '').'.');
    }

    public function proslediNaSaglasnostInvestitoru(Request $request, ListaPonuda $ponuda)
    {
        abort_unless(UpitObradaAccess::canAdjust($ponuda), 403, 'Saglasnost može da zatraži referent tehničke pripreme.');
        abort_unless(filled($ponuda->tender_id), 422, 'Upit nije vezan za tender.');
        abort_unless($ponuda->prosledjeno_obradi_at, 422, 'Zahtev još nije prosleđen na obradu.');
        abort_if($ponuda->saglasnost_status === 'saglasnost', 422, 'Investitor je već dao saglasnost.');

        $data = $request->validate([
            'prilagodjena_ponuda' => ['required', 'string', 'max:10000'],
        ]);

        $recipients = NotificationSubscriptions::filterUsers(
            UpitObradaAccess::users($ponuda, 'investitor')
                ->reject(fn (User $user) => (int) $user->id === (int) Auth::id())
                ->values(),
            SaglasnostInvestitoraNotification::class
        );

        if ($recipients->isEmpty()) {
            return back()->with('error', 'Na projektu nema investitora kome se obaveštenje može poslati.');
        }

        $note = trim($data['prilagodjena_ponuda']);
        $ponuda->prilagodjena_ponuda = $note;
        $ponuda->saglasnost_status = 'ceka_investitora';
        $ponuda->investitor_komentar = null;
        $ponuda->investitor_odgovorio_at = null;
        $ponuda->save();

        [$partner, $projectName] = $this->upitPartnerIProjekat($ponuda);
        Notification::send($recipients, new SaglasnostInvestitoraNotification(
            url: route('lista-upita-ponuda', [
                'tender' => $ponuda->tender_id,
                'odgovor' => $ponuda->id,
            ]),
            partnerName: $partner,
            projectName: $projectName,
            prilagodjenaPonuda: $note,
            listaPonudaId: (int) $ponuda->id,
            tenderId: (int) $ponuda->tender_id,
        ));

        $names = $recipients->pluck('name')->filter()->implode(', ');

        return back()->with('success', 'Zahtev za saglasnost je poslat investitoru'.($names !== '' ? ': '.$names : '').'.');
    }

    public function sacuvajSaglasnostInvestitora(Request $request, ListaPonuda $ponuda)
    {
        abort_unless(UpitObradaAccess::canRecordInvestor($ponuda), 403, 'Saglasnost ili komentar unosi investitor.');
        abort_unless($ponuda->saglasnost_status === 'ceka_investitora', 422, 'Zahtev trenutno ne čeka odgovor investitora.');

        $data = $request->validate([
            'odluka' => ['required', 'in:saglasnost,komentar'],
            'investitor_komentar' => ['nullable', 'string', 'max:10000', 'required_if:odluka,komentar'],
        ]);

        $ponuda->saglasnost_status = $data['odluka'];
        $ponuda->investitor_komentar = filled($data['investitor_komentar'] ?? null)
            ? trim((string) $data['investitor_komentar'])
            : null;
        $ponuda->investitor_odgovorio_at = now();
        $ponuda->save();

        $actorId = (int) Auth::id();
        $candidateUsers = $this->tehnickaPripremaReferenti($ponuda);
        if ($data['odluka'] === 'saglasnost') {
            $candidateUsers = $candidateUsers->concat(ListaUpitStakeholderRecipients::forLista($ponuda));
        }

        $recipients = NotificationSubscriptions::filterUsers(
            $candidateUsers
                ->reject(fn (User $user) => $actorId > 0 && (int) $user->id === $actorId)
                ->unique('id')
                ->values(),
            InvestitorOdgovorioNaUpitNotification::class
        );
        $label = $data['odluka'] === 'saglasnost' ? 'Saglasnost investitora je sačuvana.' : 'Komentar investitora je sačuvan.';
        if ($recipients->isEmpty()) {
            $hint = $data['odluka'] === 'saglasnost'
                ? ' Nema primaoca (TP / rukovodilac AG / koordinator / admin), pa obaveštenje nije poslato.'
                : ' Na projektu nema referenta tehničke pripreme, pa obaveštenje nije poslato.';

            return back()->with('success', $label.$hint);
        }

        [$partner, $projectName] = $this->upitPartnerIProjekat($ponuda);
        Notification::send($recipients, new InvestitorOdgovorioNaUpitNotification(
            url: route('lista-upita-ponuda', [
                'tender' => $ponuda->tender_id,
                'odgovor' => $ponuda->id,
            ]),
            partnerName: $partner,
            projectName: $projectName,
            odluka: $data['odluka'],
            komentar: $ponuda->investitor_komentar,
            listaPonudaId: (int) $ponuda->id,
            tenderId: (int) $ponuda->tender_id,
        ));

        return back()->with('success', $label);
    }

    public function potraziPonuduIzNabavke(ListaPonuda $ponuda)
    {
        abort_unless(UpitObradaAccess::canAdjust($ponuda), 403, 'Ponudu iz nabavke traži referent tehničke pripreme.');
        abort_unless($ponuda->saglasnost_status === 'saglasnost', 422, 'Konkretna ponuda se traži tek posle saglasnosti investitora.');
        abort_unless(filled($ponuda->tender_id), 422, 'Upit nije vezan za tender.');

        $recipients = NotificationSubscriptions::filterUsers(
            UpitObradaAccess::users($ponuda, 'nabavka')
                ->reject(fn (User $user) => (int) $user->id === (int) Auth::id())
                ->values(),
            PonudaIzNabavkeNotification::class
        );

        if ($recipients->isEmpty()) {
            return back()->with('error', 'Na projektu nema referenta nabavke kome se obaveštenje može poslati.');
        }

        $ponuda->nabavka_zatrazena_at = now();
        $ponuda->save();

        [$partner, $projectName] = $this->upitPartnerIProjekat($ponuda);
        Notification::send($recipients, new PonudaIzNabavkeNotification(
            url: route('lista-upita-ponuda', [
                'tender' => $ponuda->tender_id,
                'odgovor' => $ponuda->id,
            ]),
            partnerName: $partner,
            projectName: $projectName,
            listaPonudaId: (int) $ponuda->id,
            tenderId: (int) $ponuda->tender_id,
        ));

        $names = $recipients->pluck('name')->filter()->implode(', ');

        return back()->with('success', 'Nabavka je obaveštena da potraži konkretnu ponudu'.($names !== '' ? ': '.$names : '').'.');
    }

    /**
     * Ručno: odobrena ponuda je i poručena → status na planu nabavke (Poruceno / Podizvodjac ugovoreno).
     */
    public function oznaciPoruceno(Request $request, ListaPonuda $ponuda)
    {
        $user = Auth::user();
        abort_unless($user, 403);
        $allowed = $ponuda->userCanManageDocuments($user)
            || UpitObradaAccess::isAdmin($user)
            || UpitObradaAccess::users($ponuda, 'nabavka')->contains(fn (User $u) => (int) $u->id === (int) $user->id);
        abort_unless($allowed, 403, 'Nemate dozvolu da označite porudžbinu.');

        $isApproved = in_array(strtolower(trim((string) ($ponuda->finalna ?? ''))), ['da', 'yes', '1'], true)
            || $ponuda->documents()->where('approved', true)->exists();
        abort_unless($isApproved, 422, 'Prvo odobrite ponudu, pa tek onda označite da je poručena.');

        if (Schema::hasColumn('lista_ponudas', 'poruceno_at') && $ponuda->poruceno_at) {
            return back()->with('info', 'Ova ponuda je već označena kao poručena'
                .($ponuda->poruceno_at ? ' ('.$ponuda->poruceno_at->format('d.m.Y H:i').').' : '.'));
        }

        $data = $request->validate([
            'napomena' => ['nullable', 'string', 'max:5000'],
            'source' => ['nullable', 'string', 'in:poruceno,analiza'],
        ]);
        $source = ($data['source'] ?? 'poruceno') === 'analiza' ? 'analiza' : 'poruceno';

        $result = app(\App\Services\PlanNabavka\SyncPlanNabavkaFromListaPonuda::class)
            ->markOrdered(
                $ponuda->fresh(['materijali', 'documents', 'poslovniPartner']),
                $data['napomena'] ?? null,
                $source
            );

        $status = $result['status'];
        $n = (int) $result['updated'];
        if ($n === 0) {
            return back()->with('warning', 'Ponuda je označena kao poručena, ali nema vezanih stavki plana nabavke (materijal ↔ plan). Status na listi: '.$status.'.');
        }

        $noteHint = filled($data['napomena'] ?? null) ? ' Napomena je sačuvana na planu nabavke.' : '';

        return back()->with('success', "Označeno kao poručeno. Ažurirano stavki plana nabavke: {$n} → {$status}.{$noteHint}");
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function upitPartnerIProjekat(ListaPonuda $ponuda): array
    {
        $ponuda->loadMissing(['project', 'tender.project', 'poslovniPartner']);
        $partner = $ponuda->poslovniPartner?->naziv
            ?? $ponuda->naziv_ponudjaca
            ?? 'Kooperant';
        $projectName = $ponuda->project?->name
            ?? $ponuda->tender?->project?->name;

        return [(string) $partner, $projectName];
    }

    public function update(Request $request, ListaPonuda $ponuda)
    {
        $data = $request->validate([
            'poslovni_partner_id' => 'required|exists:poslovni_partners,id',
            'grupa_radova' => 'nullable|string|max:255',
            'grupa_radova_id' => 'nullable|integer|exists:grupa_radovas,id',
            'grupe_radova_id' => 'nullable|array',
            'grupe_radova_id.*' => 'integer|exists:grupa_radovas,id',
            'vrste_radova_id' => 'nullable|array',
            'vrste_radova_id.*' => 'integer|exists:vrsta_radovas,id',
            'pozicije_radova_id' => 'nullable|array',
            'pozicije_radova_id.*' => 'integer|exists:pozicija_radovas,id',
            'materijali_nazivi' => 'nullable|array',
            'materijali_nazivi.*' => 'nullable|string|max:255',
            'materijali_plan_nabavka_id' => 'nullable|array',
            'materijali_plan_nabavka_id.*' => 'nullable',
            'tip_angazovanja' => 'nullable|in:rad,materijal,radimaterijal',
            'datum_slanja_ponude' => 'nullable|date',
            'vrednost_radova' => 'nullable',
            'ponuda_odbijena' => 'nullable|in:da,ne',
            'finalna' => 'nullable|in:da,ne,yes',
            'razlog_odbijanja' => 'nullable|string|max:5000',
            'dinamika_placanja' => 'nullable|string|max:5000',
            'datum_ponude' => 'nullable|date',
            'valuta_placanja' => 'nullable|string|max:10',
            'sync_dokumenti_partner' => 'nullable|boolean',
        ]);

        $partner = PoslovniPartner::findOrFail($data['poslovni_partner_id']);

        $tip = $data['tip_angazovanja'] ?? null;
        if (! $tip) {
            $tip = $ponuda->radimaterijal ? 'radimaterijal' : ($ponuda->materijal ? 'materijal' : 'rad');
        }
        $isRad = $tip === 'rad' || $tip === 'radimaterijal';
        $isMaterijal = $tip === 'materijal' || $tip === 'radimaterijal';

        $grupaIds = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) ($data['grupe_radova_id'] ?? [])
        ))));
        if (empty($grupaIds) && ! empty($data['grupa_radova_id'])) {
            $grupaIds = [(int) $data['grupa_radova_id']];
        }
        $vrstaIds = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) ($data['vrste_radova_id'] ?? [])
        ))));
        $pozicijaIds = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) ($data['pozicije_radova_id'] ?? [])
        ))));

        $payload = [
            'poslovni_partner_id' => $partner->id,
            'poslovni_partner_name' => $partner->naziv,
            'naziv_ponudjaca' => $partner->naziv,
            'rad' => $tip === 'rad',
            'materijal' => $tip === 'materijal',
            'radimaterijal' => $tip === 'radimaterijal',
            'vrednost_radova' => array_key_exists('vrednost_radova', $data) ? $data['vrednost_radova'] : $ponuda->vrednost_radova,
            'razlog_odbijanja' => $data['razlog_odbijanja'] ?? null,
            'dinamika_placanja' => $data['dinamika_placanja'] ?? null,
            'datum_ponude' => $data['datum_ponude'] ?? null,
            'datum_slanja_ponude' => $data['datum_slanja_ponude'] ?? null,
            'valuta_placanja' => $data['valuta_placanja'] ?? $ponuda->valuta_placanja,
        ];

        if (array_key_exists('ponuda_odbijena', $data)) {
            $payload['ponuda_odbijena'] = $data['ponuda_odbijena'];
        }
        if (array_key_exists('finalna', $data)) {
            $payload['finalna'] = $data['finalna'];
        }

        if ($isRad) {
            $payload['grupa_radova_id'] = $grupaIds[0] ?? null;
            if (! empty($payload['grupa_radova_id'])) {
                $gr = GrupaRadova::find($payload['grupa_radova_id']);
                $payload['grupa_radova'] = $gr?->naziv;
            } else {
                $payload['grupa_radova'] = $data['grupa_radova'] ?? null;
            }
        } else {
            $payload['grupa_radova_id'] = null;
            $materijalNazivi = array_values(array_filter(array_map(
                fn ($n) => trim((string) $n),
                (array) ($data['materijali_nazivi'] ?? [])
            )));
            $payload['grupa_radova'] = $materijalNazivi[0] ?? ($data['grupa_radova'] ?? null);
        }

        $ponuda->update($payload);

        if ($isRad) {
            $ponuda->grupeRadova()->sync($grupaIds);
            $ponuda->vrstaRadova()->sync($vrstaIds);
            $ponuda->pozicijaRadova()->sync($pozicijaIds);
        } else {
            $ponuda->grupeRadova()->sync([]);
            $ponuda->vrstaRadova()->sync([]);
            $ponuda->pozicijaRadova()->sync([]);
        }

        if ($isMaterijal) {
            $mergeTip = [];
            if ($tip === 'materijal') {
                $mergeTip['materijal'] = 1;
            }
            if ($tip === 'radimaterijal') {
                $mergeTip['radimaterijal'] = 1;
            }
            $request->merge($mergeTip);
            $this->syncListaMaterijali($ponuda, $request);
        } elseif ($ponuda->materijali()->exists()) {
            $ponuda->materijali()->delete();
        }

        if ($request->boolean('sync_dokumenti_partner')) {
            PonudaDokument::query()
                ->where('lista_ponuda_id', $ponuda->id)
                ->update([
                    'poslovni_partner_id' => $partner->id,
                    'poslovni_partner_name' => $partner->naziv,
                ]);
        }

        return redirect()->back()->with('success', 'Ponuda uspešno ažurirana.');
    }

    public function updateDokument(Request $request, PonudaDokument $ponudaDokument)
    {
        $data = $request->validate([
            'poslovni_partner_id' => 'required|exists:poslovni_partners,id',
            'sync_lista_ponuda' => 'nullable|boolean',
            'file' => 'nullable|file|max:51200',
        ]);

        $partner = PoslovniPartner::findOrFail($data['poslovni_partner_id']);
        $ponudaDokument->poslovni_partner_id = $partner->id;
        $ponudaDokument->poslovni_partner_name = $partner->naziv;

        if ($request->hasFile('file')) {
            $ponuda = $ponudaDokument->ponuda()->with('project')->first();
            if (! $ponuda) {
                return back()->with('error', 'Povezana ponuda nije pronađena.');
            }

            $project = $ponuda->project;
            $uploadedFiles = app(ListaPonudaDocumentUploader::class)->upload(
                [$request->file('file')],
                $ponuda,
                $project
            );

            if (! empty($uploadedFiles[0])) {
                $ponudaDokument->filename = $uploadedFiles[0]['name'];
                $ponudaDokument->google_file_id = $uploadedFiles[0]['file_id'];
                $ponudaDokument->path = $uploadedFiles[0]['file_id'];
            }
        }

        $ponudaDokument->save();

        if ($request->boolean('sync_lista_ponuda') && $ponudaDokument->lista_ponuda_id) {
            ListaPonuda::query()
                ->where('id', $ponudaDokument->lista_ponuda_id)
                ->update([
                    'poslovni_partner_id' => $partner->id,
                    'poslovni_partner_name' => $partner->naziv,
                ]);
        }

        return back()->with('success', 'Dokument ponude je ažuriran.');
    }

    /**
     * Brisanje jednog dokumenta ponude — samo kada na istoj stavci ima više fajlova.
     */
    public function destroyDokument(Request $request, PonudaDokument $ponudaDokument)
    {
        $user = auth()->user();
        if (! $user) {
            abort(403);
        }

        $ponudaDokument->loadMissing(['ponuda.project', 'ponuda.documents']);
        $ponuda = $ponudaDokument->ponuda;
        if (! $ponuda) {
            return back()->with('error', 'Povezana ponuda nije pronađena.');
        }

        abort_unless($ponudaDokument->userCanDelete($user), 403, 'Nemate pravo da obrišete ovaj dokument.');

        $remaining = $ponuda->documents->where('id', '!=', $ponudaDokument->id)->count();
        if ($remaining < 1) {
            return back()->with('error', 'Poslednji dokument se ne briše ovde — obrišite celu stavku ponude sa liste.');
        }

        $filename = (string) ($ponudaDokument->filename ?: 'dokument');
        $driveIds = array_values(array_filter([
            $ponudaDokument->google_file_id,
            $ponudaDokument->saglasnost_google_file_id,
            $ponudaDokument->revizija_google_file_id,
            $ponudaDokument->odbijena_google_file_id,
        ]));

        app(PonudaObradaActivityLogger::class)->log(
            $ponuda,
            'dokument_obrisan',
            null,
            null,
            ['filename' => $filename]
        );

        if (\Illuminate\Support\Facades\Schema::hasTable('predmer_prepare_drafts')
            && \Illuminate\Support\Facades\Schema::hasColumn('predmer_prepare_drafts', 'ponuda_dokument_id')) {
            \App\Models\PredmerPrepareDraft::query()
                ->where('ponuda_dokument_id', $ponudaDokument->id)
                ->update(['ponuda_dokument_id' => null]);
        }

        $ponudaDokument->delete();
        $ponuda->refreshOdbijenaAfterDocumentChange();
        $this->tryDeleteDokumentDriveFiles($ponuda, $driveIds);

        return back()->with('success', 'Dokument „'.$filename.'” je obrisan. Ostali dokumenti ponude i njihove saglasnosti ostaju.');
    }

    /**
     * @param  list<string>  $fileIds
     */
    private function tryDeleteDokumentDriveFiles(ListaPonuda $ponuda, array $fileIds): void
    {
        $fileIds = array_values(array_unique(array_filter($fileIds)));
        if ($fileIds === []) {
            return;
        }

        $project = $ponuda->project;
        $projectService = null;
        if ($project && filled($project->google_refresh_token)) {
            try {
                $projectService = app(\App\Http\Adapter\ProjectStorage::class)->getDriveServiceForProject($project);
            } catch (\Throwable $e) {
                \Log::warning('Project Drive client for document delete failed', ['error' => $e->getMessage()]);
            }
        }

        $tenderStorage = app(TenderStorage::class);

        foreach ($fileIds as $fileId) {
            $deleted = false;
            if ($projectService) {
                try {
                    $projectService->files->delete($fileId, ['supportsAllDrives' => true]);
                    $deleted = true;
                } catch (\Throwable $e) {
                    // Fajl možda nije na Drive-u projekta.
                }
            }
            if (! $deleted) {
                try {
                    $tenderStorage->deleteFileById((string) $fileId);
                } catch (\Throwable $e) {
                    \Log::warning('Drive delete for offer document failed', [
                        'file_id' => $fileId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
    }

    /**
     * Brisanje zapisa sa liste upita/ponuda.
     * Može: autor unosa (user_id) ili admin/superadmin.
     */
    public function destroy(ListaPonuda $ponuda)
    {
        $user = auth()->user();
        if (! $user) {
            abort(403);
        }

        $isAdmin = $user->hasAnyRole(['admin', 'superadmin']);
        $isOwner = (int) ($ponuda->user_id ?? 0) === (int) $user->id;

        if (! $isAdmin && ! $isOwner) {
            abort(403, 'Možete obrisati samo upite koje ste sami uneli.');
        }

        try {
            // Otkači reference sa plana / dinamike (nema FK cascade)
            if (\Illuminate\Support\Facades\Schema::hasTable('plan_ugovaranjas')
                && \Illuminate\Support\Facades\Schema::hasColumn('plan_ugovaranjas', 'odobrena_lista_ponuda_id')) {
                \App\Models\PlanUgovaranja::query()
                    ->where('odobrena_lista_ponuda_id', $ponuda->id)
                    ->update(['odobrena_lista_ponuda_id' => null]);
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('dinamika_izvodjenjas')
                && \Illuminate\Support\Facades\Schema::hasColumn('dinamika_izvodjenjas', 'odobrena_lista_ponuda_id')) {
                \App\Models\DinamikaIzvodjenja::query()
                    ->where('odobrena_lista_ponuda_id', $ponuda->id)
                    ->update(['odobrena_lista_ponuda_id' => null]);
            }

            $ponuda->documents()->delete();
            $ponuda->grupeRadova()->detach();
            $ponuda->vrstaRadova()->detach();
            $ponuda->pozicijaRadova()->detach();
            if (method_exists($ponuda, 'analizaFiles')) {
                $ponuda->analizaFiles()->detach();
            }
            if (method_exists($ponuda, 'materijali')) {
                $ponuda->materijali()->delete();
            }
            if (method_exists($ponuda, 'evoluacije')) {
                $ponuda->evoluacije()->delete();
            }
        } catch (\Throwable $e) {
            // ignore soft cleanup failures; try hard delete below
        }

        $ponuda->delete();

        return back()->with('success', 'Upit / ponuda je obrisana.');
    }
    public function setFinal(Request $request)
    {
        $request->validate([
            'finalna_ponuda_id' => 'required|exists:lista_ponudas,id',
            'finalni_dokument' => 'required|exists:ponuda_dokuments,id',
        ]);

        // Resetuj sve ostale dokumente
        PonudaDokument::where('lista_ponuda_id', $request->finalna_ponuda_id)
            ->update(['finalni' => null]);

        // Označi izabrani kao finalni
        PonudaDokument::where('id', $request->finalni_dokument)
            ->update(['finalni' => 'da']);

        return back()->with('success', 'Finalni dokument uspešno izabran.');
    }

    public function sendUpitPage(Request $request, $tenderId)
    {
        $data = $this->sendUpitViewData((int) $tenderId);
        $project = $data['project'] ?? null;
        $projectId = (int) ($project?->id ?? $request->input('project_id', 0));

        $fromQuery = $request->filled('dinamika_ids');
        $dinamikaRows = $project
            ? $this->dinamikaRowsForProjectUpit($request, $project)
            : collect();
        if ($dinamikaRows->isEmpty() && $project) {
            $dinamikaRows = $this->latestDinamikaRowsForNewUpit($project, (int) $tenderId);
        }
        $fromDinamika = $this->prefillUpitFromDinamika($dinamikaRows);

        return view('ponuda.sendUpit', array_merge($data, [
            'project' => $project,
            'prefillMaterijali' => $dinamikaRows->isNotEmpty()
                ? []
                : $this->prefillMaterijaliFromPlan($request, $projectId),
            'prefillRad' => $dinamikaRows->isNotEmpty(),
            'prefillEmailBody' => $fromDinamika['body'],
            'prefillGrupa' => $fromDinamika['grupa'],
            'prefillDinamikaRadovi' => $fromDinamika['nazivi'],
            'prefillDinamikaIds' => $dinamikaRows->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'prefillFromPreviousUpit' => ! $fromQuery && $dinamikaRows->isNotEmpty(),
        ]));
    }

    /**
     * Stavke iz poslednjeg upita na ovom tenderu, da „Novi upit“ ponovi isti mail.
     *
     * @return \Illuminate\Support\Collection<int, DinamikaIzvodjenja>
     */
    private function latestDinamikaRowsForNewUpit(Project $project, int $tenderId)
    {
        $lista = ListaPonuda::query()
            ->where('tender_id', $tenderId)
            ->where('project_id', $project->id)
            ->orderByDesc('id')
            ->first();
        if (! $lista) {
            return collect();
        }

        $ids = [];
        foreach (is_array($lista->email_recipients) ? $lista->email_recipients : [] as $row) {
            if (! is_array($row) || ! is_array($row['dinamika_ids'] ?? null)) {
                continue;
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', $row['dinamika_ids']))));
            if ($ids !== []) {
                break;
            }
        }

        if ($ids === []) {
            $names = $this->workNamesFromUpitBody((string) $lista->email_body);
            if ($names === []) {
                return collect();
            }

            return DinamikaIzvodjenja::query()
                ->where('project_id', $project->id)
                ->orderByDesc('verzija_br')
                ->orderByDesc('id')
                ->get()
                ->filter(function ($row) use ($names) {
                    $opis = trim((string) $row->opis_radova);

                    return $opis !== '' && in_array($opis, $names, true);
                })
                ->unique(fn ($row) => trim((string) $row->opis_radova))
                ->sortBy('id')
                ->values();
        }

        return DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get();
    }

    /**
     * @return list<string>
     */
    private function workNamesFromUpitBody(string $body): array
    {
        $names = [];
        if (preg_match_all('/<li>(.*?)<\/li>/su', $body, $matches)) {
            foreach ($matches[1] as $item) {
                $name = trim(html_entity_decode(strip_tags($item), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($name !== '') {
                    $names[] = $name;
                }
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Ponovno slanje upita koji nije uspeo (isti zapis na listi, moguća korekcija).
     */
    public function resendUpitPage(Request $request, $tenderId, ListaPonuda $listaPonuda)
    {
        abort_unless((int) $listaPonuda->tender_id === (int) $tenderId, 404);

        $user = $request->user();
        abort_unless($this->canResendLista($user, $listaPonuda), 403, 'Nemate dozvolu za ponovno slanje ovog upita.');

        $status = (string) ($listaPonuda->email_status ?? '');
        if ($status === ListaPonuda::EMAIL_STATUS_POSLATO) {
            return redirect()
                ->route('lista-upita-ponuda', $tenderId)
                ->with('warning', 'Ovaj upit je već označen kao uspešno poslat. Pošaljite novi upit ako treba.');
        }

        $listaPonuda->load([
            'poslovniPartner.kontakti',
            'grupeRadova',
            'vrstaRadova',
            'pozicijaRadova',
            'materijali',
            'grupaRadova',
            'project',
        ]);

        $project = $listaPonuda->project
            ?? Project::where('tender_id', $tenderId)->first();

        return view('ponuda.sendUpit', array_merge(
            $this->sendUpitViewData((int) $tenderId, $project),
            [
                'project' => $project,
                'resendLista' => $listaPonuda,
                'resendPartnersPrefill' => $this->partnersPrefillForResend($listaPonuda),
            ]
        ));
    }

    private function canResendLista(?User $user, ListaPonuda $lista): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->hasAnyRole(['admin', 'superadmin'])) {
            return true;
        }

        return (int) ($lista->user_id ?? 0) === (int) $user->id;
    }

    /**
     * Sačuvani primaoci za resend (nema prikaza u tabeli).
     *
     * @return list<array{id:int,naziv:string,pib:?string,drzava:?string,emails:list<string>,selected_emails:list<string>,primary:?string}>
     */
    private function partnersPrefillForResend(ListaPonuda $lista): array
    {
        $saved = is_array($lista->email_recipients) ? $lista->email_recipients : [];
        if ($saved !== []) {
            $out = [];
            foreach ($saved as $row) {
                $partnerId = (int) ($row['id'] ?? 0);
                if ($partnerId <= 0) {
                    continue;
                }
                $partner = PoslovniPartner::with('kontakti')->find($partnerId);
                $selected = array_values(array_unique(array_filter(array_map(
                    'strval',
                    (array) ($row['selected_emails'] ?? $row['emails'] ?? [])
                ))));
                $all = $this->emailsForPartner($partner);
                foreach ($selected as $email) {
                    if (! in_array($email, $all, true)) {
                        $all[] = $email;
                    }
                }
                $primary = (string) ($row['primary'] ?? ($selected[0] ?? ($all[0] ?? '')));
                if ($primary !== '' && ! in_array($primary, $selected, true) && $selected !== []) {
                    $primary = $selected[0];
                }

                $out[] = [
                    'id' => $partnerId,
                    'naziv' => (string) ($partner?->naziv ?? $row['naziv'] ?? $lista->naziv_ponudjaca ?? 'Partner'),
                    'pib' => $partner?->pib ?? ($row['pib'] ?? null),
                    'drzava' => $partner?->drzava ?? ($row['drzava'] ?? null),
                    'emails' => array_values(array_unique(array_filter($all))),
                    'selected_emails' => $selected,
                    'primary' => $primary !== '' ? $primary : null,
                ];
            }
            if ($out !== []) {
                return $out;
            }
        }

        // Fallback: jedan partner sa listom (stari upiti bez email_recipients)
        $partner = $lista->poslovniPartner;
        if (! $partner) {
            return [];
        }
        $emails = $this->emailsForPartner($partner);

        return [[
            'id' => (int) $partner->id,
            'naziv' => (string) ($partner->naziv ?? $lista->naziv_ponudjaca ?? 'Partner'),
            'pib' => $partner->pib ?? null,
            'drzava' => $partner->drzava ?? null,
            'emails' => $emails,
            'selected_emails' => $emails,
            'primary' => $emails[0] ?? null,
        ]];
    }

    /**
     * @return list<string>
     */
    private function emailsForPartner(?PoslovniPartner $partner): array
    {
        if (! $partner) {
            return [];
        }
        $emails = [];
        if (! empty($partner->email)) {
            $emails[] = (string) $partner->email;
        }
        foreach ($partner->kontakti ?? [] as $kontakt) {
            if (! empty($kontakt->inactive) || empty($kontakt->email)) {
                continue;
            }
            $emails[] = (string) $kontakt->email;
        }

        return array_values(array_unique(array_filter($emails)));
    }

    /**
     * Snapshot primalaca sa forme (za resend).
     *
     * @param  list<int|string>  $partnerIds
     * @param  array<int|string, mixed>  $partnerEmailsData
     * @param  array<int|string, mixed>  $primaryEmailsData
     * @return list<array{
     *     id:int,
     *     naziv:string,
     *     pib:?string,
     *     drzava:?string,
     *     emails:list<string>,
     *     selected_emails:list<string>,
     *     primary:?string,
     *     actual_to?:?string,
     *     actual_cc?:list<string>,
     *     send_status?:string,
     *     send_error?:?string,
     *     sent_at?:?string
     * }>
     */
    private function buildEmailRecipientsSnapshot(array $partnerIds, array $partnerEmailsData, array $primaryEmailsData): array
    {
        $out = [];
        foreach ($partnerIds as $partnerId) {
            $partnerId = (int) $partnerId;
            if ($partnerId <= 0) {
                continue;
            }
            $partner = PoslovniPartner::query()->find($partnerId);
            $selected = array_values(array_unique(array_filter(array_map(
                'strval',
                (array) ($partnerEmailsData[$partnerId] ?? [])
            ))));
            if ($selected === []) {
                continue;
            }
            $primary = (string) ($primaryEmailsData[$partnerId] ?? '');
            if ($primary === '' || ! in_array($primary, $selected, true)) {
                $primary = $selected[0];
            }

            $out[] = [
                'id' => $partnerId,
                'naziv' => (string) ($partner?->naziv ?? 'Partner'),
                'pib' => $partner?->pib ?? null,
                'drzava' => $partner?->drzava ?? null,
                'emails' => $selected,
                'selected_emails' => $selected,
                'primary' => $primary,
            ];
        }

        return $out;
    }

    /**
     * @param  list<int|string>  $partnerIds
     * @param  list<int|string>  $skippedPartnerIds
     */
    private function buildZeroSendDetail(array $partnerIds, array $skippedPartnerIds): string
    {
        if ($partnerIds === []) {
            return 'Nije izabran nijedan poslovni partner.';
        }

        if ($skippedPartnerIds !== []) {
            $names = PoslovniPartner::query()
                ->whereIn('id', $skippedPartnerIds)
                ->pluck('naziv', 'id');

            $parts = [];
            foreach ($skippedPartnerIds as $pid) {
                $label = $names[$pid] ?? "Partner #{$pid}";
                $parts[] = "{$label} (nema email ili nije označen nijedan email na formi)";
            }

            return 'Nijedan email nije poslat. Proverite: '
                .implode('; ', $parts)
                .'. Dodajte email na kartici partnera i označite ga čekiranjem pri slanju.';
        }

        return 'Nijedan izabrani partner nema označenu email adresu na formi. Označite bar jednu adresu (TO) za svakog partnera.';
    }

    /**
     * @param  list<array<string, mixed>>  $snapshot
     * @return list<array<string, mixed>>
     */
    private function updateEmailRecipientSnapshot(array $snapshot, int $partnerId, array $data): array
    {
        foreach ($snapshot as &$row) {
            if ((int) ($row['id'] ?? 0) !== $partnerId) {
                continue;
            }

            foreach ($data as $key => $value) {
                $row[$key] = $value;
            }

            return $snapshot;
        }
        unset($row);

        return $snapshot;
    }

    /**
     * Globalna lista upita za ponudu — svi tenderi / projekti.
     */
    public function globalLista(Request $request)
    {
        abort_unless($request->user(), 403);

        $projects = $this->projectsForGlobalUpit();
        $tenders = $this->tendersForGlobalUpit($request->user());

        if (! $request->filled('pretraga')) {
            $request->merge(['pretraga' => '1']);
        }

        $ponudePretraga = $this->globalPonudePretraga($request, $projects, $tenders);
        $posiljaociPretraga = User::query()
            ->whereIn('id', ListaPonuda::query()->whereNotNull('user_id')->distinct()->select('user_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('ponuda.lista-upita-global', [
            'projects' => $projects,
            'tenders' => $tenders,
            'ponudePretraga' => $ponudePretraga,
            'posiljaociPretraga' => $posiljaociPretraga,
        ]);
    }

    /**
     * Globalna forma za slanje upita — izbor aktivnog projekta iz padajuće liste.
     * Dostupno direktorima i adminima (kontrolni panel → Slanje upita za ponudu).
     */
    public function sendUpitGlobalPage(Request $request)
    {
        UpitPonudaAccess::authorizeGlobal($request->user());

        $projects = $this->projectsForGlobalUpit();
        $tenders = $this->tendersForGlobalUpit($request->user());
        $project = null;
        $tender = null;

        if ($request->filled('tender')) {
            $tender = $tenders->firstWhere('id', (int) $request->query('tender'));
            if (! $tender) {
                return redirect()
                    ->route('upit-ponuda.global')
                    ->with('error', 'Izabrani tender nije na listi tendera.');
            }
            $project = $tender->project;
        } elseif ($request->filled('project')) {
            $project = $projects->firstWhere('id', (int) $request->query('project'));
            if (! $project) {
                return redirect()
                    ->route('upit-ponuda.global')
                    ->with('error', 'Izabrani projekat nije na listi projekata.');
            }
            if ($project->tender_id) {
                $tender = $tenders->firstWhere('id', (int) $project->tender_id);
            }
        }

        $viewData = [
            'globalUpit' => true,
            'projects' => $projects,
            'tenders' => $tenders,
            'project' => $project,
        ];

        if ($tender) {
            $viewData = array_merge($this->sendUpitViewData((int) $tender->id, $project), $viewData);
            $viewData['tender'] = $tender;
            $viewData['project'] = $project;
        } else {
            $viewData['tender'] = null;
        }

        $viewData['ponudePretraga'] = $this->globalPonudePretraga($request, $projects, $tenders);
        $viewData['posiljaociPretraga'] = \App\Models\User::query()
            ->whereIn('id', ListaPonuda::query()->whereNotNull('user_id')->distinct()->select('user_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('ponuda.sendUpit', $viewData);
    }

    /**
     * HTML fragment forme za slanje upita (globalna stranica, promena projekta).
     */
    public function sendUpitGlobalFormFragment(Request $request, Project $project)
    {
        UpitPonudaAccess::authorizeGlobal($request->user());

        $activeIds = $this->projectsForGlobalUpit()->pluck('id')->map(fn ($id) => (int) $id);
        if (! $activeIds->contains((int) $project->id) || ! $project->tender_id) {
            abort(404, 'Projekat nije dostupan za slanje upita.');
        }

        return view('ponuda.partials.send-upit-form-global', array_merge(
            $this->sendUpitViewData((int) $project->tender_id, $project),
            ['project' => $project]
        ));
    }

    /**
     * HTML fragment forme za slanje upita (globalna stranica, izbor tendera).
     */
    public function sendUpitGlobalTenderFormFragment(Request $request, Tender $tender)
    {
        UpitPonudaAccess::authorizeGlobal($request->user());

        if ($tender->name === 'CONFIG') {
            abort(404);
        }

        if (! TenderListVisibility::userCanView($request->user(), $tender)) {
            abort(403, 'Nemate pristup ovom tenderu.');
        }

        $tender->loadMissing('project');

        return view('ponuda.partials.send-upit-form-global', array_merge(
            $this->sendUpitViewData((int) $tender->id, $tender->project),
            ['project' => $tender->project]
        ));
    }

    /**
     * Pretraga materijala za formu upita (plan nabavke projekta + raniji unosi).
     */
    public function searchMaterijal(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 1) {
            return response()->json([]);
        }

        $projectId = (int) $request->query('project_id');
        $like = '%' . $q . '%';
        $seen = [];
        $results = [];

        if ($projectId > 0) {
            $verzija = PlanNabavka::query()
                ->where('project_id', $projectId)
                ->max('verzija_br') ?? 1;

            $planRows = PlanNabavka::query()
                ->where('project_id', $projectId)
                ->where('verzija_br', $verzija)
                ->where(function ($qq) use ($like) {
                    $qq->where('naziv_materijala', 'like', $like)
                        ->orWhere('opis_materijala', 'like', $like)
                        ->orWhere('pozicija', 'like', $like);
                })
                ->orderBy('naziv_materijala')
                ->limit(25)
                ->get(['id', 'naziv_materijala', 'opis_materijala', 'pozicija', 'jedinica_mere']);

            foreach ($planRows as $row) {
                $naziv = trim((string) ($row->naziv_materijala ?: $row->opis_materijala ?: $row->pozicija));
                if ($naziv === '') {
                    continue;
                }
                $key = mb_strtolower($naziv);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $label = $naziv;
                if ($row->jedinica_mere) {
                    $label .= ' (' . $row->jedinica_mere . ')';
                }
                $results[] = [
                    'naziv' => $naziv,
                    'label' => $label,
                    'plan_nabavka_id' => $row->id,
                    'source' => 'plan',
                ];
            }
        }

        $existing = ListaPonudaMaterijal::query()
            ->where('naziv', 'like', $like)
            ->when($projectId > 0, function ($qq) use ($projectId) {
                $qq->whereHas('listaPonuda', fn ($lq) => $lq->where('project_id', $projectId));
            })
            ->distinct()
            ->orderBy('naziv')
            ->limit(15)
            ->pluck('naziv');

        foreach ($existing as $naziv) {
            $naziv = trim((string) $naziv);
            if ($naziv === '') {
                continue;
            }
            $key = mb_strtolower($naziv);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $results[] = [
                'naziv' => $naziv,
                'label' => $naziv,
                'plan_nabavka_id' => null,
                'source' => 'history',
            ];
        }

        return response()->json(array_slice($results, 0, 30));
    }

    private function syncListaMaterijali(ListaPonuda $lista, Request $request): void
    {
        if (! $request->has('materijal') && ! $request->has('radimaterijal')) {
            return;
        }

        $nazivi = (array) $request->input('materijali_nazivi', []);
        $planIds = (array) $request->input('materijali_plan_nabavka_id', []);
        $hasAnyNaziv = collect($nazivi)->contains(fn ($n) => trim((string) $n) !== '');

        // Resend bez izmene materijala — zadrži postojeće zapise
        if ((int) $request->input('lista_ponuda_id', 0) > 0 && ! $hasAnyNaziv) {
            return;
        }

        $lista->materijali()->delete();

        foreach ($nazivi as $i => $naziv) {
            $naziv = trim((string) $naziv);
            if ($naziv === '') {
                continue;
            }
            $planId = ! empty($planIds[$i]) ? (int) $planIds[$i] : null;

            $lista->materijali()->create([
                'naziv' => $naziv,
                'plan_nabavka_id' => $planId ?: null,
            ]);
        }
    }

    private function globalPonudePretraga(Request $request, $projects, $tenders = null): ?\Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        if (! $request->filled('pretraga')) {
            return null;
        }

        $query = ListaPonuda::query()
            ->with([
                'project:id,name,tender_id,status',
                'tender:id,name',
                'poslovniPartner',
                'user:id,name,email',
                'grupaRadova',
                'grupeRadova',
                'vrstaRadova',
                'pozicijaRadova',
                'documents',
                'materijali',
            ]);

        if ($request->filled('filter_tender_id')) {
            $tenderId = (int) $request->input('filter_tender_id');
            if ($tenders === null || $tenders->contains('id', $tenderId)) {
                $query->where('tender_id', $tenderId);
            }
        } elseif ($request->filled('tender')) {
            $query->where('tender_id', (int) $request->input('tender'));
        } elseif ($request->filled('project')) {
            $filterProject = $projects->firstWhere('id', (int) $request->input('project'));
            if ($filterProject) {
                $query->where('tender_id', $filterProject->tender_id);
            }
        } elseif ($request->filled('filter_project_id')) {
            $filterProject = $projects->firstWhere('id', (int) $request->input('filter_project_id'));
            if ($filterProject) {
                $query->where('tender_id', $filterProject->tender_id);
            }
        }

        app(ListaPonudaSearchService::class)->apply($query, $request);

        return $query->orderByDesc('created_at')
            ->paginate(15)
            ->appends($request->except('page'));
    }

    /**
     * @return \Illuminate\Support\Collection<int, Project>
     */
    private function projectsForGlobalUpit()
    {
        return Project::query()
            ->whereIn('status', ['aktivan', 'neaktivan'])
            ->orderByRaw("CASE WHEN status = 'aktivan' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get(['id', 'name', 'tender_id', 'status']);
    }

    /**
     * @return \Illuminate\Support\Collection<int, Tender>
     */
    private function tendersForGlobalUpit(User $user)
    {
        $query = Tender::query()
            ->where('name', '!=', 'CONFIG')
            ->with('project:id,tender_id,name,status')
            ->orderByDesc('rok_za_predaju')
            ->orderBy('name');

        TenderListVisibility::applyToQuery($query, $user);

        return $query->get(['id', 'name', 'status', 'sektor', 'rok_za_predaju', 'created_by']);
    }

    /**
     * @return array<string, mixed>
     */
    private function sendUpitViewData(int $tenderId, ?Project $project = null): array
    {
        $osnovne_vrste_radova = OsnovneVrsteRadova::all();
        $tender = Tender::with(['documents', 'project'])->findOrFail($tenderId);
        if (! $project) {
            $project = $tender->project ?? Project::where('tender_id', $tenderId)->first();
        }
        $poslovniPartneri = PoslovniPartner::query()->visibleInLists()->get();
        $existingDocs = TenderDocument::where('tender_id', $tenderId)->get();
        if (WorksSiteRoles::limitsOfferView(auth()->user())) {
            $marked = WorksSiteRoles::markedIndex($tenderId);
            $existingDocs = $existingDocs
                ->filter(fn (TenderDocument $doc) => WorksSiteRoles::isMarked($doc->path, $doc->file_id, $marked))
                ->values();
            $tender->setRelation('documents', $existingDocs);
        }
        $tenderDocAccessRecipients = UpitTenderDocumentationAccess::recipientsForProject($project);

        $tenderPrefix = 'Tenderi/' . ($tender->name ?? '');
        $documentsByFolder = $tender->documents
            ->sortBy(fn ($doc) => (string) ($doc->path ?? ''))
            ->groupBy(function ($doc) use ($tenderPrefix) {
                $path = (string) ($doc->path ?? '');
                if ($path === '') {
                    return 'root';
                }
                if (strpos($path, $tenderPrefix) === 0) {
                    $rel = ltrim(substr($path, strlen($tenderPrefix)), '/');

                    return $rel === '' ? 'root' : $rel;
                }

                return $path;
            });

        return compact(
            'tender',
            'project',
            'poslovniPartneri',
            'existingDocs',
            'osnovne_vrste_radova',
            'documentsByFolder',
            'tenderDocAccessRecipients'
        );
    }

    /**
     * Otvori formu za slanje upita za ponudu na nivou projekta
     * (koristi isti ekran kao za tender, ali tender se uzima sa projekta).
     */
    public function sendUpitForProject(Request $request, $projectId)
    {
        $project = Project::findOrFail($projectId);
        $dinamikaRows = $this->dinamikaRowsForProjectUpit($request, $project);

        if (! $project->tender_id) {
            $project = $this->prepareProjectTenderFromDinamika($project);
        }

        $fromDinamika = $this->prefillUpitFromDinamika($dinamikaRows);

        return view('ponuda.sendUpit', array_merge(
            $this->sendUpitViewData((int) $project->tender_id, $project),
            [
                'project' => $project,
                'prefillMaterijali' => $dinamikaRows->isEmpty()
                    ? $this->prefillMaterijaliFromPlan($request, (int) $project->id)
                    : [],
                'prefillRad' => $dinamikaRows->isNotEmpty(),
                'prefillEmailBody' => $fromDinamika['body'],
                'prefillGrupa' => $fromDinamika['grupa'],
                'prefillDinamikaRadovi' => $fromDinamika['nazivi'],
                'prefillDinamikaIds' => $dinamikaRows->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ]
        ));
    }

    /**
     * Project that never went through a tender gets a tender record so the
     * existing offer-inquiry form can be used. Marked nacin_tenderisanja=priprema.
     */
    private function prepareProjectTenderFromDinamika(Project $project): Project
    {
        $tender = Tender::create([
            'created_by' => auth()->id(),
            'name' => $project->name,
            'zavodni_broj' => $project->zavodni_broj,
            'investitor' => filled($project->investitor) ? $project->investitor : '—',
            'projektant' => filled($project->projektant) ? $project->projektant : '—',
            'drzava' => $project->drzava,
            'grad' => $project->grad,
            'adresa' => $project->adresa,
            'nacin_tenderisanja' => 'priprema',
            'napomena' => 'Priprema upita za ponudu iz dinamike. Projekat nije prošao kroz tender.',
            'status' => 'Aktivan',
            'sektor' => 'Tehnicka priprema',
            'sektori' => ['Tehnicka priprema'],
            'rok_za_predaju' => now()->addDays(14),
        ]);

        $project->forceFill(['tender_id' => $tender->id])->save();

        return $project->fresh();
    }

    /**
     * @return \Illuminate\Support\Collection<int, DinamikaIzvodjenja>
     */
    private function dinamikaRowsForProjectUpit(Request $request, Project $project)
    {
        $raw = $request->query('dinamika_ids', []);
        if (is_string($raw)) {
            $raw = preg_split('/[,\s]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        $ids = collect((array) $raw)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return collect();
        }

        return DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, DinamikaIzvodjenja>  $rows
     * @return array{body: ?string, grupa: ?GrupaRadova, nazivi: list<string>}
     */
    private function prefillUpitFromDinamika($rows): array
    {
        if ($rows->isEmpty()) {
            return ['body' => null, 'grupa' => null, 'nazivi' => []];
        }

        $nazivi = $rows
            ->map(fn ($row) => trim((string) $row->opis_radova))
            ->filter(fn ($naziv) => $naziv !== '')
            ->values()
            ->all();

        $items = collect($nazivi)
            ->map(fn ($naziv) => '<li>'.e($naziv).'</li>')
            ->implode('');
        $body = '<p>Poštovani,</p><p>Molimo ponudu za sledeće radove:</p><ul>'.$items.'</ul>';

        $grupaIds = $rows->pluck('grupa_radova_id')->filter()->unique()->values();
        $grupa = $grupaIds->count() === 1
            ? GrupaRadova::query()->find($grupaIds->first())
            : null;

        return ['body' => $body, 'grupa' => $grupa, 'nazivi' => $nazivi];
    }

    /**
     * After the user picks a partner on the send form, store a fictional reply.
     * No Gmail message is sent.
     */
    private function attachMockReplyForChosenPartner(ListaPonuda $lista, Request $request, PoslovniPartner $partner): bool
    {
        $ids = collect((array) $request->input('dinamika_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();
        if ($ids === []) {
            return false;
        }

        $projectId = (int) ($request->input('project_id') ?: $lista->project_id);
        $rows = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get();
        if ($rows->isEmpty()) {
            return false;
        }

        $nazivi = $rows
            ->map(fn ($row) => trim((string) $row->opis_radova))
            ->filter(fn ($naziv) => $naziv !== '')
            ->values();
        $unit = 185000;
        $total = $unit * max(1, $nazivi->count());
        $money = fn (int $amount) => number_format($amount, 2, ',', '.').' RSD';
        $odgovor = "Poštovani,\n\n"
            ."šaljemo fiktivnu ponudu. Mail nije poslat.\n\n"
            .$nazivi->map(fn ($naziv) => '- '.$naziv.' — '.$money($unit))->implode("\n")
            ."\n\nUkupno: ".$money($total)."\n"
            ."Rok izvođenja: 10 radnih dana.\n\n"
            .'S poštovanjem,'."\n".$partner->naziv;

        $email = filled($partner->email) ? (string) $partner->email : 'mock@lokalno.test';
        $sentAt = now();
        $subject = filled($lista->email_subject) ? (string) $lista->email_subject : 'Upit za ponudu';
        $recipients = is_array($lista->email_recipients) ? $lista->email_recipients : [];
        if ($recipients === [] || ! is_array($recipients[0] ?? null)) {
            $recipients = [[
                'id' => $partner->id,
                'naziv' => $partner->naziv,
                'selected_emails' => [$email],
                'primary' => $email,
                'actual_to' => $email,
            ]];
        }
        $recipients[0]['send_status'] = 'sent';
        $recipients[0]['sent_at'] = $sentAt->format('d.m.Y H:i');
        $recipients[0]['actual_to'] = $recipients[0]['actual_to'] ?? $email;
        $recipients[0]['mock'] = true;
        $recipients[0]['dinamika_ids'] = $ids;
        $recipients[0]['mock_reply'] = [
            'id' => 'mock-'.$lista->id.'-'.$sentAt->timestamp,
            'thread_id' => 'mock-thread-'.$lista->id,
            'from' => $partner->naziv.' <'.$email.'>',
            'date' => $sentAt->format('d.m.Y H:i'),
            'subject' => 'Re: '.$subject,
            'body' => $odgovor,
            'is_outgoing' => false,
            'timestamp' => $sentAt->timestamp,
            'attachments' => [],
            'suggest_offer_update' => false,
            'gmail_url' => '',
            'conversation_number' => 1,
            'reply_number' => 1,
            'reply_count' => 1,
        ];

        $lista->fill([
            'email_status' => ListaPonuda::EMAIL_STATUS_POSLATO,
            'email_sent_at' => $sentAt,
            'emails_sent_count' => 1,
            'email_error' => null,
            'odgovor_tekst' => $odgovor,
            'vrednost_radova' => $total,
            'valuta_placanja' => $lista->valuta_placanja ?: 'RSD',
            'datum_ponude' => $sentAt->toDateString(),
            'poslovni_partner_name' => $partner->naziv,
            'email_recipients' => $recipients,
        ]);
        $lista->save();

        return true;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function storedMockReply(ListaPonuda $ponuda): ?array
    {
        $rows = is_array($ponuda->email_recipients) ? $ponuda->email_recipients : [];
        foreach ($rows as $row) {
            if (! is_array($row) || empty($row['mock']) || ! is_array($row['mock_reply'] ?? null)) {
                continue;
            }

            return $row['mock_reply'];
        }

        return null;
    }

    /**
     * Stavke plana nabavke (checkbox sa plana) → predpopuna materijala na formi upita.
     *
     * @return list<array{naziv: string, plan_nabavka_id: int}>
     */
    private function prefillMaterijaliFromPlan(Request $request, int $projectId): array
    {
        $raw = $request->input('plan_nabavka_ids', $request->query('plan_nabavka_ids', []));
        if (is_string($raw)) {
            $raw = preg_split('/[,\s]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        $ids = collect((array) $raw)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($ids === [] || $projectId <= 0) {
            return [];
        }

        $rows = PlanNabavka::query()
            ->where('project_id', $projectId)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get(['id', 'naziv_materijala', 'opis_materijala', 'pozicija']);

        $out = [];
        foreach ($rows as $row) {
            $naziv = trim((string) ($row->naziv_materijala ?: $row->opis_materijala ?: $row->pozicija));
            if ($naziv === '') {
                $naziv = 'Stavka #'.$row->id;
            }
            $out[] = [
                'naziv' => $naziv,
                'plan_nabavka_id' => (int) $row->id,
            ];
        }

        return $out;
    }

    /**
     * Local work does not call Gmail or Drive. Each selected firm gets its own offer row.
     */
    private function saveLocalUpitiOneFirmEach(
        Request $request,
        int $tenderId,
        array $partnerIds,
        array $grupaIds,
        array $vrstaIds,
        array $pozicijaIds,
        array $materijalNazivi,
        bool $isMaterijalTip,
        string $emailSubject,
    ) {
        $resendListaId = (int) $request->input('lista_ponuda_id', 0);
        $partnerEmailsData = (array) $request->input('partner_emails', []);
        $primaryEmailsData = (array) $request->input('partner_primary_email', []);

        if ($resendListaId > 0) {
            $lista = ListaPonuda::query()
                ->where('id', $resendListaId)
                ->where('tender_id', $tenderId)
                ->first();
            if (! $lista) {
                return back()->with('error', 'Upit za ponovno slanje nije pronađen.')->withInput();
            }
            if (! $this->canResendLista(Auth::user(), $lista)) {
                abort(403, 'Nemate dozvolu za ponovno slanje ovog upita.');
            }

            $partnerId = (int) ($lista->poslovni_partner_id ?: ($partnerIds[0] ?? 0));
            $partner = $partnerId > 0 ? PoslovniPartner::query()->find($partnerId) : null;
            $this->fillLocalOneFirmLista($lista, $request, $partner, $grupaIds, $materijalNazivi, $isMaterijalTip, $emailSubject, $partnerEmailsData, $primaryEmailsData);
            $this->syncLocalOneFirmRelations($lista, $request, $grupaIds, $vrstaIds, $pozicijaIds);

            return redirect()
                ->route('lista-upita-ponuda', $tenderId)
                ->with('success', 'Ponuda je sačuvana lokalno za '.($partner?->naziv ?? 'izabranu firmu').'.');
        }

        $partnerIds = array_values(array_unique(array_filter(array_map('intval', $partnerIds))));
        if ($partnerIds === []) {
            return back()->with('error', 'Izaberite jednu firmu.')->withInput();
        }

        $saved = 0;
        foreach ($partnerIds as $partnerId) {
            $partner = PoslovniPartner::query()->find($partnerId);
            if (! $partner) {
                continue;
            }

            $lista = new ListaPonuda([
                'tender_id' => $tenderId,
                'project_id' => $this->resolveListaProjectId($tenderId, $request->input('project_id')),
                'user_id' => $request->input('user_id') ?: Auth::id(),
            ]);
            $this->fillLocalOneFirmLista($lista, $request, $partner, $grupaIds, $materijalNazivi, $isMaterijalTip, $emailSubject, $partnerEmailsData, $primaryEmailsData);
            $this->syncLocalOneFirmRelations($lista, $request, $grupaIds, $vrstaIds, $pozicijaIds);
            $this->attachMockReplyForChosenPartner($lista, $request, $partner);
            $saved++;
        }

        if ($saved === 0) {
            return back()->with('error', 'Izaberite jednu firmu.')->withInput();
        }

        $mocked = $request->filled('dinamika_ids');

        return redirect()
            ->route('lista-upita-ponuda', $tenderId)
            ->with('success', $mocked
                ? 'Upit je označen kao poslat izabranom partneru. Mail nije otišao. Fiktivni odgovor je na listi — Prikaži odgovore.'
                : ($saved === 1
                    ? 'Ponuda je sačuvana lokalno za jednu firmu.'
                    : 'Sačuvano lokalno: '.$saved.' ponuda, svaka za jednu firmu.'));
    }

    private function fillLocalOneFirmLista(
        ListaPonuda $lista,
        Request $request,
        ?PoslovniPartner $partner,
        array $grupaIds,
        array $materijalNazivi,
        bool $isMaterijalTip,
        string $emailSubject,
        array $partnerEmailsData,
        array $primaryEmailsData,
    ): void {
        $partnerId = (int) ($partner?->id ?? 0);
        $lista->fill([
            'project_id' => $request->input('project_id') ?: $lista->project_id,
            'poslovni_partner_id' => $partnerId > 0 ? $partnerId : $lista->poslovni_partner_id,
            'naziv_ponudjaca' => $partner?->naziv ?? $lista->naziv_ponudjaca,
            'grupa_radova' => ($isMaterijalTip && $grupaIds === [] && $materijalNazivi !== [])
                ? $materijalNazivi[0]
                : (isset($grupaIds[0]) ? GrupaRadova::find($grupaIds[0])?->naziv : $lista->grupa_radova),
            'grupa_radova_id' => $grupaIds[0] ?? $lista->grupa_radova_id,
            'materijal' => $request->has('materijal'),
            'radimaterijal' => $request->has('radimaterijal'),
            'rad' => $request->has('rad'),
            'email_status' => ListaPonuda::EMAIL_STATUS_BEZ_MAILA,
            'email_error' => null,
            'emails_sent_count' => 0,
            'email_sent_at' => null,
            'email_subject' => $emailSubject !== '' ? $emailSubject : null,
            'email_body' => filled($request->input('email_body')) ? (string) $request->input('email_body') : $lista->email_body,
            'email_recipients' => $partnerId > 0
                ? ($this->buildEmailRecipientsSnapshot([$partnerId], $partnerEmailsData, $primaryEmailsData) ?: null)
                : null,
        ]);
        $lista->save();
    }

    private function syncLocalOneFirmRelations(
        ListaPonuda $lista,
        Request $request,
        array $grupaIds,
        array $vrstaIds,
        array $pozicijaIds,
    ): void {
        $this->syncListaMaterijali($lista, $request);
        if ($vrstaIds !== []) {
            $lista->vrstaRadova()->sync($vrstaIds);
        }
        if ($pozicijaIds !== []) {
            $lista->pozicijaRadova()->sync($pozicijaIds);
        }
        if ($grupaIds !== []) {
            $lista->grupeRadova()->sync($grupaIds);
        }
    }

    public function sendUpite(Request $request, $tenderId, PartnerEmailUpitStatsService $emailUpitStats)
    {
        $request->merge([
            'email_subject' => trim((string) $request->input('email_subject', '')),
        ]);
        $request->validate([
            'email_subject' => ['required', 'string', 'max:500'],
        ], [
            'email_subject.required' => 'Unesite predmet email poruke.',
        ]);

        // Osiguraj da je partner_emails uvek array
        $partnerEmailsData = $request->input('partner_emails', []);
        if (!is_array($partnerEmailsData)) {
            $partnerEmailsData = [];
        }
        $primaryEmailsData = $request->input('partner_primary_email', []);
        if (!is_array($primaryEmailsData)) {
            $primaryEmailsData = [];
        }

        // Get selected partners and categories
        $partnerIds = array_values(array_unique(array_filter(
            array_map('intval', (array) $request->input('poslovni_partneri_id', [])),
            fn (int $partnerId) => $partnerId > 0
        )));
        $grupaId = $request->input('grupa_radova_id'); // Single value, not array
        $vrstaIds = (array) $request->input('vrste_radova_id', []);
        $pozicijaIds = (array) $request->input('pozicije_radova_id', []);
        $podpozicijaIds = (array) $request->input('podpozicije_radova_id', [null]);

        // Attach categories to ALL selected partners
        if ($grupaId && count($partnerIds) > 0) {
            foreach ($partnerIds as $partnerId) {
                if (!empty($vrstaIds)) {
                    foreach ($vrstaIds as $vrstaId) {
                        if (!empty($pozicijaIds)) {
                            foreach ($pozicijaIds as $pozicijaId) {
                                foreach ($podpozicijaIds as $podpozicijaId) {
                                    PartnerKategorijeRadova::firstOrCreate([
                                        'partner_id' => $partnerId,
                                        'grupa_radova_id' => $grupaId,
                                        'vrsta_radova_id' => $vrstaId,
                                        'pozicija_radova_id' => $pozicijaId,
                                        'podpozicija_radova_id' => $podpozicijaId,
                                    ]);
                                }
                            }
                        } else {
                            // No pozicija selected - just grupa and vrsta
                            PartnerKategorijeRadova::firstOrCreate([
                                'partner_id' => $partnerId,
                                'grupa_radova_id' => $grupaId,
                                'vrsta_radova_id' => $vrstaId,
                                'pozicija_radova_id' => null,
                                'podpozicija_radova_id' => null,
                            ]);
                        }
                    }
                } else {
                    // No vrsta selected - just grupa
                    PartnerKategorijeRadova::firstOrCreate([
                        'partner_id' => $partnerId,
                        'grupa_radova_id' => $grupaId,
                        'vrsta_radova_id' => null,
                        'pozicija_radova_id' => null,
                        'podpozicija_radova_id' => null,
                    ]);
                }
            }
        }

        // Priprema liste ponuda - reuse variables
        $grupaIds = $grupaId ? [$grupaId] : []; // Convert to array for lista ponuda

        $firstPartnerId = $partnerIds[0] ?? null;
        $partner = $firstPartnerId ? PoslovniPartner::find($firstPartnerId) : null;

        $materijalNazivi = array_values(array_filter(array_map(
            fn ($n) => trim((string) $n),
            (array) $request->input('materijali_nazivi', [])
        )));

        $tipCount = ($request->has('materijal') ? 1 : 0)
            + ($request->has('radimaterijal') ? 1 : 0)
            + ($request->has('rad') ? 1 : 0);
        if ($tipCount !== 1) {
            return back()
                ->with('error', 'Izaberite tačno jedan tip upita: Materijal, Rad i materijal ili Samo rad.')
                ->withInput();
        }

        $isMaterijalTip = $request->has('materijal') || $request->has('radimaterijal');

        $emailSubject = trim((string) $request->input('email_subject', ''));

        if (app()->environment('local') || $request->filled('dinamika_ids')) {
            return $this->saveLocalUpitiOneFirmEach(
                $request,
                (int) $tenderId,
                $partnerIds,
                $grupaIds,
                $vrstaIds,
                $pozicijaIds,
                $materijalNazivi,
                $isMaterijalTip,
                $emailSubject,
            );
        }

        $resendListaId = (int) $request->input('lista_ponuda_id', 0);
        $lista = null;
        $isResend = false;

        if ($resendListaId > 0) {
            $lista = ListaPonuda::where('id', $resendListaId)
                ->where('tender_id', $tenderId)
                ->first();
            if (! $lista) {
                return back()->with('error', 'Upit za ponovno slanje nije pronađen.')->withInput();
            }
            if (! $this->canResendLista(Auth::user(), $lista)) {
                abort(403, 'Nemate dozvolu za ponovno slanje ovog upita.');
            }
            if ((string) $lista->email_status === ListaPonuda::EMAIL_STATUS_POSLATO) {
                return redirect()
                    ->route('lista-upita-ponuda', $tenderId)
                    ->with('warning', 'Ovaj upit je već označen kao poslat.');
            }
            $isResend = true;

            // Ažuriraj osnovne podatke ako su promenjeni na formi
            $lista->fill([
                'project_id' => $request->input('project_id') ?: $lista->project_id,
                'poslovni_partner_id' => $partner->id ?? $lista->poslovni_partner_id,
                'naziv_ponudjaca' => $partner->naziv ?? $lista->naziv_ponudjaca,
                'grupa_radova' => ($isMaterijalTip && empty($grupaId) && ! empty($materijalNazivi))
                    ? $materijalNazivi[0]
                    : (isset($grupaIds[0]) ? GrupaRadova::find($grupaIds[0])?->naziv : $lista->grupa_radova),
                'grupa_radova_id' => $grupaIds[0] ?? $lista->grupa_radova_id,
                'materijal' => $request->has('materijal'),
                'radimaterijal' => $request->has('radimaterijal'),
                'rad' => $request->has('rad'),
                'email_status' => ListaPonuda::EMAIL_STATUS_NIJE_POSLATO,
                'email_error' => null,
                'emails_sent_count' => 0,
            ]);
            $lista->save();
        } else {
            try {
                $lista = ListaPonuda::create([
                    'tender_id' => $tenderId,
                    // Tender-stage upiti may have no project yet (before conversion).
                    'project_id' => $this->resolveListaProjectId($tenderId, $request->input('project_id')),
                    'poslovni_partner_id' => $partner->id ?? null,
                    'naziv_ponudjaca' => $partner->naziv ?? null,
                    'user_id' => $request->user_id,
                    'grupa_radova' => ($isMaterijalTip && empty($grupaId) && ! empty($materijalNazivi))
                        ? $materijalNazivi[0]
                        : (isset($grupaIds[0]) ? GrupaRadova::find($grupaIds[0])?->naziv : null),
                    'grupa_radova_id' => $grupaIds[0] ?? null,
                    'materijal' => $request->has('materijal'),
                    'radimaterijal' => $request->has('radimaterijal'),
                    'rad' => $request->has('rad'),
                    'email_status' => ListaPonuda::EMAIL_STATUS_NIJE_POSLATO,
                    'emails_sent_count' => 0,
                ]);
            } catch (\Exception $e) {
                return back()->with('error', 'Greška pri kreiranju ponude: ' . $e->getMessage());
            }
        }

        // Jedan email ka više firmi mora da bude predstavljen kao više upita
        // na listi. Prvi zapis je već kreiran iznad; za ostale firme napravimo
        // zasebne redove sa istim podacima tendera/projekta.
        $listasByPartner = [];
        $uniquePartnerIds = array_values(array_unique(array_map('intval', $partnerIds)));
        if ($uniquePartnerIds === []) {
            $listasByPartner['none'] = $lista;
        } else {
            foreach ($uniquePartnerIds as $index => $partnerId) {
                if ($index === 0) {
                    $partnerLista = $lista;
                } else {
                    $partnerRecord = PoslovniPartner::find($partnerId);
                    $partnerLista = $lista->replicate();
                    $partnerLista->forceFill([
                        'poslovni_partner_id' => $partnerRecord?->id,
                        'naziv_ponudjaca' => $partnerRecord?->naziv,
                        'email_status' => ListaPonuda::EMAIL_STATUS_NIJE_POSLATO,
                        'email_error' => null,
                        'emails_sent_count' => 0,
                        'email_sent_at' => null,
                        'email_recipients' => null,
                    ]);
                    $partnerLista->save();
                }

                $listasByPartner[(string) $partnerId] = $partnerLista;
            }
        }

        foreach ($listasByPartner as $partnerLista) {
            $this->syncListaMaterijali($partnerLista, $request);

            // Sinhronizacija relacija u ListaPonuda
            if (!empty($vrstaIds)) {
                $partnerLista->vrstaRadova()->sync($vrstaIds);
            }
            if (!empty($pozicijaIds)) {
                $partnerLista->pozicijaRadova()->sync($pozicijaIds);
            }
            if (!empty($grupaIds)) {
                $partnerLista->grupeRadova()->sync($grupaIds);
            }
        }

        // Čuvanje lokalnih priloga u tender Drive folderu (Tenderi/{naziv tendera}/…)
        $tender = Tender::findOrFail($tenderId);
        $projectName = null;
        if ($request->filled('project_id')) {
            $project = Project::find($request->project_id);
            $projectName = $project?->name;
        }
        if (! $projectName) {
            $tender->loadMissing('project');
            $projectName = $tender->project?->name;
        }
        if (! $projectName) {
            $projectName = optional(Project::where('tender_id', $tenderId)->first())->name ?? 'Upiti';
        }
        $tenderRoot = 'Tenderi/'.($tender->name ?? 'Tender'.$tenderId);
        $defaultFolderPath = $tenderRoot.'/Upiti za ponudu/'.\Illuminate\Support\Str::slug($projectName);
        $customDrivePath = $this->normalizeAttachmentDrivePath($request->input('attachment_drive_path'));
        if ($customDrivePath !== null) {
            $folderPath = str_starts_with($customDrivePath, 'Tenderi/')
                ? $customDrivePath
                : $tenderRoot.'/'.$customDrivePath;
        } else {
            $folderPath = $defaultFolderPath;
        }

        $upitFiles = $request->file('dokumenti_upit', []);
        $uploadedUpitFileIds = [];
        if (! is_array($upitFiles)) {
            $upitFiles = $upitFiles ? [$upitFiles] : [];
        }
        if (count($upitFiles) > 0) {
            try {
                $tenderStorage = new TenderStorage();
                foreach ($upitFiles as $file) {
                    if (! $file || ! $file->isValid()) {
                        continue;
                    }
                    if ($file->getSize() > 20 * 1024 * 1024) {
                        throw new \RuntimeException('Prilog „'.$file->getClientOriginalName().'” je veći od 20 MB.');
                    }
                    $uploaded = $tenderStorage->uploadFile($folderPath, $file);
                    $uploadedUpitFileIds[] = $uploaded['file_id'];
                    TenderDocument::create([
                        'tender_id' => $tenderId,
                        'folder_id' => $uploaded['folder_id'] ?? null,
                        'file_id' => $uploaded['file_id'],
                        'name' => $uploaded['name'],
                        'path' => $folderPath,
                        'link' => 'https://drive.google.com/file/d/'.$uploaded['file_id'].'/view',
                    ]);
                }
            } catch (\Throwable $e) {
                \Log::warning('Upit: upload fajlova na tender Drive nije uspeo: '.$e->getMessage());
            }
        }

        // Email body dolazi kao HTML iz CKEditora (sadrzi <a>, <br>, ...).
        $docs = TenderDocument::whereIn('id', $request->existing_docs ?? [])->get();
        if (WorksSiteRoles::limitsOfferView(Auth::user())) {
            $marked = WorksSiteRoles::markedIndex((int) $tenderId);
            $docs = $docs
                ->filter(fn (TenderDocument $doc) => WorksSiteRoles::isMarked($doc->path, $doc->file_id, $marked))
                ->values();
        }
        $emailBodyOriginal = (string) $request->email_body;
        $emailBody = $emailBodyOriginal;

        // Sačuvaj predmet, tekst i primaoce (za ponovno slanje ako mail nije uspeo)
        $emailRecipientsSnapshot = $this->buildEmailRecipientsSnapshot($partnerIds, $partnerEmailsData, $primaryEmailsData);

        foreach ($listasByPartner as $partnerKey => $partnerLista) {
            $partnerSnapshot = $partnerKey === 'none'
                ? $emailRecipientsSnapshot
                : array_values(array_filter(
                    $emailRecipientsSnapshot,
                    fn (array $row) => (int) ($row['id'] ?? 0) === (int) $partnerKey
                ));

            $partnerLista->forceFill([
                'email_subject' => $emailSubject !== '' ? $emailSubject : null,
                'email_body' => $emailBodyOriginal !== '' ? $emailBodyOriginal : null,
                'email_recipients' => $partnerSnapshot ?: null,
            ])->save();
        }

        if ($docs->isNotEmpty()) {
            $emailBody .= "<br><strong>Tenderska dokumentacija:</strong><br>";
            foreach ($docs as $doc) {
                $url = $doc->link;
                $emailBody .= "{$doc->name}: <a href=\"{$url}\" target=\"_blank\">{$doc->link}</a><br>";
            }
        }

        // Svi Drive linkovi koji ce biti podeljeni iz ovog upita moraju da imaju
        // permission "Anyone with the link can view" da bi ih primaoci otvorili.
        try {
            $tenderStorage = $tenderStorage ?? new TenderStorage();
            $driveFileIds = [];
            // 1) iz HTML body-ja (linkovi koje je TP ubacila iz modala ili rucno) - fajlovi i folderi
            if (preg_match_all('~drive\.google\.com/(?:file/d/|open\?id=|uc\?id=|drive/folders/|folders/)([A-Za-z0-9_\-]{15,})~i', $emailBody, $m)) {
                $driveFileIds = array_merge($driveFileIds, $m[1]);
            }
            // 2) iz tenderske dokumentacije izabrane kroz "existing_docs"
            foreach ($docs as $doc) {
                if (!empty($doc->file_id)) {
                    $driveFileIds[] = $doc->file_id;
                }
            }
            if (! empty($uploadedUpitFileIds)) {
                $driveFileIds = array_merge($driveFileIds, $uploadedUpitFileIds);
            }
            $driveFileIds = array_values(array_unique(array_filter($driveFileIds)));
            foreach ($driveFileIds as $fid) {
                $tenderStorage->ensureAnyoneWithLinkCanView($fid);
            }

            $docAccessProject = null;
            if ($request->filled('project_id')) {
                $docAccessProject = Project::find($request->project_id);
            }
            if (! $docAccessProject) {
                $docAccessProject = Project::where('tender_id', $tenderId)->first();
            }
            $internalDocEmails = UpitTenderDocumentationAccess::recipientEmailsForProject($docAccessProject);
            if ($internalDocEmails !== []) {
                foreach ($driveFileIds as $fid) {
                    $tenderStorage->ensureUsersCanView($fid, $internalDocEmails);
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('Upit: nije moguce postaviti anyone-with-link permission', [
                'error' => $e->getMessage(),
            ]);
        }

        // Slanje: 1 email po partneru (glavni primalac + ostali u CC)
        // Pre-check: ensure current user has connected Gmail (google_refresh_token)
        $currentUser = Auth::user();
        if (!$currentUser || empty($currentUser->google_refresh_token)) {
            \Log::warning('Upit nije poslat: korisnik nema povezan Gmail nalog', [
                'lista_ponuda_id' => $lista->id,
                'tender_id' => $tenderId,
                'user_id' => $currentUser?->id,
                'user_email' => $currentUser?->email,
            ]);
            foreach ($listasByPartner as $partnerLista) {
                $partnerLista->update([
                    'email_status' => ListaPonuda::EMAIL_STATUS_NIJE_POSLATO,
                    'email_error' => 'Korisnik nema povezan Gmail nalog.',
                    'emails_sent_count' => 0,
                ]);
            }

            return back()->with('error', 'Korisnik nema povezan Gmail nalog. Molimo povežite Gmail nalog u profilu. Upit je sačuvan na listi sa statusom „Email nije poslat”.');
        }

        $mailService = new MailService();

        $upitAttachments = MailService::normalizeAttachments($request->file('dokumenti_upit', []));
        try {
            MailService::assertAttachmentsWithinLimits($upitAttachments);
        } catch (\InvalidArgumentException $e) {
            \Log::warning('Upit nije poslat: prilozi van limita', [
                'lista_ponuda_id' => $lista->id,
                'tender_id' => $tenderId,
                'user_id' => $currentUser->id,
                'error' => $e->getMessage(),
            ]);
            foreach ($listasByPartner as $partnerLista) {
                $partnerLista->update([
                    'email_status' => ListaPonuda::EMAIL_STATUS_NIJE_POSLATO,
                    'email_error' => $e->getMessage(),
                    'emails_sent_count' => 0,
                ]);
            }

            return back()->withInput()->with('error', $e->getMessage() . ' Upit je sačuvan na listi sa statusom „Email nije poslat”.');
        }
        
        $sentCount = 0; // broj partnera kojima je uspešno poslat email
        $errors = [];
        $skippedPartners = []; // partneri preskočeni jer nemaju nijedan email
        $partnerErrors = [];
        $partnerSent = [];

        foreach ($partnerIds as $partnerId) {
            $partnerId = (int) $partnerId;
            $partnerLista = $listasByPartner[(string) $partnerId] ?? $lista;
            $emails = (array)($partnerEmailsData[$partnerId] ?? []);
            $emails = array_values(array_unique(array_filter($emails)));
            if (empty($emails)) {
                $skippedPartners[] = $partnerId;
                $partnerErrors[$partnerId] = 'Partner nema označenu email adresu.';
                \Log::warning('Upit: partner preskočen — nema nijednu email adresu', [
                    'lista_ponuda_id' => $partnerLista->id,
                    'tender_id' => $tenderId,
                    'partner_id' => $partnerId,
                    'partner_naziv' => PoslovniPartner::find($partnerId)?->naziv,
                ]);
                continue;
            }

            $primary = $primaryEmailsData[$partnerId] ?? null;
            if (!$primary || !in_array($primary, $emails, true)) {
                $primary = $emails[0];
            }
            $cc = array_values(array_filter($emails, fn($e) => $e !== $primary));
            $sentAt = now()->toIso8601String();

            try {
                $mailService->sendUpit(
                    $currentUser,
                    $primary,
                    $emailSubject,
                    $emailBody,
                    $upitAttachments,
                    $cc,
                    true // body je HTML iz CKEditora
                );
                $sentCount++;
                $partnerSent[$partnerId] = true;
                $emailRecipientsSnapshot = $this->updateEmailRecipientSnapshot($emailRecipientsSnapshot, (int) $partnerId, [
                    'actual_to' => $primary,
                    'actual_cc' => $cc,
                    'send_status' => 'sent',
                    'send_error' => null,
                    'sent_at' => $sentAt,
                ]);
                $partnerLista->forceFill([
                    'email_recipients' => $this->updateEmailRecipientSnapshot(
                        is_array($partnerLista->email_recipients) ? $partnerLista->email_recipients : [],
                        $partnerId,
                        [
                            'actual_to' => $primary,
                            'actual_cc' => $cc,
                            'send_status' => 'sent',
                            'send_error' => null,
                            'sent_at' => $sentAt,
                        ]
                    ),
                ])->save();
                $emailUpitStats->recordSuccessfulSend((int) $partnerId, $primary, $cc, $sentAt);
            } catch (\Throwable $e) {
                $msg = MailService::friendlySendError($e);
                $errors[] = "Email ka {$primary}: " . $msg;
                $partnerErrors[$partnerId] = $msg;
                $emailRecipientsSnapshot = $this->updateEmailRecipientSnapshot($emailRecipientsSnapshot, (int) $partnerId, [
                    'actual_to' => $primary,
                    'actual_cc' => $cc,
                    'send_status' => 'failed',
                    'send_error' => $msg,
                    'sent_at' => null,
                ]);
                $partnerLista->forceFill([
                    'email_status' => ListaPonuda::EMAIL_STATUS_NIJE_POSLATO,
                    'email_error' => $msg,
                    'email_recipients' => $this->updateEmailRecipientSnapshot(
                        is_array($partnerLista->email_recipients) ? $partnerLista->email_recipients : [],
                        $partnerId,
                        [
                            'actual_to' => $primary,
                            'actual_cc' => $cc,
                            'send_status' => 'failed',
                            'send_error' => $msg,
                            'sent_at' => null,
                        ]
                    ),
                    'emails_sent_count' => 0,
                ])->save();
                \Log::error('Upit: slanje emaila nije uspelo', [
                    'lista_ponuda_id' => $lista->id,
                    'tender_id' => $tenderId,
                    'partner_id' => $partnerId,
                    'to' => $primary,
                    'cc' => $cc,
                    'user_id' => $currentUser->id,
                    'error' => $e->getMessage(),
                    'exception' => get_class($e),
                ]);
            }
        }

        // Svaki red na listi dobija status samo za svog partnera.
        foreach ($listasByPartner as $partnerKey => $partnerLista) {
            if ($partnerKey === 'none') {
                continue;
            }
            $partnerId = (int) $partnerKey;
            if (! isset($partnerSent[$partnerId])) {
                $partnerLista->forceFill([
                    'email_status' => ListaPonuda::EMAIL_STATUS_NIJE_POSLATO,
                    'email_error' => $partnerErrors[$partnerId] ?? 'Email nije poslat.',
                    'emails_sent_count' => 0,
                    'email_sent_at' => null,
                ])->save();
            } else {
                $partnerLista->forceFill([
                    'email_status' => ListaPonuda::EMAIL_STATUS_POSLATO,
                    'email_error' => null,
                    'emails_sent_count' => 1,
                    'email_sent_at' => now(),
                ])->save();
            }
        }

        if ($sentCount > 0 && count($errors) === 0 && $skippedPartners === []) {
            foreach ($listasByPartner as $partnerLista) {
                $listaFresh = $partnerLista->fresh(['materijali', 'project', 'tender.project', 'poslovniPartner']);
                app(\App\Services\PlanNabavka\SyncPlanNabavkaFromListaPonuda::class)
                    ->markInquirySent($listaFresh);
                app(ListaUpitStakeholderNotifier::class)->notifyUpitiPoslati($listaFresh, 1);
            }

            $msg = $isResend
                ? "Ponovno slanje uspešno: {$sentCount} email(ova)."
                : "Uspešno poslato {$sentCount} email(ova).";

            return redirect()
                ->route('lista-upita-ponuda', $tenderId)
                ->with('success', $msg);
        } elseif ($sentCount > 0) {
            \Log::warning('Upit: delimično poslat', [
                'lista_ponuda_id' => $lista->id,
                'tender_id' => $tenderId,
                'sent_count' => $sentCount,
                'errors' => $errors,
                'skipped_partners_bez_emaila' => $skippedPartners,
            ]);
            foreach ($listasByPartner as $partnerKey => $partnerLista) {
                if ($partnerKey === 'none' || ! isset($partnerSent[(int) $partnerKey])) {
                    continue;
                }
                $listaFresh = $partnerLista->fresh(['materijali', 'project', 'tender.project', 'poslovniPartner']);
                app(\App\Services\PlanNabavka\SyncPlanNabavkaFromListaPonude::class)
                    ->markInquirySent($listaFresh);
                app(ListaUpitStakeholderNotifier::class)->notifyUpitiPoslati($listaFresh, 1);
            }

            return back()->with('warning', "Poslato {$sentCount} email(ova). Greške: " . implode(' | ', $errors));
        } else {
            $detail = $errors !== []
                ? implode(' | ', $errors)
                : $this->buildZeroSendDetail($partnerIds, $skippedPartners);
            \Log::error('Upit: nijedan email nije poslat', [
                'lista_ponuda_id' => $lista->id,
                'tender_id' => $tenderId,
                'user_id' => $currentUser->id,
                'user_email' => $currentUser->email,
                'user_name' => $currentUser->name,
                'has_google_refresh_token' => filled($currentUser->google_refresh_token),
                'partner_ids' => $partnerIds,
                'skipped_partners_bez_emaila' => $skippedPartners,
                'partner_emails_from_form' => array_map(
                    fn ($pid) => (array) ($partnerEmailsData[$pid] ?? []),
                    $partnerIds
                ),
                'errors' => $errors,
                'razlog' => $detail,
            ]);
            return back()->with('error', 'Nijedan email nije poslat. ' . $detail);
        }
    }



    /**
     * AJAX: lista foldera unutar tender Drive foldera (Tenderi/{naziv tendera}).
     */
    public function driveListForUpit(Request $request, $tenderId)
    {
        if (! Auth::check()) {
            abort(403);
        }

        $tender = Tender::findOrFail($tenderId);
        $path = trim(str_replace('\\', '/', (string) $request->query('path', '')), '/');
        if (str_contains($path, '..')) {
            return response()->json(['dirs' => [], 'files' => [], 'message' => 'Neispravna putanja.'], 422);
        }

        try {
            $storage = new TenderStorage;
            $tenderRoot = $storage->getOrCreateTenderFolder((string) ($tender->name ?? ('Tender'.$tender->id)));
            $fullPath = $path === '' ? $tenderRoot : trim($tenderRoot.'/'.$path, '/');
            $contents = collect($storage->listContentsReliable($fullPath, false) ?? []);
            $marked = WorksSiteRoles::limitsOfferView(Auth::user())
                ? WorksSiteRoles::markedIndex((int) $tender->id)
                : null;

            return response()->json([
                'dirs' => $contents->filter(fn ($item) => $item->type() === 'dir')
                    ->map(function ($dir) use ($tenderRoot) {
                        $dirPath = $dir->path();
                        $name = basename($dirPath);
                        $relative = trim(preg_replace('#^'.preg_quote($tenderRoot, '#').'/?#', '', $dirPath), '/');

                        return [
                            'id' => $dir->extraMetadata()['id'] ?? null,
                            'name' => $name,
                            'path' => $relative !== '' ? $relative : $name,
                        ];
                    })->values()->all(),
                'files' => $contents->filter(fn ($item) => $item->type() === 'file')
                    ->filter(function ($file) use ($marked) {
                        if ($marked === null) {
                            return true;
                        }

                        return WorksSiteRoles::isMarked(
                            $file->path(),
                            $file->extraMetadata()['id'] ?? null,
                            $marked
                        );
                    })
                    ->map(function ($file) use ($tenderRoot) {
                        $filePath = $file->path();
                        $id = $file->extraMetadata()['id'] ?? null;
                        $relative = trim(preg_replace('#^'.preg_quote($tenderRoot, '#').'/?#', '', $filePath), '/');

                        return [
                            'id' => $id,
                            'name' => basename($filePath),
                            'path' => $relative,
                            'url' => $id ? ('https://drive.google.com/file/d/'.$id.'/view') : null,
                        ];
                    })->values()->all(),
                'path' => $path,
                'root' => 'tender',
            ]);
        } catch (\Throwable $e) {
            return response()->json(['dirs' => [], 'files' => [], 'message' => $e->getMessage()], 500);
        }
    }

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

    /**
     * Prefer explicit project_id, else linked tender project (neaktivan first). Null is OK for tender-only upiti.
     */
    private function resolveListaProjectId(int|string $tenderId, mixed $requestedProjectId): ?int
    {
        $requested = (int) ($requestedProjectId ?: 0);
        if ($requested > 0 && Project::query()->whereKey($requested)->exists()) {
            return $requested;
        }

        $tender = Tender::with('project')->find($tenderId);
        $linked = $tender?->project;
        if (! $linked) {
            return null;
        }

        return (int) $linked->id;
    }

    // public function setFinal(Request $request)
    // {
    //     $request->validate(['finalna_ponuda_id' => 'required|exists:lista_ponudas,id']);

    //     // Reset all ponude finalna
    //     ListaPonuda::where('tender_id', $request->tender_id)->update(['finalna' => 'ne']);

    //     // Set chosen one
    //     $ponuda = ListaPonuda::findOrFail($request->finalna_ponuda_id);
    //     $ponuda->finalna = 'da';
    //     $ponuda->save();

    //     return back()->with('success', 'Finalna ponuda postavljena.');
    // }
}
