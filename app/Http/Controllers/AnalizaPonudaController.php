<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\AnalizaFile;
use App\Models\ListaPonuda;
use App\Models\PonudaDokument;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\Tender;
use App\Models\User;
use App\Support\PonudaOdobravanjeAccess;
use App\Support\UpitPonudaAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class AnalizaPonudaController extends Controller
{
    public function globalSaglasnosti(Request $request)
    {
        $query = PonudaDokument::query()
            ->with([
                'ponuda.project',
                'ponuda.poslovniPartner',
                'ponuda.odustaliUser',
                'tender.project',
                'poslovniPartner',
                'uploader',
                'odobrioUser',
            ])
            ->whereHas('ponuda');

        if ($request->filled('project_id')) {
            $projectId = (int) $request->input('project_id');
            $query->where(function ($q) use ($projectId) {
                $q->whereHas('ponuda', fn ($ponuda) => $ponuda->where('project_id', $projectId))
                    ->orWhereHas('tender.project', fn ($project) => $project->whereKey($projectId));
            });
        }

        if ($request->filled('tender_id')) {
            $query->where('tender_id', (int) $request->input('tender_id'));
        }

        if ($request->filled('poslovni_partner_id')) {
            $partnerId = (int) $request->input('poslovni_partner_id');
            $query->where(function ($q) use ($partnerId) {
                $q->where('poslovni_partner_id', $partnerId)
                    ->orWhereHas('ponuda', fn ($ponuda) => $ponuda->where('poslovni_partner_id', $partnerId));
            });
        }

        if ($request->integer('anotiraj_dokument') > 0) {
            $query->orderByRaw('id = ? DESC', [$request->integer('anotiraj_dokument')]);
        }
        $query->orderByDesc('created_at');

        return view('ponuda.saglasnosti-index', [
            'documents' => $query->paginate(30)->withQueryString(),
            'projects' => Project::query()->orderBy('name')->get(['id', 'name']),
            'tenders' => Tender::query()->orderByDesc('created_at')->get(['id', 'name']),
            'partners' => PoslovniPartner::query()->visibleInLists()->orderBy('naziv')->get(['id', 'naziv']),
            'canMarkOdustali' => \App\Support\PonudaOdobravanjeAccess::canChangeObradaStatus(Auth::user())
                || (Auth::user()?->hasAnyRole(UpitPonudaAccess::REFERENT_ROLES) ?? false),
            'canChangeObradaStatus' => \App\Support\PonudaOdobravanjeAccess::canChangeObradaStatus(Auth::user()),
            'approverUsers' => \App\Support\PonudaOdobravanjeAccess::selectableApprovers(),
        ]);
    }

    public function updateOdustali(Request $request, ListaPonuda $ponuda)
    {
        $user = Auth::user();
        abort_unless(
            PonudaOdobravanjeAccess::canChangeObradaStatus($user)
                || $user?->hasAnyRole(UpitPonudaAccess::REFERENT_ROLES),
            403,
            'Nemate pravo da menjate status odustajanja.'
        );

        $data = $request->validate([
            'odustali' => ['required', 'boolean'],
            'odustali_komentar' => ['nullable', 'required_if:odustali,1', 'string', 'max:255'],
        ]);

        $odustali = $request->boolean('odustali');
        $ponuda->update([
            'odustali' => $odustali,
            'odustali_komentar' => $odustali
                ? trim((string) ($data['odustali_komentar'] ?? ''))
                : null,
            'odustali_user_id' => $odustali ? $user->id : null,
            'odustali_at' => $odustali ? now() : null,
        ]);

        return back()->with(
            'success',
            $odustali
                ? 'Ponuda je označena kao „Odustali”.'
                : 'Oznaka „Odustali” je uklonjena.'
        );
    }

    public function pregledAnaliza(Request $request, $tenderId, $grupaRadova = null)
    {
        $tender = $tenderId instanceof Tender
            ? $tenderId
            : Tender::findOrFail($tenderId);
        $tenderId = (int) $tender->id;

        $podPozicija = PozicijaRadova::all();
        // dd($podPozicija);
        $poslovniPartneri = PoslovniPartner::query()->visibleInLists()->get();
        // dd($poslovniPartneri);
        $query = ListaPonuda::where('tender_id', $tenderId)
            ->with(
                'project',
                'poslovniPartner',
                'odustaliUser',
                'user',
                'planUgovaranja',
                'documents.odobrioUser',
                'documents.uploader',
                'odobrioUser',
                'analizaFiles',
                'grupaRadova',
                'grupeRadova',
                'vrstaRadova',
                'pozicijaRadova',
                'materijali'
            )
            ->orderBy('created_at', 'desc');

        if ($request->has('grupa') && $request->grupa != '') {
            $query->where('grupa_radova_id', $request->grupa == 'null' ? null : $request->grupa);
        }

        $ponude = $query->paginate(10);
        $grupeRadova = GrupaRadova::all();
        $vrstaRadova = VrstaRadova::all();
        $analizaFiles = \App\Models\AnalizaFile::where('tender_id', $tenderId)->get()->groupBy('grupa_radova_id');
        $planItems = \App\Models\PlanUgovaranja::whereHas('project', fn ($q) => $q->where('tender_id', $tenderId))->get();
        $canApproveAny = PonudaOdobravanjeAccess::canApproveAny(Auth::user());
        $approverUsers = PonudaOdobravanjeAccess::selectableApprovers();
        $canMarkOdustali = PonudaOdobravanjeAccess::canChangeObradaStatus(Auth::user())
            || (Auth::user()?->hasAnyRole(UpitPonudaAccess::REFERENT_ROLES) ?? false);
        $predmerProject = $tender->project
            ?? Project::query()->where('tender_id', $tenderId)->first(['id', 'name', 'tender_id']);

        return view('ponuda.analiza', compact(
            'ponude',
            'tender',
            'poslovniPartneri',
            'grupeRadova',
            'vrstaRadova',
            'analizaFiles',
            'planItems',
            'canApproveAny',
            'approverUsers',
            'canMarkOdustali',
            'predmerProject'
        ));
    }
    public function showUploadForm(Tender $tender, GrupaRadova $grupaRadova)
    {
        return view('ponuda.upload_analiza', compact('tender', 'grupaRadova'));
    }

    public function uploadAnaliza(Request $request, Tender $tender, $grupaId = null)
    {
        $request->validate([
            'analiza_files.*' => 'required|file',
        ]);

        $grupa = $grupaId ? GrupaRadova::find($grupaId) : null;

        $userId = Auth::id();
        $files = $request->file('analiza_files');
        $tenderStorage = new \App\Http\Adapter\TenderStorage();

        $uploadedFiles = $tenderStorage->uploadFilesToPonuda($files, 'Analiza');

        $ponudeIds = ListaPonuda::where('tender_id', $tender->id)
            ->when($grupa, fn($q) => $q->where('grupa_radova_id', $grupa->id), fn($q) => $q->whereNull('grupa_radova_id'))
            ->pluck('id');

        foreach ($uploadedFiles as $file) {
            $analizaFile = AnalizaFile::create([
                'filename' => $file['name'],
                'google_file_id' => $file['file_id'],
                'tender_id' => $tender->id,
                'grupa_radova_id' => $grupa ? $grupa->id : null,
            ]);

            // Removed sync to ponude, will be done via linkAnalizaPonuda
        }

        return back()->with('success', 'Analiza uploadovana i ponude povezane.');
    }

    public function odobriPonude(Request $request, Tender $tender, $grupaId = null)
    {
        $odobrenaIds = $this->normalizeOdobrenaDocumentIds($request);
        $grupaKey = $grupaId == 0 ? null : $grupaId;

        $documentsInGrupa = PonudaDokument::query()
            ->whereHas('ponuda', function ($q) use ($tender, $grupaKey) {
                $q->where('tender_id', $tender->id)
                    ->where('grupa_radova_id', $grupaKey);
            })
            ->with('ponuda')
            ->get();

        $this->applyOdobrenjaZaDokumente(
            $documentsInGrupa,
            $odobrenaIds,
            (int) $tender->id,
            $grupaKey,
            $this->normalizeOdobrioByMap($request)
        );

        return back()->with('success', 'Odobrene ponude sačuvane (može ih biti više u grupi).');
    }

    public function linkAnalizaPonuda(Request $request, $tenderId, $grupaRadova = null)
    {
        $uracunatoIds = $request->input('uracunato_documents', []);
        $uracunatoIds = is_array($uracunatoIds) ? array_map('intval', $uracunatoIds) : [];

        $odobrenaIds = $this->normalizeOdobrenaDocumentIds($request);
        $grupaKey = $grupaRadova == 0 ? null : $grupaRadova;

        $documentsInGrupa = PonudaDokument::query()
            ->whereHas('ponuda', function ($q) use ($tenderId, $grupaKey) {
                $q->where('tender_id', $tenderId)
                    ->where('grupa_radova_id', $grupaKey);
            })
            ->with('ponuda')
            ->get();

        $docIds = $documentsInGrupa->pluck('id');

        PonudaDokument::whereIn('id', $docIds)->update(['uracunato_u_izlaznu_ponudu' => false]);
        if (! empty($uracunatoIds)) {
            PonudaDokument::whereIn('id', $uracunatoIds)
                ->whereIn('id', $docIds)
                ->update(['uracunato_u_izlaznu_ponudu' => true]);
        }

        $this->applyOdobrenjaZaDokumente(
            $documentsInGrupa,
            $odobrenaIds,
            (int) $tenderId,
            $grupaKey,
            $this->normalizeOdobrioByMap($request)
        );

        return back()->with('success', 'Uračunato i odobrenje sačuvani (može više odobrenih u grupi).');
    }

    /**
     * Primena odobrenja samo na dokumente koje korisnik sme da menja.
     * Beleži odobrio_user_id (izabran u popup-u) + odobreno_at po dokumentu.
     *
     * @param  \Illuminate\Support\Collection<int, PonudaDokument>  $documentsInGrupa
     * @param  list<int>  $odobrenaIds
     * @param  array<int, int>  $odobrioBy  doc_id => user_id
     */
    private function applyOdobrenjaZaDokumente($documentsInGrupa, array $odobrenaIds, int $tenderId, $grupaKey, array $odobrioBy = []): void
    {
        $user = Auth::user();
        $odobrenaSet = array_fill_keys($odobrenaIds, true);
        $hasOdobrioCol = Schema::hasColumn('ponuda_dokuments', 'odobrio_user_id');
        $hasOdobrenoAtCol = Schema::hasColumn('ponuda_dokuments', 'odobreno_at');

        foreach ($documentsInGrupa as $doc) {
            if (! PonudaOdobravanjeAccess::canApproveDokument($user, $doc)) {
                continue;
            }

            $shouldApprove = isset($odobrenaSet[(int) $doc->id]);
            $wasApproved = (bool) $doc->approved;

            if ($shouldApprove) {
                $payload = ['approved' => true];
                $selectedApproverId = (int) ($odobrioBy[(int) $doc->id] ?? 0);
                $approver = $selectedApproverId > 0 ? User::query()->find($selectedApproverId) : null;
                if (! PonudaOdobravanjeAccess::isSelectableApprover($approver)) {
                    $approver = PonudaOdobravanjeAccess::canApproveAny($user) ? $user : null;
                    $selectedApproverId = (int) ($approver?->id ?? 0);
                }

                // Novo odobrenje ili promena odobravaoca iz popup-a
                if ($hasOdobrioCol && $selectedApproverId > 0) {
                    if (! $wasApproved || empty($doc->odobrio_user_id) || (int) $doc->odobrio_user_id !== $selectedApproverId) {
                        $payload['odobrio_user_id'] = $selectedApproverId;
                    }
                } elseif ($hasOdobrioCol && (! $wasApproved || empty($doc->odobrio_user_id))) {
                    $payload['odobrio_user_id'] = $user?->id;
                }

                if ($hasOdobrenoAtCol && (! $wasApproved || empty($doc->odobreno_at))) {
                    $payload['odobreno_at'] = now();
                }
                $doc->update($payload);
            } elseif ($wasApproved) {
                $payload = ['approved' => false];
                if ($hasOdobrioCol) {
                    $payload['odobrio_user_id'] = null;
                }
                if ($hasOdobrenoAtCol) {
                    $payload['odobreno_at'] = null;
                }
                $doc->update($payload);
            }
        }

        // Sync finalna na listama u grupi prema stvarno odobrenim dokumentima
        $listaIdsInGrupa = ListaPonuda::where('tender_id', $tenderId)
            ->where('grupa_radova_id', $grupaKey)
            ->pluck('id');

        foreach ($listaIdsInGrupa as $listaId) {
            $approvedQuery = PonudaDokument::where('lista_ponuda_id', $listaId)
                ->where('approved', true);
            if ($hasOdobrenoAtCol) {
                $approvedQuery->orderByDesc('odobreno_at');
            }
            $approvedDocs = $approvedQuery
                ->orderByDesc('id')
                ->get(['id', 'odobrio_user_id']);

            if ($approvedDocs->isEmpty()) {
                ListaPonuda::where('id', $listaId)->update([
                    'finalna' => 'ne',
                    'odobrio_user_id' => null,
                ]);
            } else {
                $lastApprover = $approvedDocs->firstWhere('odobrio_user_id', '!=', null)?->odobrio_user_id
                    ?? $user?->id;
                ListaPonuda::where('id', $listaId)->update([
                    'finalna' => 'yes',
                    'odobrio_user_id' => $lastApprover,
                ]);
            }
        }

        $effectiveApprovedIds = PonudaDokument::query()
            ->whereHas('ponuda', function ($q) use ($tenderId, $grupaKey) {
                $q->where('tender_id', $tenderId)
                    ->where('grupa_radova_id', $grupaKey);
            })
            ->where('approved', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Jedna odobrena → poveži planove grupe; više → ručno uparivanje
        if (count($effectiveApprovedIds) === 1) {
            $odobrenaDocumentId = $effectiveApprovedIds[0];
            $document = PonudaDokument::find($odobrenaDocumentId);
            $listaPonudaId = $document?->lista_ponuda_id;

            $plans = \App\Models\PlanUgovaranja::whereHas('project', fn ($q) => $q->where('tender_id', $tenderId))
                ->where('grupa_radova_id', $grupaKey)
                ->get();

            foreach ($plans as $plan) {
                $currentStatus = strtolower(trim((string) ($plan->status ?? '')));
                $isUgovoren = $currentStatus === 'ugovoreno';

                $plan->update([
                    'odobrena_document_id' => $odobrenaDocumentId,
                    'odobrena_lista_ponuda_id' => $listaPonudaId,
                    'status' => $isUgovoren ? $plan->status : 'u toku ugovaranja',
                ]);
            }
        }
    }

    /**
     * @return list<int>
     */
    private function normalizeOdobrenaDocumentIds(Request $request): array
    {
        $raw = $request->input('odobrena_documents', $request->input('odobrena_document'));
        if ($raw === null || $raw === '' || $raw === 0 || $raw === '0') {
            return [];
        }

        $ids = is_array($raw) ? $raw : [$raw];

        return array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));
    }

    /**
     * @return array<int, int> doc_id => user_id
     */
    private function normalizeOdobrioByMap(Request $request): array
    {
        $raw = $request->input('odobrio_by', []);
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $docId => $userId) {
            $docId = (int) $docId;
            $userId = (int) $userId;
            if ($docId > 0 && $userId > 0) {
                $out[$docId] = $userId;
            }
        }

        return $out;
    }

    public function updateKategorije(Request $request, $ponudaId)
    {
        $ponuda = ListaPonuda::findOrFail($ponudaId);

        $isRad = (bool) $ponuda->rad || (bool) $ponuda->radimaterijal;
        $isMaterijal = (bool) $ponuda->materijal || (bool) $ponuda->radimaterijal;

        if ($isRad) {
            $grupeIds = array_filter((array) $request->input('grupe_radova_ids', []), fn ($v) => ! empty($v));
            $ponuda->grupa_radova_id = $grupeIds[0] ?? ($request->input('grupa_radova_id') ?: null);
            $ponuda->save();

            $vrstaIds = array_filter($request->input('vrsta_radova_ids', []), fn ($v) => ! empty($v));
            $ponuda->vrstaRadova()->sync($vrstaIds);

            $pozicijaIds = array_filter($request->input('pozicija_radova_ids', []), fn ($v) => ! empty($v));
            $ponuda->pozicijaRadova()->sync($pozicijaIds);

            if (method_exists($ponuda, 'grupeRadova')) {
                $ponuda->grupeRadova()->sync($grupeIds);
            }
        }

        if ($isMaterijal) {
            $this->syncMaterijali($ponuda, $request);
        } elseif ($ponuda->materijali()->exists()) {
            $ponuda->materijali()->delete();
        }

        return back()->with('success', 'Kategorije radova ažurirane za ponudu.');
    }

    private function syncMaterijali(ListaPonuda $ponuda, Request $request): void
    {
        $nazivi = (array) $request->input('materijali_nazivi', []);
        $planIds = (array) $request->input('materijali_plan_nabavka_id', []);

        $ponuda->materijali()->delete();

        foreach ($nazivi as $i => $naziv) {
            $naziv = trim((string) $naziv);
            if ($naziv === '') {
                continue;
            }

            $planId = ! empty($planIds[$i]) ? (int) $planIds[$i] : null;

            $ponuda->materijali()->create([
                'naziv' => $naziv,
                'plan_nabavka_id' => $planId ?: null,
            ]);
        }
    }

    public function setRevidovanje(Request $request, ListaPonuda $ponuda)
    {
        // Minimal protection: only authenticated users that can access this tender.
        if (!Auth::check()) abort(403);

        // If column not migrated yet, fail gracefully.
        if (!Schema::hasColumn('lista_ponudas', 'revidovanje')) {
            return response()->json(['success' => false, 'error' => 'Kolona revidovanje ne postoji (migracija nije puštena).'], 400);
        }

        $data = $request->validate([
            'revidovanje' => 'required|boolean',
            'comment' => 'nullable|string|max:5000',
        ]);

        $checked = (bool) $data['revidovanje'];
        $comment = trim((string) ($data['comment'] ?? ''));

        if ($checked && $comment === '') {
            return response()->json([
                'success' => false,
                'error' => 'Komentar je obavezan kada vraćate ponudu na reviziju.',
            ], 422);
        }

        // Ako je već vraćeno na reviziju i postoji autor komentara, izmenu komentara
        // može da uradi autor ili admin.
        if (
            $checked
            && $ponuda->revidovanje
            && Schema::hasColumn('lista_ponudas', 'revidovanje_comment_user_id')
            && $ponuda->revidovanje_comment_user_id !== null
            && (int) $ponuda->revidovanje_comment_user_id !== (int) Auth::id()
            && ! PonudaOdobravanjeAccess::isAdmin(Auth::user())
        ) {
            return response()->json([
                'success' => false,
                'error' => 'Samo korisnik koji je uneo komentar može da ga izmeni.',
            ], 403);
        }

        $ponuda->revidovanje = $checked;
        if ($checked) {
            if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment')) {
                $ponuda->revidovanje_comment = $comment;
            }
            if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment_user_id')) {
                $ponuda->revidovanje_comment_user_id = Auth::id();
            }
            if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment_at')) {
                $ponuda->revidovanje_comment_at = now();
            }
        } else {
            if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment')) {
                $ponuda->revidovanje_comment = null;
            }
            if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment_user_id')) {
                $ponuda->revidovanje_comment_user_id = null;
            }
            if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment_at')) {
                $ponuda->revidovanje_comment_at = null;
            }
        }
        $ponuda->save();

        return response()->json(['success' => true, 'revidovanje' => (bool) $ponuda->revidovanje]);
    }

    public function odobriDokument(Request $request, PonudaDokument $ponudaDokument)
    {
        $user = Auth::user();
        $ponudaDokument->loadMissing('ponuda');
        abort_unless(PonudaOdobravanjeAccess::canApproveDokument($user, $ponudaDokument), 403);

        $data = $request->validate([
            'approved' => ['required', 'boolean'],
            'odobrio_user_id' => ['nullable', 'integer'],
        ]);

        $approved = $request->boolean('approved');
        $tenderId = (int) ($ponudaDokument->tender_id ?: $ponudaDokument->ponuda?->tender_id);
        $grupaKey = $ponudaDokument->ponuda?->grupa_radova_id;

        $this->applyOdobrenjaZaDokumente(
            collect([$ponudaDokument]),
            $approved ? [(int) $ponudaDokument->id] : [],
            $tenderId,
            $grupaKey,
            $approved && ! empty($data['odobrio_user_id'])
                ? [(int) $ponudaDokument->id => (int) $data['odobrio_user_id']]
                : []
        );

        return response()->json(['success' => true, 'approved' => $approved]);
    }

    public function dodajPonudu(Request $request, $tenderId)
    {
        $request->validate([
            'grupa_radova_id' => 'required|exists:grupa_radovas,id',
            'dokument_ponude' => 'nullable|file|max:51200',
            'tip_angazovanja' => 'nullable|in:rad,materijal,radimaterijal',
            'valuta_placanja' => 'nullable|in:RSD,EUR',
        ]);

        $tender = Tender::findOrFail($tenderId);
        $project = \App\Models\Project::where('tender_id', $tenderId)->first();

        $tip = $request->input('tip_angazovanja', 'rad');
        $ponuda = ListaPonuda::create([
            'tender_id' => $tender->id,
            'project_id' => $project?->id,
            'user_id' => auth()->id(),
            'grupa_radova_id' => $request->input('grupa_radova_id'),
            'poslovni_partner_id' => $request->input('poslovni_partner_id') ?: null,
            'naziv_ponudjaca' => $request->input('naziv_ponudjaca'),
            'vrednost_radova' => $request->input('vrednost_radova'),
            'valuta_placanja' => $request->input('valuta_placanja'),
            'rad' => $tip === 'rad',
            'materijal' => $tip === 'materijal',
            'radimaterijal' => $tip === 'radimaterijal',
        ]);

        if ($request->hasFile('dokument_ponude')) {
            $tenderStorage = new \App\Http\Adapter\TenderStorage();
            $uploaded = $tenderStorage->uploadFilesToPonuda([$request->file('dokument_ponude')]);

            if (!empty($uploaded)) {
                \App\Models\PonudaDokument::create([
                    'user_id' => auth()->id(),
                    'lista_ponuda_id' => $ponuda->id,
                    'filename' => $uploaded[0]['name'],
                    'google_file_id' => $uploaded[0]['file_id'],
                    'path' => $uploaded[0]['file_id'],
                    'poslovni_partner_name' => $request->input('naziv_ponudjaca'),
                    'poslovni_partner_id' => $request->input('poslovni_partner_id') ?: null,
                    'tender_id' => $tender->id,
                ]);
            }
        }

        return back()->with('success', 'Ponuda uspešno dodata na listu.');
    }

    public function uploadSaglasnost(Request $request, $ponudaDokumentId)
    {
        $request->validate([
            'saglasnost_file' => 'required|file|max:51200',
        ]);

        $document = \App\Models\PonudaDokument::with('ponuda')->findOrFail($ponudaDokumentId);
        abort_unless(PonudaOdobravanjeAccess::canAnnotateDokument(Auth::user(), $document), 403);
        $tenderId = $document->ponuda->tender_id ?? null;
        if (!$tenderId) {
            return back()->with('error', 'Dokument nije povezan sa tenderom.');
        }

        $tenderStorage = new \App\Http\Adapter\TenderStorage();
        $file = $request->file('saglasnost_file');
        $uploaded = $tenderStorage->uploadFilesToPonuda([$file], 'Saglasnosti');

        if (empty($uploaded)) {
            return back()->with('error', 'Upload saglasnosti nije uspeo.');
        }

        $document->update([
            'saglasnost_google_file_id' => $uploaded[0]['file_id'],
            'saglasnost_filename' => $uploaded[0]['name'],
        ]);

        return back()->with('success', 'Saglasnost uspešno uploadovana.');
    }

    /**
     * Proxy: stream ponude sa Drive-a za anotacijski viewer (auth obavezan).
     */
    public function previewDokumentZaAnotaciju($ponudaDokumentId)
    {
        $document = PonudaDokument::with('ponuda')->findOrFail($ponudaDokumentId);
        abort_unless(PonudaOdobravanjeAccess::canAnnotateDokument(Auth::user(), $document), 403);
        if (! $document->google_file_id) {
            abort(404, 'Dokument nema Drive fajl.');
        }

        try {
            $tenderStorage = new \App\Http\Adapter\TenderStorage();
            $downloaded = $tenderStorage->downloadGoogleFileIdToTemp((string) $document->google_file_id);
        } catch (\Throwable $e) {
            \Log::warning('previewDokumentZaAnotaciju failed', ['id' => $ponudaDokumentId, 'error' => $e->getMessage()]);
            abort(502, 'Ne mogu da preuzmem dokument sa Drive-a.');
        }

        $path = $downloaded['path'];
        $mime = $downloaded['mime'] ?: 'application/octet-stream';
        $name = $downloaded['name'] ?: ($document->filename ?: 'dokument');

        return response()->file($path, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.addslashes($name).'"',
            'Cache-Control' => 'private, max-age=60',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Za Excel/CSV/tekst: kopiraj dokument na Drive kao Google Sheets/Docs
     * radi izmene, pa sačuvaj link kao saglasnost ili reviziju.
     */
    public function copyDokumentZaIzmenuNaDrive(Request $request, $ponudaDokumentId)
    {
        $data = $request->validate([
            'tip' => 'required|in:saglasnost,revizija,odbijena',
            'comment' => 'nullable|required_if:tip,odbijena|string|max:5000',
        ]);

        $document = PonudaDokument::with('ponuda')->findOrFail($ponudaDokumentId);
        abort_unless(PonudaOdobravanjeAccess::canAnnotateDokument(Auth::user(), $document), 403);
        $lista = $document->ponuda;
        if (! $lista) {
            return response()->json(['success' => false, 'error' => 'Dokument nije povezan sa listom ponuda.'], 422);
        }
        if (! $document->google_file_id) {
            return response()->json(['success' => false, 'error' => 'Dokument nema Drive fajl.'], 422);
        }

        $filename = (string) ($document->filename ?: '');
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $sheetExts = ['xls', 'xlsx', 'xlsm', 'csv', 'ods', 'tsv'];
        $docExts = ['txt', 'doc', 'docx', 'rtf', 'odt'];

        if (in_array($ext, $sheetExts, true)) {
            $nativeKind = 'spreadsheet';
        } elseif (in_array($ext, $docExts, true)) {
            // .txt → Sheets (kao što je traženo); Word → Docs
            $nativeKind = ($ext === 'txt') ? 'spreadsheet' : 'document';
        } else {
            return response()->json([
                'success' => false,
                'error' => 'Ova akcija je za Excel/CSV/tekst. PDF/slike anotiraj u vieweru.',
            ], 422);
        }

        $tip = $data['tip'];
        $folder = match ($tip) {
            'saglasnost' => 'Saglasnosti',
            'revizija' => 'Revizije',
            'odbijena' => 'Odbijene',
        };
        $baseName = pathinfo($filename !== '' ? $filename : 'ponuda', PATHINFO_FILENAME);
        $suffix = $tip;
        $outName = $baseName.'_'.$suffix.'_'.now()->format('Ymd_His');

        try {
            $tenderStorage = new \App\Http\Adapter\TenderStorage();
            $copied = $tenderStorage->copyGoogleFileAsNativeEditable(
                (string) $document->google_file_id,
                $outName,
                $folder,
                $nativeKind
            );
        } catch (\Throwable $e) {
            \Log::warning('copyDokumentZaIzmenuNaDrive failed', [
                'id' => $ponudaDokumentId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Kopiranje na Drive nije uspelo: '.$e->getMessage(),
            ], 502);
        }

        if (empty($copied)) {
            return response()->json(['success' => false, 'error' => 'Kopiranje na Drive nije uspelo.'], 502);
        }

        if ($tip === 'saglasnost') {
            $document->update([
                'saglasnost_google_file_id' => $copied['file_id'],
                'saglasnost_filename' => $copied['name'],
            ]);
        } elseif ($tip === 'revizija') {
            $document->update([
                'revizija_google_file_id' => $copied['file_id'],
                'revizija_filename' => $copied['name'],
            ]);

            if (Schema::hasColumn('lista_ponudas', 'revidovanje')) {
                $lista->revidovanje = true;
                if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment') && filled($data['comment'] ?? null)) {
                    $lista->revidovanje_comment = $data['comment'];
                }
                if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment_user_id')) {
                    $lista->revidovanje_comment_user_id = Auth::id();
                }
                if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment_at')) {
                    $lista->revidovanje_comment_at = now();
                }
                $lista->save();
            }
        } else {
            $document->update([
                'odbijena_google_file_id' => $copied['file_id'],
                'odbijena_filename' => $copied['name'],
                'approved' => false,
                'odobrio_user_id' => null,
                'odobreno_at' => null,
            ]);
            $lista->update([
                'ponuda_odbijena' => 'da',
                'razlog_odbijanja' => trim((string) $data['comment']),
            ]);
        }

        return response()->json([
            'success' => true,
            'tip' => $tip,
            'kind' => $nativeKind,
            'file_id' => $copied['file_id'],
            'name' => $copied['name'],
            'edit_url' => $copied['edit_url'],
            'view_url' => $copied['webViewLink'] ?? $copied['edit_url'],
        ]);
    }

    /**
     * Sačuvaj anotiranu sliku (PNG) kao saglasnost ili dokument za reviziju.
     */
    public function saveAnotacija(Request $request, $ponudaDokumentId)
    {
        $data = $request->validate([
            'tip' => 'required|in:saglasnost,revizija,odbijena',
            'annotated_file' => 'required|file|max:102400',
            'comment' => 'nullable|required_if:tip,odbijena|string|max:5000',
            'page' => 'nullable|integer|min:0',
            'page_count' => 'nullable|integer|min:1',
        ]);

        $document = PonudaDokument::with('ponuda')->findOrFail($ponudaDokumentId);
        abort_unless(PonudaOdobravanjeAccess::canAnnotateDokument(Auth::user(), $document), 403);
        $lista = $document->ponuda;
        if (! $lista) {
            return response()->json(['success' => false, 'error' => 'Dokument nije povezan sa listom ponuda.'], 422);
        }

        $tip = $data['tip'];
        $folder = match ($tip) {
            'saglasnost' => 'Saglasnosti',
            'revizija' => 'Revizije',
            'odbijena' => 'Odbijene',
        };
        $page = (int) ($data['page'] ?? 1);
        $pageCount = (int) ($data['page_count'] ?? 1);
        $baseName = pathinfo((string) ($document->filename ?: 'ponuda'), PATHINFO_FILENAME);
        $suffix = $tip;

        $uploadedFile = $request->file('annotated_file');
        $ext = strtolower((string) $uploadedFile->getClientOriginalExtension());
        $mimeGuess = strtolower((string) ($uploadedFile->getMimeType() ?: ''));
        if ($ext === '') {
            $ext = str_contains($mimeGuess, 'pdf') ? 'pdf' : 'png';
        }
        if (! in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'pdf'], true)) {
            return response()->json(['success' => false, 'error' => 'Dozvoljeni formati: PDF, PNG, JPG.'], 422);
        }

        $outName = $baseName.'_'.$suffix;
        if ($ext !== 'pdf' && $page > 0) {
            $outName .= '_p'.$page;
        } elseif ($ext === 'pdf' && $pageCount > 1) {
            $outName .= '_'.$pageCount.'str';
        }
        $outName .= '_'.now()->format('Ymd_His').'.'.$ext;

        $contents = file_get_contents($uploadedFile->getRealPath());
        $mime = $ext === 'pdf'
            ? 'application/pdf'
            : ($uploadedFile->getMimeType() ?: 'image/png');

        $tenderStorage = new \App\Http\Adapter\TenderStorage();
        $uploaded = $tenderStorage->uploadBinaryToPonuda($contents, $outName, $mime, $folder);

        if (empty($uploaded)) {
            return response()->json(['success' => false, 'error' => 'Upload anotacije nije uspeo.'], 502);
        }

        if ($tip === 'saglasnost') {
            $document->update([
                'saglasnost_google_file_id' => $uploaded['file_id'],
                'saglasnost_filename' => $uploaded['name'],
            ]);
        } elseif ($tip === 'revizija') {
            $document->update([
                'revizija_google_file_id' => $uploaded['file_id'],
                'revizija_filename' => $uploaded['name'],
            ]);

            if (Schema::hasColumn('lista_ponudas', 'revidovanje')) {
                $lista->revidovanje = true;
                if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment') && filled($data['comment'] ?? null)) {
                    $lista->revidovanje_comment = $data['comment'];
                }
                if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment_user_id')) {
                    $lista->revidovanje_comment_user_id = Auth::id();
                }
                if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment_at')) {
                    $lista->revidovanje_comment_at = now();
                }
                $lista->save();
            }
        } else {
            $document->update([
                'odbijena_google_file_id' => $uploaded['file_id'],
                'odbijena_filename' => $uploaded['name'],
                'approved' => false,
                'odobrio_user_id' => null,
                'odobreno_at' => null,
            ]);
            $lista->update([
                'ponuda_odbijena' => 'da',
                'razlog_odbijanja' => trim((string) $data['comment']),
            ]);
        }

        return response()->json([
            'success' => true,
            'tip' => $tip,
            'file_id' => $uploaded['file_id'],
            'name' => $uploaded['name'],
            'view_url' => 'https://drive.google.com/file/d/'.$uploaded['file_id'].'/view',
        ]);
    }

    /**
     * Kada postoji saglasnost za odobrenu ponudu, pregrupiši postojeće stavke
     * plana ugovaranja za projekat tako da jedna stavka nosi ukupnu vrednost ponude.
     *
     * Ako kategorije (grupa/vrsta/pozicija) iz ponude ne postoje u dinamičkom planu
     * za trenutnu verziju, u sesiju se upisuje poruka sa listom tih kategorija.
     */
    protected function syncPlanUgovaranjaFromOdobrena(\App\Models\PonudaDokument $document, int $tenderId): void
    {
        $ponuda = $document->ponuda()
            ->with(['project', 'grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
            ->first();

        if (!$ponuda || !$ponuda->project) {
            return;
        }

        $project   = $ponuda->project;
        $projectId = $project->id;
        $listaPonudaId = $ponuda->id;

        // Trenutna (najnovija) verzija dinamike za projekat
        $currentVer = \App\Models\DinamikaIzvodjenja::where('project_id', $projectId)->max('verzija_br');

        // Sve stavke plana za ovu verziju
        $planQuery = \App\Models\PlanUgovaranja::where('project_id', $projectId);
        if ($currentVer) {
            $planQuery->where('verzija_dinamike_br', $currentVer);
        }
        $planItems = $planQuery->get();

        $grupaId     = $ponuda->grupa_radova_id;
        $vrstaIds    = $ponuda->vrstaRadova->pluck('id')->filter()->values();
        $pozicijaIds = $ponuda->pozicijaRadova->pluck('id')->filter()->values();

        // Plan stavke koje pokrivaju sve kategorije iz ponude (po grupi + vrsti/poziciji)
        $matched = $planItems->filter(function ($item) use ($grupaId, $vrstaIds, $pozicijaIds) {
            if ($item->grupa_radova_id != $grupaId) {
                return false;
            }

            // Ako ponuda ima definisane vrste, plan stavka mora biti jedna od njih (ili null ako ponuda nema vrste)
            if ($vrstaIds->isNotEmpty() && $item->vrsta_radova_id && !$vrstaIds->contains($item->vrsta_radova_id)) {
                return false;
            }

            // Ako ponuda ima definisane pozicije, plan stavka mora biti jedna od njih (ili null ako ponuda nema pozicije)
            if ($pozicijaIds->isNotEmpty() && $item->pozicija_radova_id && !$pozicijaIds->contains($item->pozicija_radova_id)) {
                return false;
            }

            return true;
        });

        // Ako nema nijedne stavke koja pokriva kategorije iz ponude – evidentiraj poruku
        if ($matched->isEmpty()) {
            $missingCategories = [];

            if ($ponuda->grupaRadova) {
                $missingCategories[] = 'Grupa: ' . $ponuda->grupaRadova->sifra . ' ' . $ponuda->grupaRadova->naziv;
            }
            foreach ($ponuda->vrstaRadova as $vr) {
                $missingCategories[] = 'Vrsta: ' . $vr->sifra . ' ' . $vr->naziv;
            }
            foreach ($ponuda->pozicijaRadova as $pz) {
                $missingCategories[] = 'Pozicija: ' . $pz->sifra . ' ' . $pz->naziv;
            }

            $message = 'Kategorije iz odobrene ponude nisu pronađene u dinamičkom planu'
                . ($currentVer ? " za verziju {$currentVer}." : '.')
                . ' (' . implode(' | ', $missingCategories) . ')';

            session()->flash('warning', $message);
            return;
        }

        // Ukupna vrednost ponude (parsiraj lokalizovani format ako je string)
        $totalValue = $this->parseLocalizedDecimal($ponuda->vrednost_radova);

        // Ako nemamo jasno zadatu vrednost, ne menjamo plan
        if ($totalValue === null) {
            return;
        }

        // Jedna "glavna" stavka nosi celu vrednost, ostale postaju 0 (radi grupisanja)
        $main = $matched->sortBy('id')->first();

        \DB::transaction(function () use ($matched, $main, $totalValue, $projectId, $currentVer, $listaPonudaId) {
            foreach ($matched as $item) {
                if ($item->id === $main->id) {
                    $item->vrednost_radova = $totalValue;
                    // status da označi da postoji odobrena ponuda
                    $item->status = 'u toku ugovaranja';
                } else {
                    // pomoćne stavke - vrednost 0 da ne dupliramo iznos
                    $item->vrednost_radova = 0;
                }

                // Veza na odobrenu ponudu na samom planu
                $item->odobrena_lista_ponuda_id = $listaPonudaId;

                // Ako plan nema sifru_ugovaranja, pokušaj da je preuzmeš iz dinamike
                if (empty($item->sifra_ugovaranja)) {
                    $din = \App\Models\DinamikaIzvodjenja::where('project_id', $projectId)
                        ->where('verzija_br', $currentVer)
                        ->where('plan_ugovaranja_id', $item->id)
                        ->whereNotNull('sifra_ugovaranja')
                        ->first();
                    if ($din) {
                        $item->sifra_ugovaranja = $din->sifra_ugovaranja;
                    }
                }

                $item->save();
            }

            // Propagiraj odobrenu ponudu i na sve stavke dinamike koje pripadaju ovim plan stavkama
            $planIds = $matched->pluck('id')->filter()->values()->all();
            if (!empty($planIds)) {
                \App\Models\DinamikaIzvodjenja::where('project_id', $projectId)
                    ->where('verzija_br', $currentVer)
                    ->whereIn('plan_ugovaranja_id', $planIds)
                    ->update([
                        'odobrena_lista_ponuda_id' => $listaPonudaId,
                    ]);
            }
        });
    }

    /**
     * Jednostavan parser lokalizovanog decimalnog formata (npr. "64.344,00").
     */
    protected function parseLocalizedDecimal($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) && is_numeric($value)) {
            return (float) $value;
        }

        $v = trim((string) $value);
        $v = str_replace(["\xc2\xa0", ' ', '.'], '', $v); // ukloni razmake i tačke
        $v = str_replace(',', '.', $v);                  // zarez -> tačka
        $v = preg_replace('/[^0-9.\-]/', '', $v);        // samo brojke i tačka

        return $v === '' ? null : (float) $v;
    }
}
