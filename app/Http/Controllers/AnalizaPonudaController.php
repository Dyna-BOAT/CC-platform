<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\AnalizaFile;
use App\Models\ListaPonuda;
use App\Models\PonudaDokument;
use App\Models\PonudaDokumentPregled;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\Tender;
use App\Models\User;
use App\Support\PonudaOdobravanjeAccess;
use App\Support\ProjectListAccess;
use App\Support\TenderTeamAccess;
use App\Support\UpitPonudaAccess;
use App\Services\PlanNabavka\SyncPlanNabavkaFromListaPonuda;
use App\Services\Ponude\LocalPonudaFileStore;
use App\Services\Ponude\OdobrenaPonudaApprovalNotifier;
use App\Services\Ponude\PonudaObradaActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class AnalizaPonudaController extends Controller
{
    public function globalSaglasnosti(Request $request)
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $visibleProjectIds = ProjectListAccess::visibleProjectIds($user);

        $query = PonudaDokument::query()
            ->withCount('siblings')
            ->with(array_values(array_filter([
                'ponuda.project',
                'ponuda.poslovniPartner',
                'ponuda.grupaRadova',
                'ponuda.grupeRadova',
                'ponuda.odustaliUser',
                'tender.project',
                'poslovniPartner',
                'uploader',
                'odobrioUser.roles',
                Schema::hasTable('ponuda_dokument_pregleds') ? 'pregledi.user' : null,
            ])))
            ->whereHas('ponuda');

        // AG / matrix-only: samo projekti iz matrice komunikacije
        if ($visibleProjectIds !== null) {
            if ($visibleProjectIds === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($q) use ($visibleProjectIds) {
                    $q->whereHas('ponuda', fn ($ponuda) => $ponuda->whereIn('project_id', $visibleProjectIds))
                        ->orWhereHas('tender.project', fn ($project) => $project->whereIn('id', $visibleProjectIds));
                });
            }
        }

        if ($request->filled('project_id')) {
            $projectId = (int) $request->input('project_id');
            if ($visibleProjectIds !== null && ! in_array($projectId, $visibleProjectIds, true)) {
                abort(403, 'Nemate pristup ovom projektu.');
            }
            $query->where(function ($q) use ($projectId) {
                $q->whereHas('ponuda', fn ($ponuda) => $ponuda->where('project_id', $projectId))
                    ->orWhereHas('tender.project', fn ($project) => $project->whereKey($projectId));
            });
        } elseif ($request->filled('project')) {
            $term = trim((string) $request->input('project'));
            $query->where(function ($q) use ($term, $visibleProjectIds) {
                $matchProject = function ($pq) use ($term, $visibleProjectIds) {
                    $pq->where('name', 'like', '%'.$term.'%');
                    if ($visibleProjectIds !== null) {
                        $pq->whereIn('id', $visibleProjectIds === [] ? [0] : $visibleProjectIds);
                    }
                };
                $q->whereHas('ponuda.project', $matchProject)
                    ->orWhereHas('tender.project', $matchProject);
            });
        }

        if ($request->filled('tender_id')) {
            $tenderId = (int) $request->input('tender_id');
            if ($visibleProjectIds !== null) {
                $allowed = $visibleProjectIds === []
                    ? false
                    : Tender::query()
                        ->whereKey($tenderId)
                        ->where(function ($q) use ($visibleProjectIds) {
                            $q->whereHas('project', fn ($p) => $p->whereIn('id', $visibleProjectIds))
                                ->orWhereIn('id', Project::query()->whereIn('id', $visibleProjectIds)->whereNotNull('tender_id')->pluck('tender_id'));
                        })
                        ->exists();
                if (! $allowed) {
                    abort(403, 'Nemate pristup ovom tenderu.');
                }
            }
            $query->where('tender_id', $tenderId);
        } elseif ($request->filled('tender')) {
            $term = trim((string) $request->input('tender'));
            $query->whereHas('tender', function ($tq) use ($term, $visibleProjectIds) {
                $tq->where(function ($q) use ($term) {
                    $q->where('name', 'like', '%'.$term.'%')
                        ->orWhere('id', 'like', '%'.$term.'%');
                });
                if ($visibleProjectIds !== null) {
                    if ($visibleProjectIds === []) {
                        $tq->whereRaw('1 = 0');
                    } else {
                        $tq->where(function ($q) use ($visibleProjectIds) {
                            $q->whereHas('project', fn ($p) => $p->whereIn('id', $visibleProjectIds))
                                ->orWhereIn('id', Project::query()->whereIn('id', $visibleProjectIds)->whereNotNull('tender_id')->pluck('tender_id'));
                        });
                    }
                }
            });
        }

        if ($request->filled('poslovni_partner_id')) {
            $partnerId = (int) $request->input('poslovni_partner_id');
            $query->where(function ($q) use ($partnerId) {
                $q->where('poslovni_partner_id', $partnerId)
                    ->orWhereHas('ponuda', fn ($ponuda) => $ponuda->where('poslovni_partner_id', $partnerId));
            });
        } elseif ($request->filled('partner')) {
            $term = trim((string) $request->input('partner'));
            $query->where(function ($q) use ($term) {
                $q->whereHas('poslovniPartner', fn ($p) => $p->where('naziv', 'like', '%'.$term.'%'))
                    ->orWhereHas('ponuda.poslovniPartner', fn ($p) => $p->where('naziv', 'like', '%'.$term.'%'));
            });
        }

        $filterType = (string) $request->input('filter_type', '');
        if (array_key_exists($filterType, ListaPonuda::tipAngazovanjaOptions())) {
            $query->whereHas('ponuda', fn ($ponuda) => $ponuda->whereTipAngazovanja($filterType));
        }

        $filterStatus = (string) $request->input('filter_status', '');
        if (array_key_exists($filterStatus, PonudaDokument::saglasnostStatusOptions())) {
            $query->whereSaglasnostStatus($filterStatus);
        }

        // Napredna pretraga: kategorija / grupa / vrsta / pozicija radova
        if ($request->filled('grupa_radova_id')
            || $request->filled('grupa')
            || $request->filled('vrsta_radova_id')
            || $request->filled('pozicija_radova_id')
        ) {
            $query->whereHas('ponuda', function ($ponudaQuery) use ($request) {
                if ($request->filled('grupa_radova_id')) {
                    $gid = $request->input('grupa_radova_id');
                    $ponudaQuery->where(function ($qq) use ($gid) {
                        $qq->where('grupa_radova_id', $gid)
                            ->orWhereHas('grupeRadova', function ($q) use ($gid) {
                                $q->where('grupa_radovas.id', $gid);
                            });
                    });
                } elseif ($request->filled('grupa')) {
                    $term = $request->input('grupa');
                    $ponudaQuery->whereHas('grupaRadova', function ($q) use ($term) {
                        $q->where('naziv', 'like', '%'.$term.'%')
                            ->orWhere('sifra', 'like', '%'.$term.'%');
                    });
                }

                if ($request->filled('vrsta_radova_id')) {
                    $vid = $request->input('vrsta_radova_id');
                    $ponudaQuery->whereHas('vrstaRadova', function ($q) use ($vid) {
                        $q->where('vrsta_radovas.id', $vid);
                    });
                }

                if ($request->filled('pozicija_radova_id')) {
                    $pid = $request->input('pozicija_radova_id');
                    $ponudaQuery->whereHas('pozicijaRadova', function ($q) use ($pid) {
                        $q->where('pozicija_radovas.id', $pid);
                    });
                }
            });
        }

        if ($request->integer('anotiraj_dokument') > 0) {
            $query->orderByRaw('id = ? DESC', [$request->integer('anotiraj_dokument')]);
        }
        $query->orderByDesc('created_at');

        $projectsQuery = Project::query()->orderBy('name');
        ProjectListAccess::scopeVisibleProjects($projectsQuery, $user);
        $projects = $projectsQuery->get(['id', 'name']);

        $tendersQuery = Tender::query()->orderByDesc('created_at');
        if ($visibleProjectIds !== null) {
            if ($visibleProjectIds === []) {
                $tendersQuery->whereRaw('1 = 0');
            } else {
                $tendersQuery->where(function ($q) use ($visibleProjectIds) {
                    $q->whereHas('project', fn ($p) => $p->whereIn('id', $visibleProjectIds))
                        ->orWhereIn('id', Project::query()->whereIn('id', $visibleProjectIds)->whereNotNull('tender_id')->pluck('tender_id'));
                });
            }
        }
        $tenders = $tendersQuery->get(['id', 'name']);

        $selectedProjectLabel = '';
        if ($request->filled('project_id')) {
            $pid = (int) $request->input('project_id');
            $selectedProjectLabel = (string) (
                optional($projects->firstWhere('id', $pid))->name
                ?: Project::query()->whereKey($pid)->value('name')
                ?: ''
            );
        } elseif ($request->filled('project')) {
            $selectedProjectLabel = (string) $request->input('project');
        }

        $selectedTenderLabel = '';
        if ($request->filled('tender_id')) {
            $tid = (int) $request->input('tender_id');
            $selectedTenderLabel = (string) (
                optional($tenders->firstWhere('id', $tid))->name
                ?: (Tender::query()->whereKey($tid)->value('name') ?: ('Tender #'.$tid))
            );
        } elseif ($request->filled('tender')) {
            $selectedTenderLabel = (string) $request->input('tender');
        }

        $selectedPartnerLabel = '';
        if ($request->filled('poslovni_partner_id')) {
            $selectedPartnerLabel = (string) (
                PoslovniPartner::query()->whereKey((int) $request->input('poslovni_partner_id'))->value('naziv') ?? ''
            );
        } elseif ($request->filled('partner')) {
            $selectedPartnerLabel = (string) $request->input('partner');
        }

        $view = TenderTeamAccess::isDocumentationRestrictedUser($user)
            ? 'ponuda.saglasnosti-restricted'
            : 'ponuda.saglasnosti-index';

        return view($view, [
            'documents' => $query->paginate(30)->withQueryString(),
            'projects' => $projects,
            'tenders' => $tenders,
            'matrixScoped' => $visibleProjectIds !== null,
            'selectedProjectLabel' => $selectedProjectLabel,
            'selectedTenderLabel' => $selectedTenderLabel,
            'selectedPartnerLabel' => $selectedPartnerLabel,
            'canMarkOdustali' => \App\Support\PonudaOdobravanjeAccess::canChangeObradaStatus($user)
                || ($user->hasAnyRole(UpitPonudaAccess::REFERENT_ROLES) ?? false),
            'canChangeObradaStatus' => \App\Support\PonudaOdobravanjeAccess::canChangeObradaStatus($user),
            'canToggleRevidovanje' => \App\Support\PonudaOdobravanjeAccess::canToggleRevidovanje($user),
            'approverUsers' => \App\Support\PonudaOdobravanjeAccess::selectableApproverChoices(),
        ]);
    }

    private function ponudaActivity(): PonudaObradaActivityLogger
    {
        return app(PonudaObradaActivityLogger::class);
    }

    private function odobrenaNotifier(): OdobrenaPonudaApprovalNotifier
    {
        return app(OdobrenaPonudaApprovalNotifier::class);
    }

    private function logAnotacijaActivity(
        ListaPonuda $lista,
        PonudaDokument $document,
        string $tip,
        ?string $comment,
        ?string $filename
    ): void {
        $action = match ($tip) {
            'saglasnost' => 'saglasnost',
            'revizija' => 'revizija_dokument',
            default => 'odbijena',
        };

        $this->ponudaActivity()->log(
            $lista,
            $action,
            filled($comment) ? trim((string) $comment) : null,
            $document,
            ['filename' => $filename ?: $document->filename]
        );
    }

    public function istorijaAktivnosti(Request $request, ListaPonuda $ponuda)
    {
        abort_unless(Auth::check(), 403);

        $payload = $this->ponudaActivity()->historyPayload($ponuda);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($payload);
        }

        return view('ponuda.istorija-aktivnosti', [
            'ponuda' => $ponuda,
            'payload' => $payload,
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

        $this->ponudaActivity()->log(
            $ponuda,
            $odustali ? 'odustali' : 'odustali_uklonjeno',
            $odustali ? trim((string) ($data['odustali_komentar'] ?? '')) : null
        );

        return back()->with(
            'success',
            $odustali
                ? 'Ponuda je označena kao „Odustali”.'
                : 'Oznaka „Odustali” je uklonjena.'
        );
    }

    public function sacuvajPregled(Request $request, PonudaDokument $ponudaDokument)
    {
        $user = Auth::user();
        abort_unless(PonudaOdobravanjeAccess::canAnnotateDokument($user, $ponudaDokument), 403);
        abort_unless(Schema::hasTable('ponuda_dokument_pregleds'), 503, 'Tabela za napomene još nije kreirana. Pokreni migracije.');

        $data = $request->validate([
            'status' => ['required', 'in:saglasan,revizija,odbijena'],
            'napomena' => ['required', 'string', 'max:5000'],
        ]);

        $ponudaDokument->loadMissing('ponuda');
        $lista = $ponudaDokument->ponuda;
        abort_unless((bool) $lista, 404);

        $pregled = PonudaDokumentPregled::query()->updateOrCreate(
            [
                'ponuda_dokument_id' => $ponudaDokument->id,
                'user_id' => $user->id,
            ],
            [
                'status' => $data['status'],
                'napomena' => trim($data['napomena']),
            ]
        );

        $this->ponudaActivity()->log(
            $lista,
            'pregled',
            $pregled->napomena,
            $ponudaDokument,
            [
                'filename' => $ponudaDokument->filename,
                'status' => $pregled->status,
                'status_label' => $pregled->statusLabel(),
            ]
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'pregled' => [
                    'id' => $pregled->id,
                    'user' => $user->name,
                    'status' => $pregled->status,
                    'status_label' => $pregled->statusLabel(),
                    'badge' => $pregled->statusBadgeClass(),
                    'napomena' => $pregled->napomena,
                    'at' => $pregled->updated_at?->format('d.m.Y H:i'),
                ],
            ]);
        }

        return back()->with('success', 'Napomena i status su sačuvani. Potpis se dodaje tek na kraju.');
    }

    public function pregledAnaliza(Request $request, $tenderId, $grupaRadova = null)
    {
        $tender = $tenderId instanceof Tender
            ? $tenderId
            : Tender::findOrFail($tenderId);
        $tenderId = (int) $tender->id;
        $tender->loadMissing('project');
        $restrictedOfferView = TenderTeamAccess::isDocumentationRestrictedUser($request->user());
        if ($restrictedOfferView) {
            abort_unless(
                TenderTeamAccess::canReviewIncomingDocumentation($request->user(), $tender),
                403,
                'Nemate pristup evidenciji saglasnosti ovog tendera.'
            );
        }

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
                'documents.odobrioUser.roles',
                'documents.uploader',
                'odobrioUser.roles',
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
        if ($restrictedOfferView) {
            return view('ponuda.lista-restricted', [
                'ponude' => $ponude,
                'tender' => $tender,
                'project' => $tender->project,
                'pageTitle' => 'Saglasnosti na ponude',
                'showApprovalsLink' => false,
            ]);
        }

        $grupeRadova = GrupaRadova::all();
        $vrstaRadova = VrstaRadova::all();
        $analizaFiles = \App\Models\AnalizaFile::where('tender_id', $tenderId)->get()->groupBy('grupa_radova_id');
        $planItems = \App\Models\PlanUgovaranja::whereHas('project', fn ($q) => $q->where('tender_id', $tenderId))->get();
        $canApproveAny = PonudaOdobravanjeAccess::canApproveAny(Auth::user());
        $approverUsers = PonudaOdobravanjeAccess::selectableApproverChoices();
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
        $hasOdobrioImeCol = Schema::hasColumn('ponuda_dokuments', 'odobrio_ime');
        $hasListaOdobrioImeCol = Schema::hasColumn('lista_ponudas', 'odobrio_ime');
        $hasOdobrenoAtCol = Schema::hasColumn('ponuda_dokuments', 'odobreno_at');
        $notifyResults = [];

        foreach ($documentsInGrupa as $doc) {
            if (! PonudaOdobravanjeAccess::canApproveDokument($user, $doc)) {
                continue;
            }

            $shouldApprove = isset($odobrenaSet[(int) $doc->id]);
            $wasApproved = (bool) $doc->approved;

            if ($shouldApprove) {
                $payload = ['approved' => true];
                $choice = PonudaOdobravanjeAccess::resolveApproverChoice($odobrioBy[(int) $doc->id] ?? '');
                if ($choice === null && PonudaOdobravanjeAccess::isSelectableApprover($user)) {
                    $choice = ['user_id' => (int) $user->id, 'ime' => null];
                }
                $approverName = $choice['ime'] ?? null;
                if ($choice && ! empty($choice['user_id'])) {
                    $approverName = User::query()->whereKey($choice['user_id'])->value('name') ?: $approverName;
                }

                $previousIme = trim((string) ($doc->odobrio_ime ?? ''));
                $nextIme = trim((string) ($choice['ime'] ?? ''));
                $userChanged = (int) ($doc->odobrio_user_id ?? 0) !== (int) ($choice['user_id'] ?? 0);
                $imeChanged = $previousIme !== $nextIme;
                if ($hasOdobrioCol && $choice && (! $wasApproved || $userChanged || $imeChanged || (empty($doc->odobrio_user_id) && $previousIme === ''))) {
                    $payload['odobrio_user_id'] = $choice['user_id'];
                    if ($hasOdobrioImeCol) {
                        $payload['odobrio_ime'] = $choice['ime'];
                    }
                }

                if ($hasOdobrenoAtCol && (! $wasApproved || empty($doc->odobreno_at))) {
                    $payload['odobreno_at'] = now();
                }
                $doc->update($payload);
                $lista = $doc->ponuda ?: ListaPonuda::find($doc->lista_ponuda_id);
                $approverChanged = array_key_exists('odobrio_user_id', $payload) || array_key_exists('odobrio_ime', $payload);
                if ($lista && (! $wasApproved || $approverChanged)) {
                    $this->ponudaActivity()->log(
                        $lista,
                        'odobrena',
                        null,
                        $doc,
                        [
                            'filename' => $doc->filename,
                            'odobrio_user_id' => $payload['odobrio_user_id'] ?? $doc->odobrio_user_id,
                            'odobrio' => $approverName ?: $user?->name,
                        ]
                    );
                }
                if (! $wasApproved) {
                    $notifyResults[] = $this->odobrenaNotifier()->notify($doc, $lista);
                }
            } elseif ($wasApproved) {
                $payload = ['approved' => false];
                if ($hasOdobrioCol) {
                    $payload['odobrio_user_id'] = null;
                }
                if ($hasOdobrioImeCol) {
                    $payload['odobrio_ime'] = null;
                }
                if ($hasOdobrenoAtCol) {
                    $payload['odobreno_at'] = null;
                }
                $doc->update($payload);
                $lista = $doc->ponuda ?: ListaPonuda::find($doc->lista_ponuda_id);
                if ($lista) {
                    $this->ponudaActivity()->log(
                        $lista,
                        'odobrena_uklonjena',
                        null,
                        $doc,
                        ['filename' => $doc->filename]
                    );
                }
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
                ->get($hasOdobrioImeCol ? ['id', 'odobrio_user_id', 'odobrio_ime'] : ['id', 'odobrio_user_id']);

            if ($approvedDocs->isEmpty()) {
                $clear = [
                    'finalna' => 'ne',
                    'odobrio_user_id' => null,
                ];
                if ($hasListaOdobrioImeCol) {
                    $clear['odobrio_ime'] = null;
                }
                ListaPonuda::where('id', $listaId)->update($clear);
            } else {
                $source = $approvedDocs->first(
                    fn ($approvedDoc) => ! empty($approvedDoc->odobrio_user_id) || ! empty($approvedDoc->odobrio_ime)
                );
                $lastApprover = $source?->odobrio_user_id;
                $lastIme = $hasOdobrioImeCol ? ($source?->odobrio_ime) : null;
                if (! $lastApprover && $lastIme === null && PonudaOdobravanjeAccess::isSelectableApprover($user)) {
                    $lastApprover = $user->id;
                }
                $sync = [
                    'finalna' => 'yes',
                    'odobrio_user_id' => $lastApprover,
                ];
                if ($hasListaOdobrioImeCol) {
                    $sync['odobrio_ime'] = $lastApprover ? null : $lastIme;
                }
                ListaPonuda::where('id', $listaId)->update($sync);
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

        // Plan nabavke: status / partner prema vezanim materijalima upita
        $planNabavkaSync = app(SyncPlanNabavkaFromListaPonuda::class);
        foreach ($listaIdsInGrupa as $listaId) {
            $lista = ListaPonuda::with(['materijali', 'documents'])->find($listaId);
            if ($lista) {
                $planNabavkaSync->syncFromLista($lista);
            }
        }

        $info = $this->odobrenaNotifier()->infoMessage($notifyResults);
        if ($info) {
            session()->flash('info', $info);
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
     * @return array<int, string> doc_id => user id ili ime:Ime
     */
    private function normalizeOdobrioByMap(Request $request): array
    {
        $raw = $request->input('odobrio_by', []);
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $docId => $choice) {
            $docId = (int) $docId;
            $choice = trim((string) $choice);
            if ($docId > 0 && $choice !== '' && $choice !== '0') {
                $out[$docId] = $choice;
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

        $this->ponudaActivity()->log($ponuda, 'kategorije');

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
        if (! Auth::check()) {
            abort(403);
        }

        // If column not migrated yet, fail gracefully.
        if (!Schema::hasColumn('lista_ponudas', 'revidovanje')) {
            return response()->json(['success' => false, 'error' => 'Kolona revidovanje ne postoji (migracija nije puštena).'], 400);
        }

        $request->validate([
            'revidovanje' => 'required',
            'comment' => 'nullable|string|max:5000',
        ]);

        $checked = $request->boolean('revidovanje');
        $comment = trim((string) $request->input('comment', ''));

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

        $wasRevidovanje = (bool) $ponuda->revidovanje;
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

        $this->ponudaActivity()->log(
            $ponuda,
            $checked ? 'revidovanje' : 'revidovanje_uklonjeno',
            $checked ? $comment : null,
            null,
            ['izmena_komentara' => $checked && $wasRevidovanje]
        );

        return response()->json(['success' => true, 'revidovanje' => (bool) $ponuda->revidovanje]);
    }

    public function odobriDokument(Request $request, PonudaDokument $ponudaDokument)
    {
        $user = Auth::user();
        $ponudaDokument->loadMissing('ponuda');
        abort_unless(PonudaOdobravanjeAccess::canApproveDokument($user, $ponudaDokument), 403);

        $data = $request->validate([
            'approved' => ['required', 'boolean'],
            'odobrio_user_id' => ['nullable', 'string', 'max:191'],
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
                ? [(int) $ponudaDokument->id => (string) $data['odobrio_user_id']]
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
            $uploaded = $tenderStorage->isConfigured()
                ? $tenderStorage->uploadFilesToPonuda([$request->file('dokument_ponude')])
                : app(LocalPonudaFileStore::class)->storeMany(
                    [$request->file('dokument_ponude')],
                    'ponuda-dokumenti/'.((int) $tender->id).'/'.((int) $ponuda->id)
                );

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

        $this->ponudaActivity()->log($ponuda, 'dodata', null, null, [], auth()->id());

        return back()->with('success', 'Ponuda uspešno dodata na listu.');
    }

    public function uploadSaglasnost(Request $request, $ponudaDokumentId)
    {
        $request->validate([
            'saglasnost_file' => 'required|file|max:51200',
        ]);

        $document = \App\Models\PonudaDokument::with('ponuda')->findOrFail($ponudaDokumentId);
        abort_unless(PonudaOdobravanjeAccess::canAnnotateDokument(Auth::user(), $document), 403);
        if ($document->hasSaglasnost()) {
            return back()->with('error', 'Saglasnost već postoji. Otvorite postojeći dokument i nastavite obradu (dualni potpis).');
        }
        $tenderId = $document->ponuda->tender_id ?? null;
        if (!$tenderId) {
            return back()->with('error', 'Dokument nije povezan sa tenderom.');
        }

        $tenderStorage = new \App\Http\Adapter\TenderStorage();
        $file = $request->file('saglasnost_file');
        $uploaded = $tenderStorage->isConfigured()
            ? $tenderStorage->uploadFilesToPonuda([$file], 'Saglasnosti')
            : app(LocalPonudaFileStore::class)->storeMany(
                [$file],
                'ponuda-dokumenti/saglasnosti/'.((int) $document->id)
            );

        if (empty($uploaded)) {
            return back()->with('error', 'Upload saglasnosti nije uspeo.');
        }

        $document->update([
            'saglasnost_google_file_id' => $uploaded[0]['file_id'],
            'saglasnost_filename' => $uploaded[0]['name'],
        ]);

        if ($document->ponuda) {
            $this->ponudaActivity()->log(
                $document->ponuda,
                'saglasnost',
                null,
                $document,
                ['filename' => $uploaded[0]['name']]
            );
        }

        return back()->with('success', 'Saglasnost uspešno uploadovana.');
    }

    /**
     * Proxy: stream ponude sa Drive-a za anotacijski viewer (auth obavezan).
     */
    public function previewDokumentZaAnotaciju(Request $request, $ponudaDokumentId)
    {
        $document = PonudaDokument::with('ponuda')->findOrFail($ponudaDokumentId);
        abort_unless(PonudaOdobravanjeAccess::canAnnotateDokument(Auth::user(), $document), 403);

        $izvor = (string) $request->query('izvor', 'original');
        $fileId = match ($izvor) {
            'saglasnost' => $document->saglasnost_google_file_id,
            'revizija' => $document->revizija_google_file_id,
            'odbijena' => $document->odbijena_google_file_id,
            default => $document->google_file_id,
        };
        $name = match ($izvor) {
            'saglasnost' => $document->saglasnost_filename ?: $document->filename,
            'revizija' => $document->revizija_filename ?: $document->filename,
            'odbijena' => $document->odbijena_filename ?: $document->filename,
            default => $document->filename,
        };

        if (! $fileId) {
            abort(404, 'Dokument nema fajl.');
        }

        if (LocalPonudaFileStore::isLocalId((string) $fileId)) {
            try {
                $path = app(LocalPonudaFileStore::class)->absolutePath((string) $fileId);
            } catch (\Throwable $e) {
                abort(404, 'Lokalni fajl ponude ne postoji.');
            }
            $mime = mime_content_type($path) ?: 'application/octet-stream';

            return response()->file($path, [
                'Content-Type' => $mime,
                'Content-Disposition' => 'inline; filename="'.addslashes((string) ($name ?: 'dokument')).'"',
                'Cache-Control' => 'private, max-age=60',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        try {
            $tenderStorage = new \App\Http\Adapter\TenderStorage();
            $downloaded = $tenderStorage->downloadGoogleFileIdToTemp((string) $fileId);
        } catch (\Throwable $e) {
            \Log::warning('previewDokumentZaAnotaciju failed', ['id' => $ponudaDokumentId, 'izvor' => $izvor, 'error' => $e->getMessage()]);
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
            'with_signature' => 'nullable|boolean',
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
        $comment = trim((string) ($data['comment'] ?? ''));
        $user = Auth::user();
        $stamper = app(\App\Services\Ponude\DocumentSignatureStamper::class);

        if ($tip === 'saglasnost' && $document->hasSaglasnost()) {
            $editUrl = $document->saglasnostEditUrl();
            if ($nativeKind === 'spreadsheet' && $user) {
                try {
                    $tenderStorage = new \App\Http\Adapter\TenderStorage();
                    $downloaded = $tenderStorage->downloadGoogleFileIdToTemp((string) $document->saglasnost_google_file_id);
                    $binary = (string) file_get_contents($downloaded['path']);
                    @unlink($downloaded['path']);
                    $stamped = $stamper->stampSpreadsheetContents($binary, $ext, $user, $tip, $comment ?: null);
                    $tenderStorage->updateBinaryFile(
                        (string) $document->saglasnost_google_file_id,
                        $stamped,
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        $document->saglasnost_filename
                    );
                } catch (\Throwable $e) {
                    \Log::warning('dual signature on existing saglasnost sheet failed', [
                        'id' => $ponudaDokumentId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $this->logAnotacijaActivity($lista, $document, $tip, $comment ?: null, $document->saglasnost_filename);

            return response()->json([
                'success' => true,
                'tip' => $tip,
                'kind' => $nativeKind,
                'file_id' => $document->saglasnost_google_file_id,
                'name' => $document->saglasnost_filename,
                'edit_url' => $editUrl,
                'view_url' => $document->saglasnostOpenUrl(),
                'continued' => true,
            ]);
        }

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
            $copied = null;

            if ($nativeKind === 'spreadsheet' && $user) {
                $downloaded = $tenderStorage->downloadGoogleFileIdToTemp((string) $document->google_file_id);
                $binary = (string) file_get_contents($downloaded['path']);
                @unlink($downloaded['path']);
                $stamped = $stamper->stampSpreadsheetContents($binary, $ext, $user, $tip, $comment ?: null);
                $copied = $tenderStorage->uploadBinaryToPonuda(
                    $stamped,
                    $outName.'.xlsx',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    $folder
                );
                if ($copied) {
                    $copied['edit_url'] = $copied['webViewLink']
                        ?? ('https://drive.google.com/file/d/'.$copied['file_id'].'/view');
                    $copied['kind'] = 'spreadsheet';
                }
            }

            if (empty($copied)) {
                $copied = $tenderStorage->copyGoogleFileAsNativeEditable(
                    (string) $document->google_file_id,
                    $outName,
                    $folder,
                    $nativeKind
                );
            }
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
                'odobrio_ime' => null,
                'odobreno_at' => null,
            ]);
            $lista->applyOdbijenaFromDocument($document, trim((string) $data['comment']));
        }

        $this->logAnotacijaActivity($lista, $document, $tip, $data['comment'] ?? null, $copied['name'] ?? null);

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
            'annotated_file' => 'nullable|file|max:102400',
            'pages' => 'nullable|array|max:80',
            'pages.*' => 'file|max:20480',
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
        $comment = trim((string) ($data['comment'] ?? ''));
        $user = Auth::user();
        $stamper = app(\App\Services\Ponude\DocumentSignatureStamper::class);

        $pageFiles = $request->file('pages', []);
        if (! is_array($pageFiles)) {
            $pageFiles = $pageFiles ? [$pageFiles] : [];
        }
        $pageFiles = array_values(array_filter($pageFiles));

        if ($pageFiles !== []) {
            $binaries = [];
            foreach ($pageFiles as $pageFile) {
                $binaries[] = (string) file_get_contents($pageFile->getRealPath());
            }
            try {
                $contents = $stamper->stampRasterPagesToPdf($binaries, $user, $tip, $comment ?: null);
            } catch (\Throwable $e) {
                \Log::warning('stamp saglasnost pages failed', ['id' => $ponudaDokumentId, 'error' => $e->getMessage()]);
                $contents = app(\App\Services\Ponude\JpegPdfBuilder::class)->fromJpegBinaries($binaries);
            }
            $ext = 'pdf';
            $mime = 'application/pdf';
            $pageCount = count($binaries);
        } else {
            $uploadedFile = $request->file('annotated_file');
            if (! $uploadedFile) {
                return response()->json(['success' => false, 'error' => 'Fajl anotacije nije poslat.'], 422);
            }
            $ext = strtolower((string) $uploadedFile->getClientOriginalExtension());
            $mimeGuess = strtolower((string) ($uploadedFile->getMimeType() ?: ''));
            if ($ext === '') {
                $ext = str_contains($mimeGuess, 'pdf') ? 'pdf' : 'png';
            }
            if (! in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'pdf'], true)) {
                return response()->json(['success' => false, 'error' => 'Dozvoljeni formati: PDF, PNG, JPG.'], 422);
            }
            $raw = (string) file_get_contents($uploadedFile->getRealPath());
            if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                $contents = app(\App\Services\Ponude\JpegPdfBuilder::class)->fromJpegBinaries([
                    $stamper->stampRasterContents($raw, $user, $tip, $comment ?: null, 'end'),
                ]);
                $ext = 'pdf';
                $mime = 'application/pdf';
            } else {
                $contents = $raw;
                $mime = 'application/pdf';
            }
        }

        $outName = $baseName.'_'.$suffix;
        if ($ext === 'pdf' && $pageCount > 1) {
            $outName .= '_'.$pageCount.'str';
        }
        $outName .= '_'.now()->format('Ymd_His').'.'.$ext;

        $tenderStorage = new \App\Http\Adapter\TenderStorage();
        $uploaded = null;
        if ($tip === 'saglasnost' && $document->hasSaglasnost()) {
            try {
                $uploaded = $tenderStorage->updateBinaryFile(
                    (string) $document->saglasnost_google_file_id,
                    $contents,
                    $mime,
                    $document->saglasnost_filename ?: $outName
                );
            } catch (\Throwable $e) {
                \Log::warning('update saglasnost file failed, creating new', [
                    'id' => $ponudaDokumentId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
        if (empty($uploaded)) {
            $uploaded = $tenderStorage->uploadBinaryToPonuda($contents, $outName, $mime, $folder);
        }

        if (empty($uploaded)) {
            return response()->json(['success' => false, 'error' => 'Upload anotacije nije uspeo.'], 502);
        }

        if ($tip === 'saglasnost') {
            $document->update([
                'saglasnost_google_file_id' => $uploaded['file_id'],
                'saglasnost_filename' => $uploaded['name'] ?? $document->saglasnost_filename,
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
                'odobrio_ime' => null,
                'odobreno_at' => null,
            ]);
            $lista->applyOdbijenaFromDocument($document, trim((string) $data['comment']));
        }

        $this->logAnotacijaActivity($lista, $document, $tip, $data['comment'] ?? null, $uploaded['name'] ?? null);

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
