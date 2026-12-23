<?php

namespace App\Http\Controllers;

use App\Jobs\RunOfferComparisonJob;
use App\Models\Kategorije\GrupaRadova;
use App\Models\ListaPonuda;
use App\Models\OfferComparison;
use App\Models\OfferComparisonActivity;
use App\Models\OfferComparisonBid;
use App\Models\PonudaDokument;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\Tender;
use App\Models\TenderDokumentacijaAnaliza;
use App\Http\Adapter\TenderStorage;
use App\Models\OfferComparisonIzlaznaDraft;
use App\Models\OfferComparisonViewPref;
use App\Models\OfferComparisonLine;
use App\Models\OfferComparisonLineValue;
use App\Models\OfferComparisonSheetBlob;
use App\Models\OfferComparisonSheetStatus;
use App\Models\TenderDocument;
use App\Models\TenderPonuda;
use App\Services\OfferComparison\OfferComparisonActivityLogger;
use App\Services\OfferComparison\OfferComparisonComposer;
use App\Services\OfferComparison\OfferComparisonDiffPresenter;
use App\Services\OfferComparison\OfferComparisonExcelWriter;
use App\Services\OfferComparison\OfferComparisonStyledIzlaznaExporter;
use App\Services\OfferComparison\OfferComparisonIzlaznaDraftService;
use App\Services\OfferComparison\OfferComparisonRunner;
use App\Services\Predmer\PredmerWorkbookPriceMask;
use App\Services\Ponude\LocalPonudaFileStore;
use App\Services\Ponude\PonudaObradaActivityLogger;
use App\Services\Tender\TenderWorkGroupMapper;
use App\Support\CellNoteHistory;
use App\Support\ExcelSheetCopy;
use App\Support\LocalizedNumber;
use App\Support\ManualCalcPrice;
use App\Support\NultaKalkulacija;
use App\Support\OfferComparisonSource;
use App\Support\OfferPriceFormat;
use App\Support\PredmerFiSplit;
use App\Support\PonudaOdobravanjeAccess;
use App\Support\PredmerCommercialAccess;
use App\Support\StampPrice;
use App\Support\TenderTeamAccess;
use App\Support\TenderTep0Access;
use App\Support\UserRoleAccess;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class OfferComparisonController extends Controller
{
    /** Load the whole sheet unless it exceeds this many rows. */
    /**
     * Above this, first paint is paged (infinite scroll).
     * Styled Excel-copy HTML is huge (~10–20KB/row) — even ~800 rows ≈ multi‑MB and multi‑minute parse.
     */
    private const GRID_FULL_LOAD_MAX = 120;

    /** Stricter cap when the active sheet has a visual Excel copy (sheet_grid). */
    private const GRID_FULL_LOAD_MAX_EXCEL_COPY = 80;

    /** First AJAX chunk / scroll page size. */
    private const GRID_PAGE_SIZE = 50;

    public function index(Request $request)
    {
        $this->ensureTables();

        $tenderId = $request->integer('tender_id') ?: null;
        $projectId = $request->integer('project_id') ?: null;
        $projectAnalysisOnly = $request->boolean('project_analysis') && (bool) $projectId;
        $scopedList = (bool) ($tenderId || $projectId);
        if (TenderTeamAccess::isDocumentationRestrictedUser($request->user())) {
            abort_unless($tenderId, 403, 'Tehnička analiza je dostupna samo sa kartice tendera.');
            $tender = Tender::with('project')->findOrFail($tenderId);
            abort_unless(
                TenderTeamAccess::canUseTechnicalOfferAnalysis($request->user(), $tender),
                403,
                'Nemate pristup tehničkoj analizi ovog tendera.'
            );

            $comparisons = OfferComparison::query()
                ->where('tender_id', $tender->id)
                ->with(['user:id,name'])
                ->withCount('lines')
                ->latest()
                ->paginate(20)
                ->withQueryString();

            return view('offer-comparison.technical-index', [
                'comparisons' => $comparisons,
                'tender' => $tender,
                'project' => $tender->project,
            ]);
        }

        if ($scopedList) {
            $query = OfferComparison::query()
                ->with(['user:id,name', 'tender:id,name', 'project:id,name', 'bids'])
                ->latest();

            if (Schema::hasTable('offer_comparison_izlazna_drafts')) {
                $query->with(['izlaznaDrafts' => fn ($q) => $q->forList()]);
                $query->withCount([
                    'izlaznaDrafts as open_izlazna_drafts_count' => fn ($q) => $q->where('status', '!=', 'published'),
                    'izlaznaDrafts as published_izlazna_drafts_count' => fn ($q) => $q->where('status', 'published'),
                ]);
            }
            if (Schema::hasTable('offer_comparison_sheet_statuses')) {
                $query->withCount([
                    'sheetStatuses as ready_sheets_count' => fn ($q) => $q->where('is_ready', true),
                ]);
            }

            if ($tenderId) {
                $query->where('tender_id', $tenderId);
            }
            if ($projectId) {
                $query->where('project_id', $projectId);
            }
            if ($projectAnalysisOnly) {
                $query->where('meta->realization_analysis', true);
            }

            $comparisons = $query->paginate(20)->withQueryString();
        } else {
            $comparisons = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20, 1, [
                'path' => $request->url(),
                'query' => $request->query(),
            ]);
        }
        $tender = $tenderId ? Tender::find($tenderId) : null;
        $project = $projectId ? Project::find($projectId) : ($tender?->project);

        $tenders = Tender::query()
            ->where('name', '!=', 'CONFIG')
            ->orderByDesc('id')
            ->limit(300)
            ->get(['id', 'name']);

        $projects = Project::query()
            ->orderBy('name')
            ->limit(300)
            ->get(['id', 'name', 'tender_id', 'zavodni_broj']);

        $izlaznaInProgressCount = $comparisons->getCollection()->filter(
            fn (OfferComparison $c) => $c->izlaznaInProgress()
        )->count();
        $sentPonudaIds = [];
        foreach ($comparisons as $comparisonRow) {
            $metaPonudaId = (int) ($comparisonRow->meta['izlazna_ponuda_id'] ?? 0);
            if ($metaPonudaId > 0) {
                $sentPonudaIds[] = $metaPonudaId;
            }
            if ($comparisonRow->relationLoaded('izlaznaDrafts')) {
                foreach ($comparisonRow->izlaznaDrafts as $draftRow) {
                    if ($draftRow->tender_ponuda_id) {
                        $sentPonudaIds[] = (int) $draftRow->tender_ponuda_id;
                    }
                }
            }
        }
        $sentPonude = $sentPonudaIds === []
            ? collect()
            : TenderPonuda::query()->whereIn('id', array_values(array_unique($sentPonudaIds)))->get()->keyBy('id');
        $canCopyComparison = [];
        $canViewLog = [];
        foreach ($comparisons as $comparisonRow) {
            $canCopyComparison[(int) $comparisonRow->id] = $this->canEditObrada($comparisonRow);
            $canViewLog[(int) $comparisonRow->id] = $this->canViewPreparationLog($comparisonRow);
        }
        $user = Auth::user();
        $canDeleteVariant = $user && method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'superadmin']);
        $canDeleteTenderComparisons = $canDeleteVariant && $tender !== null;
        $canManagePredmerSource = (bool) $canDeleteVariant && Schema::hasTable('offer_comparison_settings');
        $predmerSource = OfferComparisonSource::mode();

        return view('offer-comparison.index', compact(
            'comparisons',
            'tender',
            'project',
            'tenderId',
            'projectId',
            'tenders',
            'projects',
            'izlaznaInProgressCount',
            'sentPonude',
            'canCopyComparison',
            'canViewLog',
            'canDeleteVariant',
            'canDeleteTenderComparisons',
            'canManagePredmerSource',
            'predmerSource',
            'scopedList',
            'projectAnalysisOnly'
        ));
    }

    public function updatePredmerSource(Request $request)
    {
        $user = Auth::user();
        abort_unless(
            $user && method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'superadmin']),
            403
        );

        abort_unless(Schema::hasTable('offer_comparison_settings'), 503, 'Tabela offer_comparison_settings nije kreirana — pokreni migracije.');

        $data = $request->validate([
            'predmer_source' => 'required|in:drive,local',
        ]);
        OfferComparisonSource::save($data['predmer_source']);

        return back()->with(
            'success',
            $data['predmer_source'] === OfferComparisonSource::LOCAL
                ? 'Nova analiza prima samo fajlove sa računara.'
                : 'Nova analiza uzima predmer iz tenderske dokumentacije.'
        );
    }

    public function destroyTenderComparisons(Tender $tender)
    {
        $this->ensureTables();

        $user = Auth::user();
        abort_unless(
            $user && method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'superadmin']),
            403
        );

        $comparisons = OfferComparison::query()->where('tender_id', $tender->id)->get();
        if ($comparisons->isEmpty()) {
            return redirect()
                ->route('offer-comparison.index', ['tender_id' => $tender->id])
                ->with('success', 'Za ovaj tender nema poređenja za brisanje.');
        }

        $comparisonIds = $comparisons->modelKeys();
        $drafts = Schema::hasTable('offer_comparison_izlazna_drafts')
            ? OfferComparisonIzlaznaDraft::query()->whereIn('offer_comparison_id', $comparisonIds)->get()
            : collect();
        $ponudaIds = $drafts->pluck('tender_ponuda_id')
            ->merge($comparisons->map(fn (OfferComparison $comparison) => $comparison->meta['izlazna_ponuda_id'] ?? null))
            ->filter(fn ($id) => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $ponude = $ponudaIds->isEmpty()
            ? collect()
            : TenderPonuda::query()
                ->where('tender_id', $tender->id)
                ->whereIn('id', $ponudaIds)
                ->get(['id']);
        $ownedPonudaIds = $ponude->modelKeys();

        $documents = collect();
        if (
            $ownedPonudaIds !== []
            && Schema::hasTable('tender_documents')
            && Schema::hasColumn('tender_documents', 'tender_ponuda_id')
        ) {
            $documents = TenderDocument::query()
                ->where('tender_id', $tender->id)
                ->whereIn('tender_ponuda_id', $ownedPonudaIds)
                ->get();
        }

        try {
            foreach ($comparisonIds as $comparisonId) {
                $directory = 'offer-comparisons/'.$comparisonId;
                if (Storage::disk('local')->directoryExists($directory)
                    && ! Storage::disk('local')->deleteDirectory($directory)) {
                    throw new \RuntimeException('Nije moguće obrisati lokalne fajlove poređenja #'.$comparisonId.'.');
                }
            }

            $driveFileIds = Schema::hasTable('tender_documents')
                && Schema::hasColumn('tender_documents', 'file_id')
                ? $documents->pluck('file_id')->filter()->map(fn ($id) => trim((string) $id))
                : collect();
            foreach ($comparisons as $comparison) {
                $metaPonudaId = (int) ($comparison->meta['izlazna_ponuda_id'] ?? 0);
                $metaFileId = trim((string) ($comparison->meta['izlazna_ponuda_file_id'] ?? ''));
                if ($metaPonudaId > 0 && in_array($metaPonudaId, $ownedPonudaIds, true) && $metaFileId !== '') {
                    $driveFileIds->push($metaFileId);
                }
            }
            $driveStorage = new TenderStorage;
            foreach ($driveFileIds->unique()->values() as $fileId) {
                try {
                    $driveStorage->deleteFileById($fileId);
                } catch (GoogleServiceException $e) {
                    if ((int) $e->getCode() !== 404) {
                        throw $e;
                    }
                }
            }

            DB::transaction(function () use ($comparisons, $documents, $ownedPonudaIds): void {
                if ($documents->isNotEmpty()) {
                    TenderDocument::query()->whereIn('id', $documents->modelKeys())->delete();
                }
                if ($ownedPonudaIds !== []) {
                    TenderPonuda::query()->whereIn('id', $ownedPonudaIds)->delete();
                }
                $comparisons->each->delete();
            });
        } catch (\Throwable $e) {
            report($e);

            return redirect()
                ->route('offer-comparison.index', ['tender_id' => $tender->id])
                ->with('error', 'Brisanje nije završeno: '.$e->getMessage());
        }

        return redirect()
            ->route('offer-comparison.index', ['tender_id' => $tender->id])
            ->with('success', 'Obrisano je '.$comparisons->count().' poređenja i njihovi sačuvani izlazni dokumenti.');
    }

    public function create(Request $request)
    {
        $this->ensureTables();

        $tenderId = $this->resolveIdParam($request, 'tender_id');
        $projectId = $this->resolveIdParam($request, 'project_id');
        $grupaId = $this->resolveIdParam($request, 'grupa_radova_id');

        $tender = $tenderId ? Tender::find($tenderId) : null;
        $project = $projectId ? Project::find($projectId) : ($tender?->project);
        if (! $projectId && $project) {
            $projectId = $project->id;
        }

        // Projektna analiza ne bira fajlove. Kolone ulaznog predmera i nulta
        // kalkulacija dolaze iz objavljenog grida odobrene izlazne ponude.
        if ($request->boolean('predmer_projekat') && $projectId) {
            $opened = $this->openOrCreateProjectAnalysis(
                $request,
                (int) $projectId,
                $tenderId ? (int) $tenderId : null
            );
            if ($opened) {
                return $opened;
            }

            return view('offer-comparison.create', [
                'tender' => $tender,
                'project' => $project,
                'tenderId' => $tenderId,
                'projectId' => $projectId,
                'partners' => collect(),
                'grupeRadova' => collect(),
                'grupeZaFilter' => collect(),
                'grupaId' => $grupaId,
                'listaDocs' => collect(),
                'hasContext' => true,
                'preselectedDokumentIds' => [],
                'tenderPredmerFiles' => [],
                'tenderPredmerError' => null,
                'fromProjectPredmer' => true,
                'finalVersion' => null,
                'dobijenNotice' => null,
                'projectAnalysisMissingSource' => true,
            ]);
        }

        $partners = PoslovniPartner::query()->visibleInLists()->orderBy('naziv')->limit(500)->get(['id', 'naziv', 'pib']);
        $grupeRadova = GrupaRadova::query()->orderBy('sifra')->get(['id', 'sifra', 'naziv']);

        $hasContext = (bool) ($tenderId || $projectId);
        $localOnly = OfferComparisonSource::localOnly();

        // Okačeni dokumenti sa liste upita — samo ako postoji tender/projekat
        $listaDocs = $hasContext && ! $localOnly
            ? $this->collectListaDocuments($tenderId, $projectId, null, false)
            : collect();

        $kategorijeSaDokumentima = $listaDocs
            ->flatMap(fn ($d) => $d['grupa_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->filter()
            ->values();

        $grupeZaFilter = $grupeRadova
            ->filter(fn ($g) => $kategorijeSaDokumentima->contains((int) $g->id))
            ->values();

        $fromProjectPredmer = $request->boolean('predmer_projekat') && (bool) $tender && ! $localOnly;
        $finalVersion = null;
        $dobijenNotice = null;
        $tenderPredmerFiles = [];
        $tenderPredmerError = $localOnly
            ? 'Lokalni test režim je uključen. Otpremite dokumente sa računara.'
            : null;
        if ($tender && $fromProjectPredmer) {
            // Projektna analiza ne pretražuje finalne fajlove. Grid se preuzima
            // iz postojeće objavljene i odobrene izlazne ponude tek pri slanju.
            $dobijenNotice = 'Grid ulaznog predmera i nulte kolone preuzimaju se iz objavljene i odobrene izlazne ponude.';
            if (mb_strtolower(trim((string) $tender->status)) !== 'dobijen') {
                $listaDocs = collect();
            } else {
                // Projektna analiza počinje samo od predmera sa nultim
                // kolonama. Ponude iz tenderskog grida ne ulaze automatski.
                $listaDocs = collect();
            }
            $kategorijeSaDokumentima = $listaDocs
                ->flatMap(fn ($d) => $d['grupa_ids'] ?? [])
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->filter()
                ->values();
            $grupeZaFilter = $grupeRadova
                ->filter(fn ($g) => $kategorijeSaDokumentima->contains((int) $g->id))
                ->values();
        } elseif ($tender && ! $localOnly) {
            try {
                $tenderPredmerFiles = $this->predmerFilesFromTenderDokumentacija($tender);
            } catch (\Throwable $e) {
                $tenderPredmerError = 'Tenderska dokumentacija trenutno nije dostupna.';
                \Log::warning('Predmer iz tenderske dokumentacije nije učitan', [
                    'tender_id' => $tender->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $fromOld = old('selected_dokument_ids');
        if (is_array($fromOld)) {
            $preselectedDokumentIds = array_values(array_unique(array_map('intval', $fromOld)));
        } elseif ($fromProjectPredmer) {
            $preselectedDokumentIds = [];
        } elseif ($hasContext && $listaDocs->isNotEmpty()) {
            $excelIds = $listaDocs->where('is_excel', true)->pluck('dokument_id')->map(fn ($id) => (int) $id)->values();
            $pool = $excelIds->isNotEmpty()
                ? $excelIds
                : $listaDocs->pluck('dokument_id')->map(fn ($id) => (int) $id)->values();
            $preselectedDokumentIds = $pool->take(15)->all();
        } else {
            $preselectedDokumentIds = [];
        }

        return view('offer-comparison.create', compact(
            'tender',
            'project',
            'tenderId',
            'projectId',
            'partners',
            'grupeRadova',
            'grupeZaFilter',
            'grupaId',
            'listaDocs',
            'hasContext',
            'preselectedDokumentIds',
            'tenderPredmerFiles',
            'tenderPredmerError',
            'fromProjectPredmer',
            'finalVersion',
            'dobijenNotice'
        ));
    }

    /**
     * AJAX: pristigli dokumenti ponuda sa liste upita (opciono po grupi radova).
     */
    public function listaDocuments(Request $request)
    {
        $this->ensureTables();

        $data = $request->validate([
            'tender_id' => 'nullable|integer|exists:tenders,id',
            'project_id' => 'nullable|integer|exists:projects,id',
            'grupa_radova_id' => 'nullable|integer|exists:grupa_radovas,id',
            'excel_only' => 'nullable|boolean',
        ]);

        $tenderId = $data['tender_id'] ?? null;
        $projectId = $data['project_id'] ?? null;
        if (! $tenderId && ! $projectId) {
            return response()->json(['docs' => [], 'message' => 'Nedostaje tender ili projekat.'], 422);
        }

        $grupaId = isset($data['grupa_radova_id']) ? (int) $data['grupa_radova_id'] : null;
        $docs = $this->collectListaDocuments(
            $tenderId ? (int) $tenderId : null,
            $projectId ? (int) $projectId : null,
            $grupaId,
            $request->boolean('excel_only', false)
        );

        return response()->json([
            'docs' => $docs->values()->all(),
            'count' => $docs->count(),
        ]);
    }

    public function store(Request $request, OfferComparisonRunner $runner)
    {
        $this->ensureTables();

        if ($request->boolean('predmer_projekat')) {
            $projectId = (int) ($request->input('project_id') ?: 0);
            $tenderId = (int) ($request->input('tender_id') ?: 0);
            if ($projectId <= 0 && $tenderId > 0) {
                $projectId = (int) (Project::query()->where('tender_id', $tenderId)->value('id') ?: 0);
            }
            if ($projectId > 0) {
                $opened = $this->openOrCreateProjectAnalysis(
                    $request,
                    $projectId,
                    $tenderId > 0 ? $tenderId : null
                );
                if ($opened) {
                    return $opened;
                }

                return back()->withInput()->with(
                    'error',
                    'Nema objavljenog grida označenog kao odobrena izlazna ponuda iz kog može da se otvori projektna analiza.'
                );
            }
        }

        $data = $request->validate([
            'title' => 'nullable|string|max:255',
            'tender_id' => 'nullable|exists:tenders,id',
            'project_id' => 'nullable|exists:projects,id',
            'grupa_radova_id' => 'nullable|exists:grupa_radovas,id',
            'predmer_drive_url' => 'nullable|string|max:1000',
            'predmer_file' => 'nullable|file|mimes:xlsx,xls,xlsm,csv,pdf|max:51200',
            'predmer_files' => 'nullable|array|max:20',
            'predmer_files.*' => 'file|mimes:xlsx,xls,xlsm,csv,pdf|max:51200',
            'selected_dokument_ids' => 'nullable|array|max:15',
            'selected_dokument_ids.*' => 'integer|exists:ponuda_dokuments,id',
            'bids' => 'nullable|array|max:15',
            'bids.*.label' => 'nullable|string|max:255',
            'bids.*.poslovni_partner_id' => 'nullable|exists:poslovni_partners,id',
            'bids.*.drive_url' => 'nullable|string|max:1000',
            'bids.*.drive_file_id' => 'nullable|string|max:128',
            'bids.*.file_name' => 'nullable|string|max:255',
            'bids.*.file' => 'nullable|file|mimes:xlsx,xls,xlsm,csv,pdf|max:51200',
            'bids.*.selected' => 'nullable|in:0,1',
            'bids.*.tip_angazovanja' => 'nullable|in:materijal,rad,radimaterijal',
            'bids.*.sheets' => 'nullable|array',
            'bids.*.sheets.*' => 'string|max:191',
            'predmer_sheets' => 'nullable|array',
            'predmer_sheets.*' => 'string|max:191',
            'run_async' => 'nullable|boolean',
            'continue_without_predmer' => 'nullable|boolean',
            'predmer_projekat' => 'nullable|boolean',
            'predmer_file_ids' => 'nullable|array|max:20',
            'predmer_file_ids.*' => 'string|max:128',
            'predmer_file_roles' => 'nullable|array|max:40',
            'predmer_file_roles.*' => 'nullable|in:opis,prilog',
            'predmer_upload_role_names' => 'nullable|array|max:20',
            'predmer_upload_role_names.*' => 'string|max:255',
            'predmer_upload_role_values' => 'nullable|array|max:20',
            'predmer_upload_role_values.*' => 'nullable|in:opis,prilog',
        ]);

        $localOnly = OfferComparisonSource::localOnly();
        $predmerFileId = OfferComparisonRunner::extractDriveFileId($data['predmer_drive_url'] ?? null);
        $predmerUploads = $this->collectPredmerUploads($request);
        $hasPredmerUpload = $predmerUploads !== [];
        $hasDriveBidReference = collect($data['bids'] ?? [])->contains(
            static fn ($bid): bool => is_array($bid)
                && (
                    filled($bid['drive_url'] ?? null)
                    || filled($bid['drive_file_id'] ?? null)
                )
        );
        if ($localOnly && (
            $predmerFileId
            || ! empty($data['selected_dokument_ids'])
            || ! empty($data['predmer_file_ids'])
            || $hasDriveBidReference
        )) {
            return back()->withInput()->with(
                'error',
                'Lokalni test režim prihvata samo fajlove otpremljene sa računara, bez Drive dokumenata.'
            );
        }
        if ($localOnly && ! empty($data['tender_id']) && ! $hasPredmerUpload) {
            return back()->withInput()->with(
                'error',
                'U lokalnom test režimu otpremite predmer sa računara.'
            );
        }
        $continueWithoutPredmer = $request->boolean('continue_without_predmer');
        $hasTender = ! empty($data['tender_id']);
        $baselineFromOffer = false;
        $predmerNameFromOffer = null;
        $predmerUrlFromOffer = null;
        $baselineBidLocalIndex = null;
        $fromTenderDocs = false;
        $tenderPredmerDocs = [];
        $projectLocalPredmerPath = null;

        $bidRows = [];
        $seenFids = [];
        $skippedPdf = 0;

        // Izbor iz padajuće liste već okačenih dokumenata
        $selectedDocIds = array_values(array_unique(array_map('intval', $data['selected_dokument_ids'] ?? [])));
        if ($selectedDocIds !== []) {
            $docs = PonudaDokument::query()
                ->with([
                    'ponuda.poslovniPartner:id,naziv',
                    'ponuda:id,poslovni_partner_id,poslovni_partner_name,naziv_ponudjaca,materijal,radimaterijal',
                ])
                ->whereIn('id', $selectedDocIds)
                ->get()
                // zadrži redosled izbora
                ->sortBy(fn ($d) => array_search((int) $d->id, $selectedDocIds, true))
                ->values();

            foreach ($docs as $doc) {
                if ($this->looksLikePdf((string) ($doc->filename ?: ''))) {
                    $skippedPdf++;
                    continue;
                }
                $fid = trim((string) ($doc->google_file_id ?: $doc->path ?: ''));
                if ($fid === '' || isset($seenFids[$fid])) {
                    continue;
                }
                $seenFids[$fid] = true;
                $lista = $doc->ponuda;
                $partnerName = $lista?->poslovniPartner?->naziv
                    ?: ($lista?->poslovni_partner_name ?: $lista?->naziv_ponudjaca ?: 'Ponuda');
                $bidRows[] = [
                    'index' => null,
                    'label' => $partnerName,
                    'poslovni_partner_id' => $lista?->poslovni_partner_id,
                    'lista_ponuda_id' => $lista?->id,
                    'tip_angazovanja' => $lista ? $lista->tipAngazovanja() : null,
                    'drive_file_id' => $fid,
                    'drive_url' => 'https://drive.google.com/file/d/'.$fid.'/view',
                    'file_name' => $doc->filename ?: null,
                    'has_file' => false,
                ];
            }
        }

        foreach ($data['bids'] ?? [] as $i => $bid) {
            if (array_key_exists('selected', $bid) && (string) $bid['selected'] !== '1') {
                continue;
            }

            $fid = OfferComparisonRunner::extractDriveFileId($bid['drive_url'] ?? null)
                ?: (trim((string) ($bid['drive_file_id'] ?? '')) ?: null);
            $hasFile = $request->hasFile("bids.$i.file");
            $uploadName = $hasFile ? (string) $request->file("bids.$i.file")->getClientOriginalName() : '';
            $namedFile = $uploadName !== '' ? $uploadName : (string) ($bid['file_name'] ?? '');
            if ($this->looksLikePdf($namedFile)) {
                $skippedPdf++;
                continue;
            }
            if ((! $fid && ! $hasFile) || ($fid && isset($seenFids[$fid]))) {
                continue;
            }
            if ($fid) {
                $seenFids[$fid] = true;
            }
            $tip = $bid['tip_angazovanja'] ?? ListaPonuda::TIP_RAD;
            if (! in_array($tip, [ListaPonuda::TIP_MATERIJAL, ListaPonuda::TIP_RAD, ListaPonuda::TIP_RAD_I_MATERIJAL], true)) {
                $tip = ListaPonuda::TIP_RAD;
            }
            $bidRows[] = [
                'index' => $i,
                'label' => $bid['label'] ?? null,
                'poslovni_partner_id' => $bid['poslovni_partner_id'] ?? null,
                'lista_ponuda_id' => null,
                'tip_angazovanja' => $tip,
                'drive_file_id' => $fid,
                'drive_url' => $bid['drive_url']
                    ?? ($fid ? 'https://drive.google.com/file/d/'.$fid.'/view' : null),
                'file_name' => $bid['file_name'] ?? null,
                'has_file' => $hasFile,
            ];
        }

        if ($bidRows === [] && empty($data['tender_id'])) {
            return back()->withInput()->with(
                'error',
                ($skippedPdf ?? 0) > 0
                    ? 'PDF ponuda se ne unosi u poređenje. Dodaj Excel.'
                    : 'Dodaj bar jedan dokument ponude (upload ili Drive link). Tender/projekat nije obavezan.'
            );
        }

        // Bez tendera/projekta — samo ručno dodati dokumenti (ne lista upita)
        if (! ($data['tender_id'] ?? null) && ! ($data['project_id'] ?? null)) {
            $hasManualFile = collect($bidRows)->contains(fn ($r) => ! empty($r['has_file']) || ! empty($r['drive_file_id']));
            if (! $hasManualFile) {
                return back()->withInput()->with(
                    'error',
                    'Bez tendera/projekta moraš ručno dodati dokumente (Excel/PDF upload ili Drive link).'
                );
            }
        }

        $selectedFinalIds = array_values(array_unique(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            $data['predmer_file_ids'] ?? []
        ))));

        if (! $request->boolean('predmer_projekat') && ! $predmerFileId && ! $hasPredmerUpload) {
            if ($hasTender) {
                $tenderForPredmer = Tender::find($data['tender_id']);
                $availableTenderPredmerDocs = $tenderForPredmer
                    ? $this->predmerFilesFromTenderDokumentacija($tenderForPredmer)
                    : [];
                if ($availableTenderPredmerDocs === []) {
                    return back()->withInput()->with(
                        'error',
                        'U tenderskoj dokumentaciji nema Excel predmera za ovaj tender.'
                    );
                }
                $wanted = array_flip($selectedFinalIds);
                $tenderPredmerDocs = array_values(array_filter(
                    $availableTenderPredmerDocs,
                    static fn (array $doc) => isset($wanted[(string) ($doc['file_id'] ?? '')])
                ));
                if ($tenderPredmerDocs === []) {
                    return back()->withInput()->with(
                        'error',
                        'Izaberi bar jedan Excel dokument iz tenderske dokumentacije (ili uploaduj predmer).'
                    );
                }
                $fromTenderDocs = true;
                $predmerFileId = $tenderPredmerDocs[0]['file_id'];
                $predmerUrlFromOffer = $tenderPredmerDocs[0]['url'];
                $predmerNameFromOffer = $tenderPredmerDocs[0]['name']
                    .(count($tenderPredmerDocs) > 1 ? ' (+'.(count($tenderPredmerDocs) - 1).')' : '');
            } elseif (! $projectLocalPredmerPath) {

            if (! $continueWithoutPredmer) {
                return back()->withInput()->with('error', 'Dodaj predmer ili potvrdi nastavak sa priloženim ponudama.');
            }

            // Prva priložena ponuda = osnovni predmer (baza za poređenje) — samo bez tendera
            $baseline = $bidRows[0];
            if (! empty($baseline['drive_file_id'])) {
                $predmerFileId = $baseline['drive_file_id'];
                $predmerUrlFromOffer = $baseline['drive_url'] ?? null;
                $predmerNameFromOffer = $baseline['file_name']
                    ?: ('Osnova: '.($baseline['label'] ?: 'prva ponuda'));
                $baselineFromOffer = true;
            } elseif (! empty($baseline['has_file']) && $baseline['index'] !== null) {
                $baselineBidLocalIndex = $baseline['index'];
                $predmerNameFromOffer = $request->file('bids.'.$baseline['index'].'.file')->getClientOriginalName();
                $baselineFromOffer = true;
            } else {
                return back()->withInput()->with('error', 'Prva izabrana ponuda nema fajl koji može biti osnovni predmer.');
            }
            }
        }

        $tenderId = $data['tender_id'] ?? null;
        $projectId = $data['project_id'] ?? null;
        if (! $projectId && $tenderId) {
            $projectId = Project::where('tender_id', $tenderId)->value('id');
        }

        if ($request->boolean('predmer_projekat') && $projectId) {
            $opened = $this->openOrCreateProjectAnalysis(
                $request,
                (int) $projectId,
                $tenderId ? (int) $tenderId : null
            );
            if ($opened) {
                return $opened;
            }

            return back()->withInput()->with(
                'error',
                'Nema objavljenog grida označenog kao odobrena izlazna ponuda iz kog može da se otvori projektna analiza.'
            );
        }

        $grupaId = $data['grupa_radova_id'] ?? null;
        $grupaLabel = null;
        if ($grupaId) {
            $g = GrupaRadova::find($grupaId);
            $grupaLabel = $g ? trim(($g->sifra ? $g->sifra.' — ' : '').$g->naziv) : null;
        }

        $predmerExtraFileIds = [];
        $predmerDriveDocs = [];
        $predmerUrl = $data['predmer_drive_url'] ?? $predmerUrlFromOffer;
        $predmerName = $predmerNameFromOffer;
        if ($fromTenderDocs) {
            $predmerDriveDocs = $tenderPredmerDocs;
            $predmerExtraFileIds = array_values(array_filter(array_map(
                static fn (array $doc) => (string) ($doc['file_id'] ?? ''),
                array_slice($tenderPredmerDocs, 1)
            )));
            $predmerName = $predmerNameFromOffer;
            $predmerUrl = $predmerUrlFromOffer;
        }
        if ($hasPredmerUpload) {
            $predmerName = $predmerUploads[0]->getClientOriginalName()
                .(count($predmerUploads) > 1 ? ' (+'.(count($predmerUploads) - 1).')' : '');
        }

        // Sa tenderom: upload predmera na Drive (Analiza ponuda / Predmer investitora) radi rerun-a.
        // Bez Drive-a fajl ostaje na disku (local: id) da kasniji rerun ne traži Google.
        if ($hasPredmerUpload && $tenderId && ! $localOnly) {
            $tender = Tender::find($tenderId);
            $storage = new TenderStorage;
            if ($tender && $storage->isConfigured()) {
                $folderPath = 'Tenderi/'.$tender->name.'/Analiza ponuda/Predmer investitora';
                foreach ($predmerUploads as $i => $upload) {
                    try {
                        $uploaded = $storage->uploadFile($folderPath, $upload);
                        TenderDocument::create([
                            'tender_id' => $tender->id,
                            'folder_id' => $uploaded['folder_id'] ?? null,
                            'file_id' => $uploaded['file_id'],
                            'name' => $uploaded['name'],
                            'path' => $folderPath,
                            'link' => 'https://drive.google.com/file/d/'.$uploaded['file_id'].'/view',
                        ]);
                        $predmerDriveDocs[] = [
                            'file_id' => $uploaded['file_id'],
                            'name' => $uploaded['name'],
                            'url' => $uploaded['webViewLink']
                                ?? ('https://drive.google.com/file/d/'.$uploaded['file_id'].'/view'),
                        ];
                        if ($i === 0 && ! $predmerFileId) {
                            $predmerFileId = $uploaded['file_id'];
                            $predmerUrl = $predmerDriveDocs[0]['url'];
                        } elseif ($i > 0) {
                            $predmerExtraFileIds[] = $uploaded['file_id'];
                        }
                    } catch (\Throwable $e) {
                        \Log::warning('Predmer investitora Drive upload failed', [
                            'tender_id' => $tenderId,
                            'file' => $upload->getClientOriginalName(),
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            }
        }

        if ($hasPredmerUpload && ! $predmerFileId) {
            $stored = app(LocalPonudaFileStore::class)->storeMany(
                $predmerUploads,
                'predmer-investitora/'.($tenderId ?: 'bez-tendera')
            );
            foreach ($stored as $i => $uploaded) {
                $predmerDriveDocs[] = [
                    'file_id' => $uploaded['file_id'],
                    'name' => $uploaded['name'],
                    'url' => null,
                ];
                if ($i === 0) {
                    $predmerFileId = $uploaded['file_id'];
                    $predmerUrl = null;
                } else {
                    $predmerExtraFileIds[] = $uploaded['file_id'];
                }
            }
        }

        $comparison = OfferComparison::create([
            'project_id' => $projectId,
            'tender_id' => $tenderId,
            'user_id' => Auth::id(),
            'title' => $data['title'] ?: (
                ($tenderId ? 'Analiza ponuda ' : 'Poređenje ')
                .($grupaLabel ? $grupaLabel.' · ' : '')
                .now()->format('d.m.Y H:i')
            ),
            'predmer_drive_file_id' => $predmerFileId,
            'predmer_url' => $predmerUrl,
            'predmer_name' => $predmerName,
            'status' => 'draft',
            'meta' => array_filter([
                'grupa_radova_id' => $grupaId,
                'grupa_radova_label' => $grupaLabel,
                'baseline_from_offer' => $baselineFromOffer ?: null,
                'realization_analysis' => $request->boolean('predmer_projekat') ?: null,
                'predmer_source' => $projectLocalPredmerPath ? 'project_izlazna_boq' : null,
                'predmer_sheets' => $this->normalizeSheetList($data['predmer_sheets'] ?? null),
                'predmer_extra_file_ids' => $predmerExtraFileIds !== [] ? $predmerExtraFileIds : null,
                'predmer_drive_docs' => $predmerDriveDocs !== [] ? $predmerDriveDocs : null,
                'predmer_file_names' => $hasPredmerUpload
                    ? array_values(array_map(static fn ($u) => $u->getClientOriginalName(), $predmerUploads))
                    : ($projectLocalPredmerPath
                        ? [basename((string) $projectLocalPredmerPath)]
                        : ($fromTenderDocs
                            ? array_values(array_map(static fn (array $doc) => (string) $doc['name'], $tenderPredmerDocs))
                            : null)),
                'predmer_upload_count' => $hasPredmerUpload ? count($predmerUploads) : null,
                'predmer_file_roles' => $this->predmerFileRolesForMeta(
                    $data,
                    $fromTenderDocs ? $tenderPredmerDocs : []
                ),
            ]),
        ]);

        $localPaths = [];
        try {
            if ($hasPredmerUpload) {
                $paths = [];
                foreach ($predmerUploads as $upload) {
                    $paths[] = $runner->storeUploadedTemp($upload);
                }
                $localPaths['predmer'] = $paths[0];
                if (count($paths) > 1) {
                    $localPaths['predmer_extra'] = array_slice($paths, 1);
                }
            } elseif ($projectLocalPredmerPath) {
                $tmpDir = storage_path('app/offer_comparison_tmp');
                if (! is_dir($tmpDir)) {
                    @mkdir($tmpDir, 0775, true);
                }
                $tmp = $tmpDir.'/'.uniqid('project_boq_', true).'_'.basename($projectLocalPredmerPath);
                if (! @copy($projectLocalPredmerPath, $tmp)) {
                    throw new \RuntimeException('Neuspelo kopiranje projektnog predmera u privremeni folder.');
                }
                $localPaths['predmer'] = $tmp;
            } elseif ($baselineBidLocalIndex !== null) {
                $localPaths['predmer'] = $runner->storeUploadedTemp(
                    $request->file('bids.'.$baselineBidLocalIndex.'.file')
                );
            }

            foreach ($bidRows as $order => $row) {
                $bidSheets = null;
                if ($row['index'] !== null) {
                    $bidSheets = $this->normalizeSheetList($data['bids'][$row['index']]['sheets'] ?? null);
                }
                $bid = OfferComparisonBid::create([
                    'offer_comparison_id' => $comparison->id,
                    'poslovni_partner_id' => $row['poslovni_partner_id'],
                    'lista_ponuda_id' => $row['lista_ponuda_id'] ?? null,
                    'label' => $row['label'],
                    'tip_angazovanja' => $row['tip_angazovanja'] ?? null,
                    'drive_file_id' => $row['drive_file_id'],
                    'file_url' => $row['drive_url'],
                    'file_name' => ($row['has_file'] && $row['index'] !== null)
                        ? $request->file('bids.'.$row['index'].'.file')->getClientOriginalName()
                        : ($row['file_name'] ?? null),
                    'sort_order' => $order,
                    'selected_sheets' => $bidSheets,
                ]);
                if ($row['has_file'] && $row['index'] !== null) {
                    $localPaths['bid_'.$bid->id] = $runner->storeUploadedTemp(
                        $request->file('bids.'.$row['index'].'.file')
                    );
                }
            }

            // Van HTTP requesta (CLI nohup / afterResponse) — izbegava 504 na portalu.
            $durablePaths = $this->persistRunLocalPaths($comparison, $localPaths);
            $meta = is_array($comparison->meta) ? $comparison->meta : [];
            $meta['run_local_paths'] = $durablePaths;
            $meta['processing_queued_at'] = now()->toIso8601String();
            $comparison->update([
                'status' => 'processing',
                'error_message' => null,
                'meta' => $meta,
            ]);

            $started = $this->dispatchOfferComparisonRun($comparison, $durablePaths);

            return redirect()
                ->route('offer-comparison.show', $comparison)
                ->with('success', $started
                    ? 'Obrada je pokrenuta u pozadini.'
                    : 'Analiza je kreirana, ali pozadinski proces nije startovao — klikni „Pokreni obradu ponovo”.');
        } catch (\Throwable $e) {
            $this->cleanupLocalPaths($localPaths);
            $comparison->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return redirect()
                ->route('offer-comparison.show', $comparison)
                ->with('error', 'Greška: '.$e->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $tenderPredmerDocs
     * @return array{by_id: array<string, string>, by_name: array<string, string>}|null
     */
    private function predmerFileRolesForMeta(array $data, array $tenderPredmerDocs): ?array
    {
        $raw = is_array($data['predmer_file_roles'] ?? null) ? $data['predmer_file_roles'] : [];
        $nameById = [];
        foreach ($tenderPredmerDocs as $doc) {
            $id = trim((string) ($doc['file_id'] ?? ''));
            $name = trim((string) ($doc['name'] ?? ''));
            if ($id !== '' && $name !== '') {
                $nameById[$id] = $name;
            }
        }
        $byId = [];
        $byName = [];
        foreach ($raw as $key => $role) {
            $role = is_string($role) ? trim($role) : '';
            if (! in_array($role, ['opis', 'prilog'], true)) {
                continue;
            }
            $key = trim((string) $key);
            if ($key === '') {
                continue;
            }
            $byId[$key] = $role;
            $byName[$nameById[$key] ?? $key] = $role;
        }
        $uploadNames = is_array($data['predmer_upload_role_names'] ?? null) ? array_values($data['predmer_upload_role_names']) : [];
        $uploadRoles = is_array($data['predmer_upload_role_values'] ?? null) ? array_values($data['predmer_upload_role_values']) : [];
        foreach ($uploadNames as $index => $uploadName) {
            $uploadName = trim((string) $uploadName);
            $uploadRole = trim((string) ($uploadRoles[$index] ?? ''));
            if ($uploadName === '' || ! in_array($uploadRole, ['opis', 'prilog'], true)) {
                continue;
            }
            $byName[$uploadName] = $uploadRole;
            $byId[$uploadName] = $uploadRole;
        }
        if ($byName === []) {
            return null;
        }

        return ['by_id' => $byId, 'by_name' => $byName];
    }

    /**
     * Lagani status za poll dok je obrada u toku (bez reload cele strane).
     */
    public function statusJson(OfferComparison $comparison)
    {
        $this->ensureTables();
        abort_unless(auth()->check(), 403);

        $progress = \App\Services\OfferComparison\OfferComparisonRunner::readProgress((int) $comparison->id);
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        if ($progress === null && $comparison->status === 'processing') {
            $names = is_array($meta['predmer_file_names'] ?? null) ? $meta['predmer_file_names'] : [];
            $docs = is_array($meta['predmer_drive_docs'] ?? null) ? $meta['predmer_drive_docs'] : [];
            $guessTotal = max(count($names), count($docs), 1);
            $queuedAt = isset($meta['processing_queued_at']) ? strtotime((string) $meta['processing_queued_at']) : false;
            $stale = $queuedAt !== false && (time() - $queuedAt) > 90;
            $progress = [
                'done' => 0,
                'total' => $guessTotal,
                'percent' => 0,
                'phase' => $stale ? 'stale' : 'queued',
                'current' => null,
                'message' => $stale
                    ? 'Proces nije startovao — klikni „Pokreni obradu ponovo”.'
                    : 'Pokretanje pozadinskog procesa…',
            ];
        }

        return response()->json([
            'id' => (int) $comparison->id,
            'status' => (string) $comparison->status,
            'error_message' => $comparison->error_message,
            'ready' => $comparison->status === 'ready',
            'failed' => $comparison->status === 'failed',
            'processing' => $comparison->status === 'processing',
            'progress' => $progress,
            'spawn' => $meta['processing_spawn'] ?? null,
        ]);
    }

    /**
     * Ponovo pokreni zaglavljenu / failed analizu (npr. posle 504).
     */
    public function retryProcessing(OfferComparison $comparison)
    {
        $this->ensureTables();
        abort_unless(auth()->check(), 403);
        abort_unless(in_array((string) $comparison->status, ['processing', 'failed', 'draft'], true), 422,
            'Ponovno pokretanje je dostupno samo dok je obrada u toku, neuspešna ili draft.');

        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $paths = is_array($meta['run_local_paths'] ?? null) ? $meta['run_local_paths'] : [];
        // Ako temp fajlovi više ne postoje — runner skida sa Drive id-ova.
        $paths = $this->existingRunPathsOnly($paths);

        $meta['processing_queued_at'] = now()->toIso8601String();
        $meta['processing_retry_at'] = now()->toIso8601String();
        $meta['run_local_paths'] = $paths;
        $comparison->update([
            'status' => 'processing',
            'error_message' => null,
            'meta' => $meta,
        ]);

        $started = $this->dispatchOfferComparisonRun($comparison, $paths);

        return redirect()
            ->route('offer-comparison.show', $comparison)
            ->with('success', $started
                ? 'Obrada je ponovo pokrenuta u pozadini.'
                : 'Nije uspelo pokretanje pozadine — proveri log ili pokušaj ponovo.');
    }

    /**
     * Korisnik je u dijalogu izabrao kolone. Tek tada kreće upis predmera.
     */
    public function confirmColumns(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        abort_unless(auth()->check(), 403);
        abort_unless((string) $comparison->status === 'awaiting_columns', 422, 'Izbor kolona nije otvoren.');

        $data = $request->validate([
            'sheets' => 'required|array|min:1|max:80',
            'sheets.*.key' => 'required|string|max:500',
            'sheets.*.opis' => 'nullable|integer|min:0|max:80',
            'sheets.*.sifra' => 'nullable|integer|min:0|max:80',
            'sheets.*.redni_broj' => 'nullable|integer|min:0|max:80',
            'sheets.*.jm' => 'nullable|integer|min:0|max:80',
            'sheets.*.kolicina' => 'nullable|integer|min:0|max:80',
            'sheets.*.cena' => 'nullable|integer|min:0|max:80',
            'sheets.*.ukupno' => 'nullable|integer|min:0|max:80',
            'sheets.*.oznaka' => 'nullable|in:opis,prilog,rekapitulacija',
            'files' => 'nullable|array|max:40',
            'files.*.name' => 'nullable|string|max:500',
            'files.*.oznaka' => 'nullable|in:opis,prilog',
        ]);

        $roles = ['opis', 'sifra', 'redni_broj', 'jm', 'kolicina', 'cena', 'ukupno'];
        $map = [];
        $outsideGrid = [];
        $recapSheets = [];
        $fileRolesIn = [];
        foreach ($data['files'] ?? [] as $fileRow) {
            if (! is_array($fileRow)) {
                continue;
            }
            $fileName = trim((string) ($fileRow['name'] ?? ''));
            $fileOznaka = trim((string) ($fileRow['oznaka'] ?? ''));
            if ($fileName === '') {
                continue;
            }
            $fileRolesIn[$fileName] = in_array($fileOznaka, ['opis', 'prilog'], true) ? $fileOznaka : '';
        }
        $valueColumns = is_array($comparison->meta['value_columns'] ?? null) ? $comparison->meta['value_columns'] : [];
        foreach ($data['sheets'] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $key = (string) ($row['key'] ?? '');
            if ($key === '') {
                continue;
            }
            [$fileName] = array_pad(explode('||', $key, 2), 2, '');
            $fileName = trim((string) $fileName);
            if (($fileRolesIn[$fileName] ?? '') !== '') {
                $outsideGrid[$key] = $fileRolesIn[$fileName];
                unset($valueColumns[$key]);

                continue;
            }
            $oznaka = trim((string) ($row['oznaka'] ?? ''));
            if ($oznaka === 'rekapitulacija') {
                $recapSheets[$key] = true;
                $map[$key] = [
                    'opis' => null,
                    'sifra' => null,
                    'redni_broj' => null,
                    'jm' => null,
                    'kolicina' => null,
                    'cena' => null,
                    'ukupno' => null,
                ];
                unset($valueColumns[$key]);

                continue;
            }
            if (in_array($oznaka, ['opis', 'prilog'], true)) {
                $outsideGrid[$key] = $oznaka;
                unset($valueColumns[$key]);

                continue;
            }
            $entry = [];
            $explicit = [];
            foreach ($roles as $role) {
                $raw = $row[$role] ?? null;
                if ($raw === null || $raw === '') {
                    $entry[$role] = null;
                    continue;
                }
                $entry[$role] = (int) $raw;
                $explicit[] = $role;
            }
            $map[$key] = $entry;
            $valueColumns[$key] = array_replace(
                is_array($valueColumns[$key] ?? null) ? $valueColumns[$key] : [],
                $entry,
                [
                    'explicit' => $explicit,
                    'cena_indexes' => $entry['cena'] !== null ? [(int) $entry['cena']] : [],
                ]
            );
        }
        if ($map === [] && $outsideGrid === []) {
            return back()->with('error', 'Nema sheeta za mapiranje kolona.');
        }

        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $sheetRoles = is_array($meta['sheet_roles'] ?? null) ? $meta['sheet_roles'] : [];
        $storedFileRoles = is_array($meta['predmer_file_roles'] ?? null) ? $meta['predmer_file_roles'] : [];
        $byName = is_array($storedFileRoles['by_name'] ?? null) ? $storedFileRoles['by_name'] : [];
        foreach ($fileRolesIn as $fileName => $fileOznaka) {
            if ($fileOznaka === '') {
                unset($byName[$fileName]);
            } else {
                $byName[$fileName] = $fileOznaka;
            }
        }
        $storedFileRoles['by_name'] = $byName;
        $meta['predmer_file_roles'] = $storedFileRoles;
        foreach ($data['sheets'] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $key = (string) ($row['key'] ?? '');
            if ($key === '') {
                continue;
            }
            [$fileName] = array_pad(explode('||', $key, 2), 2, '');
            $coveredByDocument = ($fileRolesIn[trim((string) $fileName)] ?? '') !== '';
            if ($coveredByDocument || ! isset($outsideGrid[$key])) {
                unset($sheetRoles[$key]);
            }
        }
        foreach ($outsideGrid as $key => $oznaka) {
            [$fileName] = array_pad(explode('||', $key, 2), 2, '');
            if (($fileRolesIn[trim((string) $fileName)] ?? '') !== '') {
                continue;
            }
            $sheetRoles[$key] = $oznaka;
        }
        foreach (array_keys($recapSheets) as $key) {
            [$fileName] = array_pad(explode('||', (string) $key, 2), 2, '');
            if (($fileRolesIn[trim((string) $fileName)] ?? '') !== '') {
                continue;
            }
            $sheetRoles[$key] = 'rekapitulacija';
        }
        $meta['sheet_roles'] = $sheetRoles;
        $meta['predmer_column_map'] = $map;
        $meta['columns_confirmed'] = true;
        $meta['value_columns'] = $valueColumns;
        $meta['processing_queued_at'] = now()->toIso8601String();
        $paths = is_array($meta['run_local_paths'] ?? null) ? $this->existingRunPathsOnly($meta['run_local_paths']) : [];
        $meta['run_local_paths'] = $paths;
        $comparison->update([
            'status' => 'processing',
            'error_message' => null,
            'meta' => $meta,
        ]);

        $started = $this->dispatchOfferComparisonRun($comparison, $paths);

        return redirect()
            ->route('offer-comparison.show', $comparison)
            ->with('success', $started
                ? 'Kolone su sačuvane. Predmer se učitava.'
                : 'Kolone su sačuvane, ali pozadinski proces nije startovao — klikni „Pokreni obradu ponovo”.');
    }

    /**
     * Pokreni obradu van HTTP: preferira CLI nohup (preživljava php-fpm), pa afterResponse.
     *
     * @param  array<string, mixed>  $paths
     */
    private function dispatchOfferComparisonRun(OfferComparison $comparison, array $paths = []): bool
    {
        $runner = app(\App\Services\OfferComparison\OfferComparisonRunner::class);
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $names = is_array($meta['predmer_file_names'] ?? null) ? $meta['predmer_file_names'] : [];
        $docs = is_array($meta['predmer_drive_docs'] ?? null) ? $meta['predmer_drive_docs'] : [];
        $total = max(count($names), count($docs), 1);

        $runner->reportProgress($comparison, [
            'done' => 0,
            'total' => $total,
            'phase' => 'queued',
            'current' => null,
            'message' => 'Pokrećem pozadinski proces…',
        ]);

        $spawn = $this->spawnOfferComparisonCli((int) $comparison->id);
        $meta['processing_spawn'] = $spawn;
        $comparison->update(['meta' => array_merge(is_array($comparison->meta) ? $comparison->meta : [], [
            'processing_spawn' => $spawn,
            'run_local_paths' => $paths !== [] ? $paths : ($meta['run_local_paths'] ?? []),
        ])]);

        if (! empty($spawn['ok'])) {
            $runner->reportProgress($comparison, [
                'done' => 0,
                'total' => $total,
                'phase' => 'queued',
                'current' => null,
                'message' => 'Pozadinski CLI proces pokrenut (PID '.($spawn['pid'] ?? '?').')…',
            ]);

            return true;
        }

        // Fallback: afterResponse (može pasti na nekim php-fpm podešavanjima).
        try {
            RunOfferComparisonJob::dispatch($comparison->id, $paths)->afterResponse();
            $runner->reportProgress($comparison, [
                'done' => 0,
                'total' => $total,
                'phase' => 'queued',
                'current' => null,
                'message' => 'Obrada zakazana posle HTTP odgovora…',
            ]);

            return true;
        } catch (\Throwable $e) {
            report($e);
            $runner->reportProgress($comparison, [
                'done' => 0,
                'total' => $total,
                'phase' => 'failed',
                'current' => null,
                'message' => 'Nije pokrenuto: '.$e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * @return array{ok: bool, pid?: int|string|null, method?: string, error?: string, log?: string}
     */
    private function spawnOfferComparisonCli(int $comparisonId): array
    {
        if (! function_exists('exec')) {
            return ['ok' => false, 'error' => 'exec() disabled'];
        }

        // PHP_BINARY pod php-fpm često nije CLI — forsiraj php CLI.
        $php = (string) (config('services.offer_comparison.php_binary') ?: '');
        if ($php === '' || ! is_file($php)) {
            $bin = defined('PHP_BINARY') ? (string) PHP_BINARY : '';
            if ($bin !== '' && is_file($bin) && stripos($bin, 'fpm') === false) {
                $php = $bin;
            } elseif (is_file('/usr/bin/php')) {
                $php = '/usr/bin/php';
            } else {
                $php = 'php';
            }
        }
        $artisan = base_path('artisan');
        $logDir = storage_path('logs');
        if (! is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        $log = $logDir.'/offer-comparison-'.$comparisonId.'.log';
        $cmd = sprintf(
            'cd %s && nohup %s %s offer-comparison:run %d >> %s 2>&1 & echo $!',
            escapeshellarg(base_path()),
            escapeshellarg($php),
            escapeshellarg($artisan),
            $comparisonId,
            escapeshellarg($log)
        );

        $output = [];
        $code = 0;
        @exec($cmd, $output, $code);
        $pid = trim((string) ($output[0] ?? ''));
        if ($pid !== '' && ctype_digit($pid)) {
            return [
                'ok' => true,
                'pid' => (int) $pid,
                'method' => 'cli_nohup',
                'log' => $log,
            ];
        }

        return [
            'ok' => false,
            'method' => 'cli_nohup',
            'error' => 'no pid (exit '.$code.')',
            'log' => $log,
        ];
    }

    /**
     * Kopiraj upload temp fajlove u trajniji folder poređenja (preživljava afterResponse).
     *
     * @param  array<string, mixed>  $localPaths
     * @return array<string, mixed>
     */
    private function persistRunLocalPaths(OfferComparison $comparison, array $localPaths): array
    {
        if ($localPaths === []) {
            return [];
        }
        $dir = storage_path('app/offer-comparisons/'.$comparison->id.'/run');
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return $localPaths;
        }

        $out = [];
        foreach ($localPaths as $key => $path) {
            if (is_array($path)) {
                $list = [];
                foreach ($path as $i => $one) {
                    if (! is_string($one) || ! is_file($one)) {
                        continue;
                    }
                    $dest = $dir.'/'.$key.'_'.$i.'_'.basename($one);
                    if (@copy($one, $dest)) {
                        $list[] = $dest;
                        @unlink($one);
                    } else {
                        $list[] = $one;
                    }
                }
                if ($list !== []) {
                    $out[$key] = $list;
                }

                continue;
            }
            if (! is_string($path) || ! is_file($path)) {
                continue;
            }
            $dest = $dir.'/'.$key.'_'.basename($path);
            if (@copy($path, $dest)) {
                $out[$key] = $dest;
                @unlink($path);
            } else {
                $out[$key] = $path;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $paths
     * @return array<string, mixed>
     */
    private function existingRunPathsOnly(array $paths): array
    {
        $out = [];
        foreach ($paths as $key => $path) {
            if (is_array($path)) {
                $list = array_values(array_filter($path, static fn ($p) => is_string($p) && is_file($p)));
                if ($list !== []) {
                    $out[$key] = $list;
                }

                continue;
            }
            if (is_string($path) && is_file($path)) {
                $out[$key] = $path;
            }
        }

        return $out;
    }

    public function gridImage(OfferComparison $comparison, string $file)
    {
        $file = basename($file);
        if (! preg_match('/^[a-f0-9]{16}\.(?:jpg|jpeg|png|gif|webp)$/i', $file)) {
            abort(404);
        }
        $path = storage_path('app/offer-comparisons/'.$comparison->id.'/grid/'.$file);
        if (! is_file($path)) {
            abort(404);
        }

        return response()->file($path, ['Content-Type' => mime_content_type($path) ?: 'application/octet-stream']);
    }

    public function activities(OfferComparison $comparison, OfferComparisonActivityLogger $logger)
    {
        $comparison->loadMissing(['tender:id,name', 'project:id,name']);
        abort_unless($this->canViewPreparationLog($comparison), 403);
        $entries = $logger->timeline($comparison);
        $logReady = $logger->ready();

        return view('offer-comparison.log', compact('comparison', 'entries', 'logReady'));
    }

    public function show(
        Request $request,
        OfferComparison $comparison,
        OfferComparisonDiffPresenter $diffPresenter,
        OfferComparisonComposer $composer
    ) {
        $this->ensureTables();
        $predmerOnly = TenderTeamAccess::isDocumentationRestrictedUser($request->user())
            && ! $this->teamMemberSeesOffers($request, $comparison);
        if ($predmerOnly) {
            $this->authorizeTechnicalOnlyComparison($request, $comparison);
        }

        $gridFragment = $request->boolean('grid_fragment');
        // Render the initial sheet in the server response; a deferred shell can leave the grid blank.
        $deferGrid = false;
        $blobStore = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class);
        if (! $gridFragment) {
            $blobStore->hydrateAll($comparison);
        }

        // Sheet switch AJAX: trust sheets[] from the URL — skip GROUP BY catalog.
        if ($gridFragment && $request->input('prikaz') === '1') {
            $pick = $this->gridPickFromRequestKeys($request, $comparison);
            $sheetFilterOptions = $pick['sheets'];
            $firstSheet = $sheetFilterOptions[0] ?? null;
        } else {
            // One catalog per request — gridPick used to rebuild the same GROUP BY.
            $sheetCatalog = $this->sheetCatalog($comparison);
            $sheetFilterOptions = array_values(array_filter(
                $sheetCatalog,
                fn (array $row) => $this->sheetStaysInObradaGrid($comparison, $row)
            ));
            $firstSheet = $sheetFilterOptions[0] ?? null;
            if ($request->input('prikaz') === 'sve' && $firstSheet) {
                return redirect()->route('offer-comparison.show', [
                    'comparison' => $comparison,
                    'prikaz' => '1',
                    'sheets' => [$firstSheet['key']],
                ]);
            }
            $pick = $request->input('prikaz') === '1'
                ? $this->gridPick($request, $comparison, $sheetFilterOptions)
                : ['sheets' => [], 'bid_ids' => []];
            if ($pick['sheets'] === [] && $firstSheet) {
                $pick['sheets'] = [[
                    'file' => $firstSheet['file'],
                    'sheet' => $firstSheet['sheet'],
                    'rows' => $firstSheet['rows'],
                ]];
            }
        }

        $pickIsRecap = $this->pickIncludesRecapSheet($comparison, $pick);
        $includeRecapSheets = $pickIsRecap || $request->boolean('include_recap');
        if ($gridFragment) {
            $blobStore->hydrateForPick($comparison, $pick, keepSiblingSheets: $includeRecapSheets);
        }

        if (! $deferGrid) {
            // Nikad ne re-parsira Excel u HTTP requestu — teški posao ide u pozadinskoj obradi.
            app(OfferComparisonRunner::class)->refreshSharedFormulas($comparison, allowHeavy: false);
            // Vrati pozicije u obradu: JM+količina iz Excel ćelija → line (pečat / ručna / Excel ponuda).
            // Samo na prvom chunk-u sheeta — ne na svakom scroll append-u (inače zakuca velike sheetove).
            if (($pick['sheets'] ?? []) !== [] && ! $request->boolean('rows_append')) {
                $this->backfillObradaPositionsFromGrid(
                    $comparison,
                    $this->linesQueryForPick($comparison, $pick)->orderBy('sort_order')->orderBy('id')->get()
                );
            }
        }

        $with = [
            'tender:id,name,tep0_marza_percent',
            'bids.partner:id,naziv',
            'bids.listaPonuda.poslovniPartner:id,naziv',
        ];
        // Sheet switch (AJAX) only needs bids for the grid — skip sidebar relations.
        if (! $gridFragment) {
            $with[] = 'bids.listaPonuda.grupaRadova:id,sifra,naziv';
            $with[] = 'bids.listaPonuda.grupeRadova:id,sifra,naziv';
            $with[] = 'user:id,name';
            $with[] = 'project:id,name';
            $with[] = 'sheetStatuses.readyByUser:id,name';
        }
        if (Schema::hasColumn('offer_comparison_bids', 'worked_by')) {
            $with[] = 'bids.workedByUser:id,name';
        }
        if (! $gridFragment && Schema::hasColumn('offer_comparison_sheet_statuses', 'worked_by')) {
            $with[] = 'sheetStatuses.workedByUser:id,name';
        }
        $comparison->load($with);
        $rowsAppend = $request->boolean('rows_append');
        $gridRowsOffset = max(0, (int) $request->input('rows_offset', 0));
        $gridRowsAll = $request->boolean('rows_all');

        $linesTotal = $pick['sheets'] === [] ? 0 : $this->countLinesForPick($comparison, $pick);
        $excelRowsTotal = $deferGrid ? 0 : $this->excelCopyRowCountForPick($comparison, $pick);
        // Excel-copy HTML page ide po Excel redovima; linije nisu 1:1 sa tim indeksom.
        // Ranije max(lines, excel) + isti offset na oba → posle ~50 redova pogrešan excel_row ↔ pozicija.
        $gridRowsTotal = $excelRowsTotal > 0 ? $excelRowsTotal : $linesTotal;
        // Excel visual copy: page much earlier — full HTML for ~800 styled rows freezes the browser.
        $fullLoadMax = $excelRowsTotal > 0
            ? self::GRID_FULL_LOAD_MAX_EXCEL_COPY
            : self::GRID_FULL_LOAD_MAX;

        // Whole sheet only when small enough; else first page + scroll.
        // AJAX sheet open (grid_fragment) always pages above PAGE_SIZE — loading 800+ rows
        // in one JSON response routinely takes 1–3 minutes (HTML + Excel copy).
        if ($deferGrid) {
            $gridRowsOffset = 0;
            $gridRowsLimit = self::GRID_PAGE_SIZE;
            $gridHasMore = $gridRowsTotal > $gridRowsLimit;
        } elseif ($gridFragment && ! $rowsAppend && ! $gridRowsAll) {
            $gridRowsOffset = 0;
            if ($gridRowsTotal > 0 && $gridRowsTotal <= self::GRID_PAGE_SIZE) {
                $gridRowsLimit = 0;
                $gridHasMore = false;
            } else {
                $gridRowsLimit = self::GRID_PAGE_SIZE;
                $gridHasMore = $gridRowsTotal > $gridRowsLimit;
            }
        } elseif ($gridRowsAll || ($gridRowsTotal <= $fullLoadMax && ! $rowsAppend)) {
            $gridRowsOffset = 0;
            $gridRowsLimit = 0;
            $gridHasMore = false;
        } else {
            $gridRowsLimit = (int) $request->input('rows_limit', self::GRID_PAGE_SIZE);
            if ($gridRowsLimit < 1) {
                $gridRowsLimit = self::GRID_PAGE_SIZE;
            }
            $gridRowsLimit = min(500, $gridRowsLimit);
            $gridHasMore = ($gridRowsOffset + $gridRowsLimit) < $gridRowsTotal;
        }

        if ($deferGrid) {
            // Shell: samo izabrane cene za sidebar ukupno — bez walk-a svih linija / Excel blobova.
            $selectedLines = $pick['sheets'] === []
                ? collect()
                : $this->linesQueryForPick($comparison, $pick)
                    ->with('values')
                    ->where(function ($q) {
                        $q->whereNotNull('selected_bid_id')
                            ->orWhereNotNull('selected_rad_bid_id')
                            ->orWhereNotNull('selected_materijal_bid_id');
                    })
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();
            $comparison->setRelation('lines', $selectedLines);
            $selectedComposed = $composer->compose($comparison);
            $selectedCount = (int) ($selectedComposed['selected_count'] ?? $selectedLines->count());
            $fillStatsEarly = [
                'total' => $linesTotal,
                'filled' => $selectedCount,
                'percent' => $linesTotal > 0 ? (int) round(100 * $selectedCount / $linesTotal) : 0,
                'popunjeno' => [],
                'bid_counts' => [],
            ];
            $selectedValueEarly = $this->selectedValueBreakdown($selectedComposed, $comparison);
            $comparison->setRelation('lines', collect());
            $diff = [
                'rows' => [],
                'counts' => [
                    'total' => $linesTotal,
                    'matched' => $selectedCount,
                ],
                'missing_materijal_count' => 0,
                'formula_errors' => [],
            ];
            $formulaErrors = [];
            $composed = is_array($selectedComposed)
                ? $selectedComposed
                : ['lines' => [], 'total' => 0, 'selected_count' => 0];
        } else {
            // Fill stats over the whole pick (no bid values) — page lines load separately.
            // Skip on AJAX fragment: only need selected totals + visible page.
            if (! $gridFragment && $pick['sheets'] !== []) {
                $statsLines = $this->linesQueryForPick($comparison, $pick)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get([
                        'id',
                        'offer_comparison_id',
                        'in_predmer',
                        'source_file',
                        'source_sheet',
                        'jm',
                        'predmer_kolicina',
                        'selected_bid_id',
                        'selected_rad_bid_id',
                        'selected_materijal_bid_id',
                    ]);
                $comparison->setRelation('lines', $statsLines);
            } else {
                $comparison->setRelation('lines', collect());
            }
            $fillStatsEarly = $gridFragment ? null : $this->fillStats($comparison);

            // Selected totals: only lines with a chosen price (usually much smaller than the sheet).
            $selectedLines = $pick['sheets'] === []
                ? collect()
                : $this->linesQueryForPick($comparison, $pick)
                    ->with('values')
                    ->where(function ($q) {
                        $q->whereNotNull('selected_bid_id')
                            ->orWhereNotNull('selected_rad_bid_id')
                            ->orWhereNotNull('selected_materijal_bid_id');
                    })
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();
            $comparison->setRelation('lines', $selectedLines);
            $selectedComposed = $composer->compose($comparison);
            $selectedValueEarly = $gridFragment ? null : $this->selectedValueBreakdown($selectedComposed, $comparison);

            // Visible page for Diff / Blade.
            // Excel-copy: HTML page po Excel indeksu; linije po excel_row tog page-a (ne isti offset na sort_order).
            $pageLines = $pick['sheets'] === []
                ? collect()
                : ($excelRowsTotal > 0
                    ? $this->linesForExcelCopyPage(
                        $comparison,
                        $pick,
                        $gridRowsOffset,
                        $gridRowsLimit > 0 ? $gridRowsLimit : null
                    )
                    : $this->linesForPick(
                        $comparison,
                        $pick,
                        $gridRowsOffset,
                        $gridRowsLimit > 0 ? $gridRowsLimit : null
                    ));
            $comparison->setRelation('lines', $pageLines);

            // Drop other files' Excel blobs from in-memory meta before Diff/Blade work.
            // Sibling sheets of the same file stay only when recap / cross-sheet paint is needed.
            $this->slimMetaForSheetPick($comparison, $pick, keepSiblingSheets: $includeRecapSheets);
            // Cell history stays in DB; grid only needs current text + has_history flag.
            $this->stripCellNoteHistoriesInMeta($comparison);

            $diff = $diffPresenter->present($comparison);
            $formulaErrors = is_array($diff['formula_errors'] ?? null) ? $diff['formula_errors'] : [];
            $composed = $composer->compose($comparison);
            // Prefer full-sheet selected totals on the main show; page compose stays for the grid.
            if (is_array($selectedComposed) && isset($selectedComposed['total'])) {
                $composed['total'] = $selectedComposed['total'];
                $composed['selected_count'] = $selectedComposed['selected_count'] ?? ($fillStatsEarly['filled'] ?? 0);
            }
        }
        $canEditObrada = $this->canEditObrada($comparison);
        $comparison->loadMissing('tender');
        $marginDefined = $this->marginIsDefined($comparison);
        $marginPercent = $this->marginPercent($comparison);
        $priceFormat = OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
        if (! $gridFragment && Schema::hasTable('offer_comparison_izlazna_drafts')) {
            $comparison->load(['izlaznaDrafts' => fn ($q) => $q->forList()]);
        }
        $izlaznaLocked = $comparison->izlaznaPublished();
        $canAdjustSelectedFi = $canEditObrada && ! $izlaznaLocked && $this->canAdjustSelectedPredmerFi();
        $cellNotes = $deferGrid ? [] : $this->cellNotes($comparison);
        // Fragment: meta only (no activity table scan on every sheet change).
        $stampedBidIds = array_fill_keys($this->stampedBidIds($comparison, metaOnly: $gridFragment || $deferGrid), true);
        $hidePredmerPrices = $this->hidePredmerPrices($comparison);
        $showPositionTracking = $canEditObrada;
        if ($predmerOnly) {
            $canEditObrada = false;
            $canAdjustSelectedFi = false;
            $showPositionTracking = false;
            $hidePredmerPrices = true;
            $comparison->setRelation('bids', collect());
        }
        $sheetFilterSelected = count($pick['sheets']) === 1
            ? $this->packSheet($pick['sheets'][0]['file'], $pick['sheets'][0]['sheet'])
            : '';

        if ($gridFragment) {
            $html = view('offer-comparison.partials.grid-content', compact(
                'comparison',
                'diff',
                'composed',
                'canEditObrada',
                'canAdjustSelectedFi',
                'cellNotes',
                'hidePredmerPrices',
                'predmerOnly',
                'izlaznaLocked',
                'marginDefined',
                'marginPercent',
                'priceFormat',
                'sheetFilterOptions',
                'sheetFilterSelected',
                'showPositionTracking',
                'stampedBidIds',
                'includeRecapSheets',
                'gridRowsOffset',
                'gridRowsLimit',
                'gridRowsTotal',
                'gridHasMore',
                'fullLoadMax'
            ))->render();

            return response()->json([
                'html' => $html,
                'sheet' => $sheetFilterSelected,
                'include_recap' => $includeRecapSheets,
                'rows_append' => $rowsAppend,
                'rows_offset' => $gridRowsOffset,
                'rows_limit' => $gridRowsLimit > 0 ? $gridRowsLimit : $gridRowsTotal,
                'rows_total' => $gridRowsTotal,
                'has_more' => $gridHasMore,
                'next_offset' => $gridHasMore ? $gridRowsOffset + $gridRowsLimit : null,
                'counts' => $diff['counts'] ?? [],
                'missing_materijal_count' => (int) ($diff['missing_materijal_count'] ?? 0),
                'line_count' => $linesTotal,
                'selected_count' => (int) ($selectedComposed['selected_count'] ?? 0),
                'total' => $predmerOnly
                    ? '—'
                    : OfferPriceFormat::format($selectedComposed['total'] ?? ($composed['total'] ?? 0), $priceFormat),
            ]);
        }

        $gridAll = false;
        $gridPreview = false;
        $lineTotal = (int) ($comparison->meta['line_total'] ?? 0);
        if ($lineTotal <= 0) {
            $lineTotal = (int) $comparison->lines()->count();
        }
        $izlaznaDrafts = $comparison->izlaznaDrafts;
        $availableSheets = $comparison->meta['available_sheets'] ?? ['predmer' => [], 'bids' => []];
        $sheetStatusMap = [];
        foreach ($comparison->sheetStatuses as $st) {
            $sheetStatusMap[OfferComparisonSheetStatus::lookupKey($st->source_key, $st->sheet_name)] = $st;
        }

        $predmerLines = $comparison->lines
            ->where('in_predmer', true)
            ->values();
        $tipOptions = ListaPonuda::tipAngazovanjaOptions();
        $canViewLog = $this->canViewPreparationLog($comparison);
        // Partners are only needed in the manual-bid modal — load empty here; JS fills on open.
        $partners = collect();
        $fillStats = $fillStatsEarly ?? $this->fillStats($comparison);
        // Dokumenti sa liste upita koji još nisu u ovoj obradi (npr. tek okačen Excel).
        $availableListaDocs = ($canEditObrada && ! $izlaznaLocked)
            ? $this->listaDocsNotYetInComparison($comparison)
            : collect();
        $aiDocComments = [
            'analiza_id' => null,
            'status' => 'missing',
            'project' => [],
            'by_bid' => [],
            'by_file' => [],
            'analyzed_files' => [],
        ];
        $bidTeamComments = [];
        $selectedValue = $selectedValueEarly ?? $this->selectedValueBreakdown($composed, $comparison);
        $sheetWorkerLabels = $this->sheetWorkerLabels($comparison);
        $sheetComments = $this->sheetComments($comparison);
        $viewPrefs = $this->viewPrefsForCurrentUser($comparison);
        $wholeGrid = $lineTotal > 0 && $comparison->lines->count() === $lineTotal;
        // When viewing one sheet, wholeGrid is false — skip per-line coverage walk.
        $izlaznaZipReady = $wholeGrid
            && $comparison->lines->isNotEmpty()
            && $comparison->lines->every(fn ($line) => $comparison->lineIsFullyCovered($line));
        $canDownloadIzlaznaAnytime = $this->canDownloadIzlaznaAnytime($comparison);
        $gridPickLabel = $this->gridPickLabel($pick, $comparison);
        $gridPreviewCount = $comparison->lines->count();
        // Postavke kolona: na shell-u samo aktivni sheet (headeri), inače svi — bez punih Excel redova.
        $valueColumnSheets = $this->valueColumnSheets(
            $comparison,
            $deferGrid ? ($pick['sheets'] ?? null) : null
        );
        $priceColumnPicker = $this->priceColumnPicker(
            $comparison,
            $deferGrid ? ($pick['sheets'] ?? null) : null
        );
        $hasSavedReadySheetRecap = is_array($comparison->meta['ready_sheet_recap'] ?? null);
        $readySheetRecap = $hasSavedReadySheetRecap
            ? $comparison->meta['ready_sheet_recap']
            : [];
        $readySheetRecapCalculatedAt = $comparison->meta['list_fi_recap_calculated_at'] ?? null;
        $hasReadySheets = $comparison->sheetStatuses->contains(
            fn ($status) => (string) $status->source_key === OfferComparisonSheetStatus::predmerKey()
                && $status->is_ready
        );
        $pecatIstorija = $this->pecatHistoryForView($comparison, metaOnly: true);

        return view('offer-comparison.show-legacy', compact(
            'comparison',
            'diff',
            'composed',
            'izlaznaDrafts',
            'availableSheets',
            'sheetStatusMap',
            'partners',
            'predmerLines',
            'tipOptions',
            'canEditObrada',
            'canAdjustSelectedFi',
            'canViewLog',
            'includeRecapSheets',
            'gridRowsOffset',
            'gridRowsLimit',
            'gridRowsTotal',
            'gridHasMore',
            'fullLoadMax',
            'marginDefined',
            'marginPercent',
            'priceFormat',
            'izlaznaLocked',
            'fillStats',
            'availableListaDocs',
            'aiDocComments',
            'bidTeamComments',
            'selectedValue',
            'sheetWorkerLabels',
            'sheetComments',
            'cellNotes',
            'viewPrefs',
            'izlaznaZipReady',
            'canDownloadIzlaznaAnytime',
            'gridPickLabel',
            'gridPreview',
            'gridAll',
            'gridPreviewCount',
            'lineTotal',
            'valueColumnSheets',
            'priceColumnPicker',
            'sheetFilterOptions',
            'sheetFilterSelected',
            'readySheetRecap',
            'hasSavedReadySheetRecap',
            'readySheetRecapCalculatedAt',
            'hasReadySheets',
            'stampedBidIds',
            'pecatIstorija',
            'hidePredmerPrices',
            'predmerOnly',
            'formulaErrors',
            'showPositionTracking',
            'deferGrid'
        ));
    }

    public function saveValueColumns(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        abort_unless($this->canEditObrada($comparison) && ! $comparison->izlaznaPublished(), 403);

        $data = $request->validate([
            'price_headers' => 'nullable|array|max:120',
            'price_headers.*' => 'string|max:200',
            'recap' => 'nullable|array|max:80',
            'recap.*.key' => 'required|string|max:500',
            'recap.*.indexes' => 'nullable|array|max:80',
            'recap.*.indexes.*' => 'integer|min:0|max:80',
            'formula_opis' => 'nullable|string|max:200',
            'formula_jedinicna' => 'nullable|string|max:200',
            'formula_jedinicna_rad' => 'nullable|string|max:200',
            'formula_jedinicna_materijal' => 'nullable|string|max:200',
            'dual_jc_mode' => 'nullable|string|in:split,merge',
            'formula_kolicina' => 'nullable|string|max:200',
            'formula_ukupno' => 'nullable|string|max:200',
            'sheet_cols' => 'nullable|array|max:120',
            'sheet_cols.*.key' => 'required|string|max:500',
            'sheet_cols.*.jm' => 'nullable|string|max:8',
            'sheet_cols.*.kolicina' => 'nullable|string|max:8',
            'sheet_cols.*.ukupno' => 'nullable|string|max:8',
            'sheet_cols.*.cena' => 'nullable|string|max:8',
            'sheet_cols.*.cena_rad' => 'nullable|string|max:8',
            'sheet_cols.*.cena_materijal' => 'nullable|string|max:8',
        ]);
        $opisBefore = $this->scalarHeaderLabel((string) (($comparison->meta['price_formula']['opis'] ?? '') ?: ''));

        $grids = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class)->excelGridsOnly($comparison);
        $savedValueColumns = is_array($comparison->meta['value_columns'] ?? null) ? $comparison->meta['value_columns'] : [];
        $selectedNorms = [];
        foreach ($data['price_headers'] ?? [] as $label) {
            $norm = $this->normalizeHeaderLabel($this->scalarHeaderLabel($label));
            if ($norm !== '') {
                $selectedNorms[$norm] = true;
            }
        }
        $recapPicks = [];
        foreach ($data['recap'] ?? [] as $row) {
            $key = (string) ($row['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $indexes = [];
            foreach ($row['indexes'] ?? [] as $index) {
                $indexes[] = (int) $index;
            }
            $recapPicks[$key] = array_values(array_unique($indexes));
        }
        $sheetExplicit = [];
        foreach ($data['sheet_cols'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sheetKey = (string) ($row['key'] ?? '');
            if ($sheetKey === '') {
                continue;
            }
            foreach (['jm', 'kolicina', 'ukupno', 'cena', 'cena_rad', 'cena_materijal'] as $field) {
                $raw = trim((string) ($row[$field] ?? ''));
                if ($raw !== '' && ctype_digit($raw)) {
                    $sheetExplicit[$sheetKey][$field] = (int) $raw;
                }
            }
        }

        $stored = [];
        foreach ($savedValueColumns as $savedKey => $savedColumns) {
            if (! is_array($savedColumns)) {
                continue;
            }
            [$savedFile, $savedSheet] = \App\Models\OfferComparisonSheetBlob::unpackKey((string) $savedKey);
            if ($savedSheet === '' && str_contains((string) $savedKey, "\t")) {
                [$savedFile, $savedSheet] = array_pad(explode("\t", (string) $savedKey, 2), 2, '');
                $savedFile = rawurldecode($savedFile);
                $savedSheet = rawurldecode($savedSheet);
            }
            if ($this->isRecapColumnSheet($comparison, $savedFile, $savedSheet)) {
                $stored[(string) $savedKey] = $savedColumns;
            }
        }
        $labels = [];
        foreach ($grids as $key => $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $headers = array_values(is_array($grid['headers'] ?? null) ? $grid['headers'] : []);
            if ($headers === []) {
                continue;
            }
            $sheetName = (string) ($grid['sheet'] ?? '');
            $fileName = (string) ($grid['file'] ?? '');
            $isRecap = $this->isRecapColumnSheet($comparison, $fileName, $sheetName);
            if ($isRecap) {
                if (array_key_exists((string) $key, $recapPicks)) {
                    $cenaIndexes = array_values(array_filter(
                        $recapPicks[(string) $key],
                        static fn (int $index): bool => $index >= 0 && $index < count($headers)
                    ));
                    $savedChoice = is_array($savedValueColumns[(string) $key] ?? null)
                        ? $savedValueColumns[(string) $key]
                        : [];
                    $stored[(string) $key] = array_replace($savedChoice, [
                        'cena' => $cenaIndexes[0] ?? null,
                        'cena_indexes' => $cenaIndexes,
                    ]);
                }

                continue;
            }
            $cenaIndexes = [];
            foreach ($headers as $index => $headerLabel) {
                $headerText = $this->scalarHeaderLabel($headerLabel);
                $norm = $this->normalizeHeaderLabel($headerText);
                if ($norm !== '' && isset($selectedNorms[$norm])) {
                    $cenaIndexes[] = (int) $index;
                }
            }
            $cenaIndexes = array_values(array_unique($cenaIndexes));
            $formulaOpis = $this->headerIndexByLabel($headers, (string) ($data['formula_opis'] ?? ''));
            $formulaJc = $this->headerIndexByLabel($headers, (string) ($data['formula_jedinicna'] ?? ''));
            $formulaJcRad = $this->headerIndexByLabel($headers, (string) ($data['formula_jedinicna_rad'] ?? ''));
            $formulaJcMat = $this->headerIndexByLabel($headers, (string) ($data['formula_jedinicna_materijal'] ?? ''));
            $formulaKol = $this->headerIndexByLabel($headers, (string) ($data['formula_kolicina'] ?? ''));
            $formulaUk = $this->headerIndexByLabel($headers, (string) ($data['formula_ukupno'] ?? ''));
            $dualModeForSheet = trim((string) ($data['dual_jc_mode'] ?? '')) === 'split' ? 'split' : 'merge';
            $picked = is_array($sheetExplicit[(string) $key] ?? null) ? $sheetExplicit[(string) $key] : [];
            $jmGuess = $this->guessHeaderIndex($headers, 'jm');
            $cenaGuess = $this->guessHeaderIndex($headers, 'cena');
            $cenaRadGuess = $formulaJcRad ?? $this->guessHeaderIndex($headers, 'cena_rad');
            $cenaMatGuess = $formulaJcMat ?? $this->guessHeaderIndex($headers, 'cena_materijal');
            $cenaResolved = $picked['cena'] ?? $formulaJc ?? ($cenaIndexes[0] ?? $cenaGuess);
            // Nikad ne tretiraj JM kao kolonu jedinične cene.
            if ($cenaResolved !== null && $jmGuess !== null && (int) $cenaResolved === (int) $jmGuess) {
                $cenaResolved = $cenaGuess !== null && (int) $cenaGuess !== (int) $jmGuess
                    ? $cenaGuess
                    : null;
            }
            $cenaIndexes = array_values(array_filter(
                $cenaIndexes,
                static fn ($idx) => $jmGuess === null || (int) $idx !== (int) $jmGuess
            ));
            foreach ([$cenaRadGuess, $cenaMatGuess, $cenaResolved] as $priceIdx) {
                if ($priceIdx !== null && ($jmGuess === null || (int) $priceIdx !== (int) $jmGuess)) {
                    $cenaIndexes[] = (int) $priceIdx;
                }
            }
            $cenaIndexes = array_values(array_unique($cenaIndexes));
            $stored[(string) $key] = [
                'opis' => $formulaOpis ?? $this->guessHeaderIndex($headers, 'opis'),
                'jm' => $picked['jm'] ?? $jmGuess,
                'kolicina' => $picked['kolicina'] ?? $formulaKol ?? $this->guessHeaderIndex($headers, 'kolicina'),
                'cena' => $cenaResolved,
                'cena_rad' => $picked['cena_rad'] ?? $cenaRadGuess,
                'cena_materijal' => $picked['cena_materijal'] ?? $cenaMatGuess,
                'cena_indexes' => $cenaIndexes,
                'ukupno' => $picked['ukupno'] ?? $formulaUk ?? $this->guessHeaderIndex($headers, 'ukupno'),
                'explicit' => array_keys($picked),
            ];
            $file = trim((string) ($grid['file'] ?? ''));
            $labels[] = ($file !== '' ? $file.' · ' : '').($sheetName !== '' ? $sheetName : 'sheet');
        }

        $meta = $comparison->meta ?? [];
        $meta['value_columns'] = $stored;
        $meta['price_column_headers'] = array_values(array_unique(array_filter(array_map(
            fn ($label) => $this->scalarHeaderLabel($label),
            $data['price_headers'] ?? []
        ), static fn ($label) => $label !== '')));
        // Standard: jedna JC kolona (merge). Split samo kad korisnik eksplicitno izabere.
        // Mapiranja JC rad / JC materijal se uvek čuvaju (Postavke), da bi se znalo koja je
        // „Jedinična cena rada i materijala” a koja je samo materijal — i u merge režimu.
        $dualMode = trim((string) ($data['dual_jc_mode'] ?? '')) === 'split' ? 'split' : 'merge';
        $meta['price_formula'] = [
            'opis' => $this->scalarHeaderLabel((string) ($data['formula_opis'] ?? '')),
            'jedinicna' => $this->scalarHeaderLabel((string) ($data['formula_jedinicna'] ?? '')),
            'jedinicna_rad' => $this->scalarHeaderLabel((string) ($data['formula_jedinicna_rad'] ?? '')),
            'jedinicna_materijal' => $this->scalarHeaderLabel((string) ($data['formula_jedinicna_materijal'] ?? '')),
            'dual_jc_mode' => $dualMode,
            'kolicina' => $this->scalarHeaderLabel((string) ($data['formula_kolicina'] ?? '')),
            'ukupno' => $this->scalarHeaderLabel((string) ($data['formula_ukupno'] ?? '')),
        ];
        $comparison->update(['meta' => $meta]);
        $this->logPrep($comparison, 'kolone_vrednosti', implode(', ', array_slice($labels, 0, 8)));

        $opisAfter = (string) ($meta['price_formula']['opis'] ?? '');
        $rematched = false;
        if ($opisAfter !== '' && $opisAfter !== $opisBefore) {
            try {
                app(\App\Services\OfferComparison\OfferComparisonRunner::class)
                    ->run($comparison->fresh(), [], true);
                $rematched = true;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $message = 'Sačuvane kolone predmera (opis, cena). Na cenu ide procenat iz polja FI.';
        if ($opisAfter !== '' && $opisAfter !== $opisBefore) {
            $message = $rematched
                ? 'Sačuvana kolona opisa i ponovo uparene pozicije predmera i ponuda.'
                : 'Sačuvana kolona opisa. Za novo uparivanje ponovo primeni sheet-ove ili pokreni poređenje.';
        }
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message.($rematched ? ' Osveži stranicu da vidiš novo uparivanje.' : ' Osveži stranicu da vidiš izmene na gridu.'),
                'value_columns' => $stored,
                'price_column_headers' => $meta['price_column_headers'],
                'opis_rematched' => $rematched,
                // Ne forsiraj reload — korisnik osvežava kad želi da vidi grid.
                'reload' => false,
            ]);
        }

        return back()->with('success', $message);
    }

    public function savePriceFormat(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        if (! $this->canEditObrada($comparison) || $comparison->izlaznaPublished()) {
            return back()->with('error', 'Format cene se ne menja na ovoj obradi.');
        }

        $data = $request->validate([
            'price_format' => 'required|string|max:32',
        ]);
        $format = OfferPriceFormat::normalize($data['price_format']);
        $meta = $comparison->meta ?? [];
        $meta['price_format'] = $format;
        $comparison->update(['meta' => $meta]);

        return back()->with('success', 'Format cene posle FI: '.OfferPriceFormat::option($format)['label']);
    }

    public function saveViewPrefs(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        abort_unless(Auth::id(), 403);
        if (! Schema::hasTable('offer_comparison_view_prefs')) {
            return response()->json(['message' => 'Tabela prikaza nije migrirana.'], 503);
        }

        $data = $request->validate([
            'hidden_bid_ids' => 'nullable|array|max:50',
            'hidden_bid_ids.*' => 'integer',
            'hidden_files' => 'nullable|array|max:50',
            'hidden_files.*' => 'string|max:500',
            'hidden_bid_sheets' => 'nullable|array|max:500',
            'hidden_bid_sheets.*' => 'string|max:500',
            'sheet' => 'nullable|string|max:500',
            'bid' => 'nullable|string|max:32',
            'kind' => 'nullable|string|max:32',
        ]);

        $validBidIds = $comparison->bids()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $hiddenBids = array_values(array_unique(array_intersect(
            array_map('intval', $data['hidden_bid_ids'] ?? []),
            $validBidIds
        )));
        $kinds = ['all', 'unique_b', 'unique_a', 'opis', 'cena', 'qty', 'isporuka', 'fali_materijal', 'naknadni'];
        $kind = in_array($data['kind'] ?? 'all', $kinds, true) ? (string) $data['kind'] : 'all';
        $bid = (string) ($data['bid'] ?? '');
        if ($bid !== '' && ! in_array((int) $bid, $validBidIds, true)) {
            $bid = '';
        }

        OfferComparisonViewPref::query()->updateOrCreate(
            [
                'user_id' => (int) Auth::id(),
                'offer_comparison_id' => (int) $comparison->id,
            ],
            [
                'prefs' => [
                    'hidden_bid_ids' => $hiddenBids,
                    'hidden_files' => array_values($data['hidden_files'] ?? []),
                    'hidden_bid_sheets' => array_values(array_unique($data['hidden_bid_sheets'] ?? [])),
                    'sheet' => (string) ($data['sheet'] ?? ''),
                    'bid' => $bid,
                    'kind' => $kind,
                ],
            ]
        );

        return response()->json(['success' => true]);
    }

    /**
     * AJAX: dokumenti sa liste upita koji još nisu u ovoj obradi.
     */
    public function availableListaDocsJson(OfferComparison $comparison)
    {
        $this->ensureTables();
        $this->abortUnlessCanEditObrada($comparison);
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');

        $comparison->loadMissing('bids');
        $docs = $this->listaDocsNotYetInComparison($comparison);

        return response()->json([
            'docs' => $docs->values()->all(),
            'count' => $docs->count(),
            'add_url' => route('offer-comparison.add-bids', $comparison),
        ]);
    }

    public function addBidsFromLista(Request $request, OfferComparison $comparison, OfferComparisonRunner $runner)
    {
        $this->ensureTables();
        $this->abortUnlessCanEditObrada($comparison);
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');

        $data = $request->validate([
            'selected_dokument_ids' => 'required|array|min:1|max:15',
            'selected_dokument_ids.*' => 'integer|exists:ponuda_dokuments,id',
        ]);

        $existingFids = $comparison->bids()
            ->pluck('drive_file_id')
            ->map(fn ($id) => trim((string) $id))
            ->filter()
            ->flip()
            ->all();

        $ids = array_values(array_unique(array_map('intval', $data['selected_dokument_ids'])));
        $docs = PonudaDokument::query()
            ->with([
                'ponuda.poslovniPartner:id,naziv',
                'ponuda:id,poslovni_partner_id,poslovni_partner_name,naziv_ponudjaca,materijal,radimaterijal',
            ])
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn ($d) => array_search((int) $d->id, $ids, true))
            ->values();

        $maxOrder = (int) $comparison->bids()->max('sort_order');
        $created = 0;
        $skippedPdf = 0;
        $addedLabels = [];
        foreach ($docs as $doc) {
            if ($this->looksLikePdf((string) ($doc->filename ?: ''))) {
                $skippedPdf++;
                continue;
            }
            $fid = trim((string) ($doc->google_file_id ?: $doc->path ?: ''));
            $lista = $doc->ponuda;
            // Isti Drive fajl ne ulazi dvaput; novi dokument na istoj stavci liste sme.
            if ($fid === '' || isset($existingFids[$fid])) {
                continue;
            }
            $partnerName = $lista?->poslovniPartner?->naziv
                ?: ($lista?->poslovni_partner_name ?: $lista?->naziv_ponudjaca ?: 'Ponuda');
            $maxOrder++;
            OfferComparisonBid::create([
                'offer_comparison_id' => $comparison->id,
                'poslovni_partner_id' => $lista?->poslovni_partner_id,
                'lista_ponuda_id' => $lista?->id,
                'label' => $partnerName,
                'tip_angazovanja' => $lista ? $lista->tipAngazovanja() : null,
                'drive_file_id' => $fid,
                'file_url' => 'https://drive.google.com/file/d/'.$fid.'/view',
                'file_name' => $doc->filename ?: null,
                'sort_order' => $maxOrder,
            ]);
            $existingFids[$fid] = true;
            $created++;
            $addedLabels[] = $partnerName.($doc->filename ? ' · '.$doc->filename : '');
        }

        if ($created === 0) {
            return back()->with('error', $skippedPdf > 0
                ? 'PDF ponuda se ne unosi u poređenje.'
                : 'Izabrani dokumenti su već u ovoj obradi.');
        }

        $this->logPrep($comparison, 'ponuda_dodata', implode(', ', $addedLabels), [
            'broj' => $created,
        ]);

        try {
            $runner->run($comparison->fresh(['bids']), [], true);

            return back()->with('success', 'Dodato ponuda: '.$created.'. Izabrane cene su zadržane.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Ponuda je dodata, ali poređenje nije izračunato: '.$e->getMessage());
        }
    }

    public function updateBidComment(Request $request, OfferComparison $comparison, OfferComparisonBid $bid)
    {
        $this->ensureTables();
        $this->abortUnlessCanEditObrada($comparison);
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');
        abort_unless((int) $bid->offer_comparison_id === (int) $comparison->id, 404);
        abort_unless(Schema::hasColumn('offer_comparison_bids', 'comment'), 503, 'Kolona comment nije kreirana — pokreni migracije.');

        $data = $request->validate([
            'comment' => 'nullable|string|max:5000',
        ]);

        $bid->update(['comment' => $data['comment'] ?? null]);
        $this->logPrep($comparison, 'komentar_ponude', $data['comment'] ?? null, [
            'ponuda' => $bid->displayLabel(),
        ]);

        return back()->with('success', 'Komentar dokumenta je sačuvan.');
    }

    public function storeSheetComment(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        $this->abortUnlessCanEditObrada($comparison);
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');

        $data = $request->validate([
            'file_name' => 'required|string|max:255',
            'sheet_name' => 'required|string|max:191',
            'comment' => 'required|string|max:2000',
        ]);

        $file = trim($data['file_name']);
        $sheet = trim($data['sheet_name']);
        $text = trim($data['comment']);
        abort_if($file === '' || $sheet === '' || $text === '', 422);
        abort_unless($this->predmerSheetExists($comparison, $file, $sheet), 422, 'Sheet nije deo tenderske dokumentacije.');

        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $key = $file.'||'.$sheet;
        $list = is_array($meta['sheet_comments'][$key] ?? null) ? $meta['sheet_comments'][$key] : [];
        $list[] = [
            'user_id' => (int) Auth::id(),
            'name' => (string) (Auth::user()?->name ?: 'Korisnik'),
            'text' => $text,
            'at' => now()->format('d.m.Y H:i'),
        ];
        $meta['sheet_comments'][$key] = $list;
        $comparison->update(['meta' => $meta]);
        $this->logPrep($comparison, 'sheet_komentar', $text, [
            'file' => $file,
            'sheet' => $sheet,
        ]);

        return back()->with('success', 'Komentar sheeta je sačuvan. Vidi ga ceo tenderski tim.');
    }

    public function toggleSheetMaterialOnly(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        $this->abortUnlessCanEditObrada($comparison);
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');

        $data = $request->validate([
            'file_name' => 'required|string|max:1000',
            'sheet_name' => 'required|string|max:191',
            'role' => 'nullable|in:materijal,opis,legenda,prilog,rekapitulacija',
        ]);
        $file = trim($data['file_name']);
        $sheet = trim($data['sheet_name']);
        abort_unless($this->predmerSheetExists($comparison, $file, $sheet), 422, 'Sheet nije deo tenderske dokumentacije.');

        $role = trim((string) ($data['role'] ?? ''));
        $rawMeta = $comparison->getRawOriginal('meta');
        $meta = is_array($rawMeta) ? $rawMeta : json_decode((string) $rawMeta, true);
        if (! is_array($meta)) {
            $meta = [];
        }
        $roles = is_array($meta['sheet_roles'] ?? null) ? $meta['sheet_roles'] : [];
        $key = $file.'||'.$sheet;
        if ($role === '') {
            unset($roles[$key]);
        } else {
            $roles[$key] = $role;
        }
        $meta['sheet_roles'] = $roles;
        $legacy = is_array($meta['material_only_sheets'] ?? null) ? $meta['material_only_sheets'] : [];
        unset($legacy[$key]);
        $meta['material_only_sheets'] = $legacy;
        $comparison->update(['meta' => $meta]);
        $label = $role === '' ? 'skinuta oznaka' : (OfferComparison::SHEET_ROLES[$role] ?? $role);
        $this->logPrep($comparison, 'sheet_oznaka', $label, [
            'file' => $file,
            'sheet' => $sheet,
            'role' => $role,
        ]);

        $redirect = back();
        if (in_array($role, OfferComparison::SHEET_ROLES_OUTSIDE_GRID, true)) {
            $redirect = redirect()->route('offer-comparison.show', [
                'comparison' => $comparison,
                'prikaz' => '1',
            ]);
        }

        return $redirect->with('sheet_oznaka_saved', true)->with('sheet_oznaka_file', $file)->with('success', $role === ''
            ? 'Oznaka sheeta je skinuta.'
            : 'Sheet je označen: '.$label.'.');
    }

    public function toggleFileGridRole(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        $this->abortUnlessCanEditObrada($comparison);
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');

        $data = $request->validate([
            'file_name' => 'required|string|max:1000',
            'role' => 'nullable|in:opis,prilog',
        ]);
        $file = trim($data['file_name']);
        abort_if($file === '', 422);
        abort_unless($this->predmerFileExists($comparison, $file), 422, 'Dokument nije deo tenderske dokumentacije.');

        $role = trim((string) ($data['role'] ?? ''));
        $rawMeta = $comparison->getRawOriginal('meta');
        $meta = is_array($rawMeta) ? $rawMeta : json_decode((string) $rawMeta, true);
        if (! is_array($meta)) {
            $meta = [];
        }
        $stored = is_array($meta['predmer_file_roles'] ?? null) ? $meta['predmer_file_roles'] : [];
        $byName = is_array($stored['by_name'] ?? null) ? $stored['by_name'] : [];
        if ($role === '') {
            unset($byName[$file]);
        } else {
            $byName[$file] = $role;
        }
        $stored['by_name'] = $byName;
        $meta['predmer_file_roles'] = $stored;
        $comparison->update(['meta' => $meta]);
        $label = $role === '' ? 'po sheetu' : ($role === 'opis' ? 'OPIS' : 'PRILOG');
        $this->logPrep($comparison, 'dokument_oznaka', $label, [
            'file' => $file,
            'role' => $role,
        ]);

        $redirect = $role === ''
            ? back()
            : redirect()->route('offer-comparison.show', [
                'comparison' => $comparison,
                'prikaz' => '1',
            ]);

        return $redirect->with('sheet_oznaka_saved', true)->with('sheet_oznaka_file', $file)->with('success', $role === ''
            ? 'Oznaka dokumenta je skinuta. Svaki sheet se bira zasebno.'
            : 'Ceo dokument je označen: '.$label.'. Ne ide u grid predmera ni predračuna.');
    }

    public function storeCellNote(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        if (TenderTeamAccess::isDocumentationRestrictedUser($request->user())) {
            return $this->storePredmerIzmenaNote($request, $comparison);
        }

        $this->abortUnlessCanEditObrada($comparison);
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');

        $data = $request->validate([
            'match_key' => 'required|string|max:191',
            // jc_rad / jc_mat moraju proći (underscore); inače alert „Format polja cell key…” iako je g:N već sačuvan.
            'cell_key' => ['required', 'string', 'regex:/^(g:\\d{1,4}|p:[a-z]{2,12}|b:\\d{1,10}:(c\\d{1,3}|[a-z][a-z0-9_]{1,15}))$/'],
            'text' => 'nullable|string|max:2000',
            'predmer_kind' => 'nullable|string|in:cena,ukupno,kolicina,jm,cena_rad,cena_materijal',
            'jc_role' => 'nullable|string|in:cena,cena_rad,cena_materijal',
        ]);

        $matchKey = trim($data['match_key']);
        $cellKey = $data['cell_key'];
        $text = trim((string) ($data['text'] ?? ''));
        $line = null;
        if (preg_match('/^line:(\d+)$/', $matchKey, $lineKeyMatch)) {
            $line = $comparison->lines()->whereKey((int) $lineKeyMatch[1])->first();
            if ($line) {
                $matchKey = (string) $line->match_key;
            }
        } else {
            $line = $comparison->lines()->where('match_key', $matchKey)->first();
        }
        abort_unless($line, 422, 'Pozicija nije deo ovog poređenja.');
        if (preg_match('/^b:(\d+):/', $cellKey, $bidMatch)) {
            abort_unless($comparison->bids()->whereKey((int) $bidMatch[1])->exists(), 422, 'Ponuda nije deo ovog poređenja.');
        }

        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $notes = is_array($meta['cell_notes'] ?? null) ? $meta['cell_notes'] : [];
        $rowNotes = is_array($notes[$matchKey] ?? null) ? $notes[$matchKey] : [];
        $existingNote = is_array($rowNotes[$cellKey] ?? null) ? $rowNotes[$cellKey] : null;
        $previous = is_array($existingNote) ? trim((string) ($existingNote['text'] ?? '')) : '';
        $savedNote = CellNoteHistory::apply(
            $existingNote,
            $text,
            (int) Auth::id(),
            (string) (Auth::user()?->name ?: 'Korisnik'),
            now()->format('d.m.Y H:i')
        );
        // Light meta only — bez hydrateAll, da se napomena sigurno upiše u bazu.
        $this->persistLightCellNote($comparison, $matchKey, $cellKey, $savedNote);
        $this->logPrep($comparison, $text === '' ? 'celija_obrisana' : 'celija_izmena', $text !== '' ? $text : $previous, [
            'file' => $line->source_file,
            'sheet' => $line->source_sheet,
            'sifra' => $line->sifra,
            'mesto' => $this->cellPlaceLabel($cellKey),
        ]);

        $requestedJcRole = (string) ($data['jc_role'] ?? '');
        $requestedKind = (string) ($data['predmer_kind'] ?? '');
        $detectedRole = $this->predmerJcRoleForCell($comparison, $line, $cellKey);
        // Zaglavlje rad/materijal ima prednost nad pogrešnim klijentskim kind=cena.
        if (in_array($detectedRole, ['cena_rad', 'cena_materijal'], true)) {
            $hintRole = $detectedRole;
        } elseif (in_array($requestedJcRole, ['cena_rad', 'cena_materijal'], true)) {
            $hintRole = $requestedJcRole;
        } elseif (in_array($requestedKind, ['cena_rad', 'cena_materijal'], true)) {
            $hintRole = $requestedKind;
        } elseif (in_array($requestedJcRole, ['cena', 'cena_rad', 'cena_materijal'], true)) {
            $hintRole = $requestedJcRole;
        } elseif (in_array($requestedKind, ['cena', 'cena_rad', 'cena_materijal'], true)) {
            $hintRole = $requestedKind;
        } else {
            $hintRole = $detectedRole;
        }
        // Brzi put: JC rad/materijal — napomena + poseban meta ključ za prikaz + blob.
        if (in_array($hintRole, ['cena_rad', 'cena_materijal'], true) && preg_match('/^g:(\d+)$/', $cellKey, $partMatch)) {
            $partIndex = (int) $partMatch[1];
            $entered = $text === '' ? null : (ManualCalcPrice::fromText($text) ?? LocalizedNumber::parse($text));
            $format = \App\Support\OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
            $display = $entered !== null ? \App\Support\OfferPriceFormat::format($entered, $format) : $text;
            $noteForStore = $savedNote;
            if ($display !== '' && is_array($savedNote)) {
                $noteForStore = array_merge($savedNote, ['text' => $display]);
            }
            $this->persistLightCellNote($comparison, $matchKey, $cellKey, $noteForStore);
            $this->persistPredmerPartIzmena($comparison, $line, $hintRole, $entered, $display);
            try {
                $this->persistPartPriceInSheetBlob($comparison, $line, $partIndex, $display, $entered);
            } catch (\Throwable $e) {
                report($e);
            }
            $saved = is_array($comparison->meta['cell_notes'][$matchKey][$cellKey] ?? null)
                ? $comparison->meta['cell_notes'][$matchKey][$cellKey]
                : $noteForStore;

            return response()->json([
                'ok' => true,
                'text' => $display !== '' ? $display : (is_array($saved) ? (string) ($saved['text'] ?? '') : ''),
                'name' => is_array($saved) ? (string) ($saved['name'] ?? '') : '',
                'at' => is_array($saved) ? (string) ($saved['at'] ?? '') : '',
                'has_history' => true,
                'formula_cells' => [],
                'calc_phases' => ['predmer' => true, 'excel_formulas' => false],
                'formula_pending' => false,
                'keep_original' => false,
                'predmer' => true,
                'predmer_entry' => true,
                'predmer_role' => $hintRole,
                'predmer_sum_combined' => false,
                'predmer_cena' => null,
                'predmer_ukupno' => null,
                'predmer_part_cena' => $entered,
                'display_text' => $display,
                'fi_label' => '',
                'composed' => ['cena' => null, 'ukupno' => null, 'margin_percent' => null],
            ]);
        }

        $jmKolRole = $this->jmOrQtyCellRole($comparison, $line, $cellKey);
        $rowNotes = is_array($comparison->meta['cell_notes'][$matchKey] ?? null)
            ? $comparison->meta['cell_notes'][$matchKey]
            : [];
        $mirroredNotes = [];
        $offerRecalc = [];
        // Bez uzajamnog kopiranja: izmena količine/JM važi samo za tu ćeliju (ponuda ili predmer).
        if ($jmKolRole !== null) {
            try {
                $this->applyJmOrQtyLineFields($comparison, $line, $jmKolRole, $text, $cellKey);
            } catch (\Throwable $e) {
                report($e);
            }
            $comparison->refresh();
            $notes = is_array($comparison->meta['cell_notes'] ?? null) ? $comparison->meta['cell_notes'] : [];
            $rowNotes = is_array($notes[$matchKey] ?? null) ? $notes[$matchKey] : [];
            // Ponuda: izmena količine → odmah JC × kol u ukupno te ponude.
            if ($jmKolRole === 'kolicina' && preg_match('/^b:(\d+):kol$/', $cellKey, $offerKolMatch)) {
                $offerBidId = (int) $offerKolMatch[1];
                $offerVal = OfferComparisonLineValue::query()
                    ->where('offer_comparison_line_id', $line->id)
                    ->where('offer_comparison_bid_id', $offerBidId)
                    ->first();
                if ($offerVal) {
                    $offerRecalc = [
                        'offer_recalc' => true,
                        'offer_bid_id' => $offerBidId,
                        'offer_kolicina' => $offerVal->kolicina !== null ? (float) $offerVal->kolicina : null,
                        'offer_cena' => $offerVal->cena !== null ? (float) $offerVal->cena : null,
                        'offer_ukupno' => $offerVal->ukupno !== null ? (float) $offerVal->ukupno : null,
                    ];
                }
            }
        }

        $saved = $rowNotes[$cellKey] ?? null;
        try {
            $rucna = $this->syncRucnaKalkulacijaPrice($comparison, $line, $cellKey, $text);
        } catch (\Throwable $e) {
            report($e);
            $rucna = [];
        }
        // Ponuda (ne-ručna): izmena JC → ukupno te ponude = JC × kol ponude.
        if ($rucna === [] && preg_match('/^b:(\d+):jc(?:_rad|_mat)?$/', $cellKey, $offerJcMatch)) {
            try {
                $offerBidId = (int) $offerJcMatch[1];
                $cena = $text === '' ? null : (ManualCalcPrice::fromText($text) ?? LocalizedNumber::parse($text));
                $row = OfferComparisonLineValue::query()
                    ->where('offer_comparison_line_id', $line->id)
                    ->where('offer_comparison_bid_id', $offerBidId)
                    ->first();
                $qty = ($row && $row->kolicina !== null && $row->kolicina !== '')
                    ? (float) $row->kolicina
                    : null;
                if ($qty === null) {
                    $kolNote = trim((string) ($comparison->meta['cell_notes'][(string) $line->match_key]['b:'.$offerBidId.':kol']['text'] ?? ''));
                    if ($kolNote !== '') {
                        $qty = ManualCalcPrice::fromText($kolNote) ?? LocalizedNumber::parse($kolNote);
                    }
                }
                $ukupno = ($cena !== null && $qty !== null) ? round($cena * $qty, 4) : null;
                OfferComparisonLineValue::query()->updateOrCreate(
                    [
                        'offer_comparison_line_id' => $line->id,
                        'offer_comparison_bid_id' => $offerBidId,
                    ],
                    [
                        'cena' => $cena,
                        'kolicina' => $qty ?? $row?->kolicina,
                        'ukupno' => $ukupno,
                        'status' => $row?->status ?? OfferComparisonLineValue::STATUS_OK,
                        'opis' => $row?->opis ?? $line->opis,
                    ]
                );
                if ($offerRecalc === []) {
                    $offerRecalc = [
                        'offer_recalc' => true,
                        'offer_bid_id' => $offerBidId,
                        'offer_kolicina' => $qty,
                        'offer_cena' => $cena,
                        'offer_ukupno' => $ukupno,
                    ];
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $isOfferJcKey = (bool) preg_match('/^b:\d+:jc(?:_rad|_mat)?$/', $cellKey);
        try {
            $forcePredmerSync = in_array((string) ($hintRole ?? ''), ['cena', 'cena_rad', 'cena_materijal'], true)
                || in_array($requestedKind, ['cena', 'cena_rad', 'cena_materijal'], true);
            // FI nikad ne ide u napomenu/izmenu ćelije ponude. Ako je izmena na ponudi,
            // predmer se ažurira preko predmer cell key-a (p:cena / g:N).
            if ($isOfferJcKey) {
                $predmer = [];
                $offerBidIdForPredmer = 0;
                if (preg_match('/^b:(\d+):jc/', $cellKey, $offerJcMatch)) {
                    $offerBidIdForPredmer = (int) $offerJcMatch[1];
                }
                // Ručna kalkulacija se ne vezuje za drugu ponudu. Predmer se menja
                // samo ako je baš ta ručna ponuda već izabrana.
                $rucnaIsSelected = $rucna !== []
                    && $offerBidIdForPredmer > 0
                    && $this->selectedSlotForBid($line, $offerBidIdForPredmer, $comparison) !== null;
                $shouldPushPredmer = $rucna === []
                    ? $forcePredmerSync
                    : $rucnaIsSelected;
                if ($shouldPushPredmer && $text !== '') {
                    $predmerKey = $this->predmerUnitNoteCellKey($comparison, $line)
                        ?? 'p:cena';
                    $predmer = $this->syncPredmerUnitPrice(
                        $comparison,
                        $line,
                        $predmerKey,
                        $text,
                        true,
                        is_string($hintRole) && in_array($hintRole, ['cena', 'cena_rad', 'cena_materijal'], true)
                            ? $hintRole
                            : 'cena'
                    );
                }
            } else {
                $predmer = $this->syncPredmerUnitPrice(
                    $comparison,
                    $line,
                    $cellKey,
                    $text,
                    $forcePredmerSync,
                    is_string($hintRole) ? $hintRole : null
                );
            }
        } catch (\Throwable $e) {
            report($e);
            $predmer = [];
        }
        try {
            $recalc = $rucna !== [] ? [] : $this->recalcSelectedPriceAfterNote($comparison, $line, $cellKey, $text);
        } catch (\Throwable $e) {
            report($e);
            $recalc = [];
        }

        $earlyJcRole = (string) ($predmer['predmer_role'] ?? '');
        if ($earlyJcRole === '') {
            $earlyJcRole = (string) ($this->predmerJcRoleForCell($comparison, $line, $cellKey) ?? '');
        }
        if ($earlyJcRole === '' && in_array((string) ($data['jc_role'] ?? ''), ['cena', 'cena_rad', 'cena_materijal'], true)) {
            $earlyJcRole = (string) $data['jc_role'];
        }
        $earlySplitJc = in_array($earlyJcRole, ['cena_rad', 'cena_materijal'], true);

        $keepOriginal = $jmKolRole !== null
            || $this->cellNoteKeepsOriginalDisplay($comparison, $line, $cellKey);
        $pricedNote = $text !== '' && is_string($predmer['display_text'] ?? null) && $predmer['display_text'] !== '';
        if ($pricedNote && ! $earlySplitJc) {
            // Objedinjena JC: izmena ostaje vidljiva ispod originala (sa FI).
            $keepOriginal = true;
        }
        // Rad/materijal: upiši broj u grid ćeliju da se vidi posle osvežavanja.
        if ($earlySplitJc) {
            $keepOriginal = false;
        }

        $editedGrid = false;
        $predmerGridIndex = null;
        if ($jmKolRole !== null) {
            $predmerGridIndex = $this->predmerColumnIndex($comparison, $line, $jmKolRole);
        } elseif (preg_match('/^g:(\d+)$/', $cellKey, $gridMatch)) {
            $predmerGridIndex = (int) $gridMatch[1];
        } elseif ($cellKey === 'p:cena') {
            $predmerGridIndex = $this->predmerColumnIndex($comparison, $line, 'cena');
        } elseif ($cellKey === 'p:ukupno') {
            $predmerGridIndex = $this->predmerColumnIndex($comparison, $line, 'ukupno');
        } elseif ($cellKey === 'p:kol' || $cellKey === 'p:kolicina') {
            $predmerGridIndex = $this->predmerColumnIndex($comparison, $line, 'kolicina');
        } elseif ($cellKey === 'p:jm') {
            $predmerGridIndex = $this->predmerColumnIndex($comparison, $line, 'jm');
        }

        $isQtyEdit = $jmKolRole === 'kolicina' && ! preg_match('/^b:\d+:kol$/', $cellKey);
        // Količina: NE radi storeCellValue/hydrate u requestu — timeout → alert „nije sačuvano”
        // iako je note već upisan. Overlay u /formule čita cell_notes + predmer_kolicina.
        if ($predmerGridIndex !== null && ! $isQtyEdit) {
            try {
                $editedGrid = app(\App\Support\ExcelRecapFormulaLinker::class)->storeCellValue(
                    $comparison->fresh(),
                    $matchKey,
                    (int) $predmerGridIndex,
                    $pricedNote ? (string) $predmer['display_text'] : $text,
                    $keepOriginal
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $qtyRecalc = [];
        $qtyFormulaCells = [];
        if ($isQtyEdit) {
            // Brzi put: samo note + JC×kol u JSON. Teški grid write posle odgovora.
            try {
                $freshLine = $line->fresh();
                $comparison->refresh();
                $typedQty = null;
                if ($text !== '') {
                    $parsedQty = LocalizedNumber::parse($text);
                    if ($parsedQty === null) {
                        $parsedQty = ManualCalcPrice::fromText($text);
                    }
                    $typedQty = $this->saneQuantity($parsedQty !== null ? (float) $parsedQty : null);
                }
                // Uvek količina iz ovog upisa. Posle refresh-a note može biti stariji zapis.
                $effectiveQty = $typedQty ?? $this->predmerQuantity($comparison, $freshLine);
                $unitOut = null;
                $sourceBidId = null;
                if ($freshLine->hasChosenPrice()) {
                    try {
                        $composedLine = $this->pricedLineForPredmer($comparison, $freshLine);
                        $sourceBidId = $composedLine['source_bid_id'] ?? null;
                        $unitOut = isset($composedLine['cena']) && is_numeric($composedLine['cena'])
                            ? (float) $composedLine['cena']
                            : null;
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
                // R+M razdvojeno: ukupno = (JC rad + JC mat) × kol; inače jedna JC × kol.
                $splitBoth = (int) ($freshLine->selected_rad_bid_id ?? 0) > 0
                    && (int) ($freshLine->selected_materijal_bid_id ?? 0) > 0;
                if ($splitBoth) {
                    try {
                        $parts = $this->dualJcPartsForLine($comparison, $freshLine, $unitOut);
                        if ($parts['combined'] !== null) {
                            $unitOut = (float) $parts['combined'];
                        }
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
                if ($unitOut === null && $freshLine->predmer_cena !== null && $freshLine->predmer_cena !== '') {
                    $unitOut = (float) $freshLine->predmer_cena;
                }
                if ($unitOut === null) {
                    $cenaIndex = $this->predmerColumnIndex($comparison, $freshLine, 'cena');
                    $fromGrid = $this->gridNumberAt($comparison, $freshLine, $cenaIndex);
                    if ($fromGrid !== null) {
                        $unitOut = $fromGrid;
                    }
                }
                // Izmena JC (predmer_jc_izmena) ima prednost kad nije R+M zbir.
                if (! $splitBoth) {
                    $izmenaMap = is_array($comparison->meta['predmer_jc_izmena'] ?? null)
                        ? $comparison->meta['predmer_jc_izmena']
                        : [];
                    $izmenaRow = is_array($izmenaMap[(string) $freshLine->id] ?? null)
                        ? $izmenaMap[(string) $freshLine->id]
                        : null;
                    if (is_array($izmenaRow) && isset($izmenaRow['cena']) && is_numeric($izmenaRow['cena'])) {
                        $unitOut = (float) $izmenaRow['cena'];
                    }
                }
                $ukupnoOut = ($unitOut !== null && $effectiveQty !== null)
                    ? round($unitOut * $effectiveQty, 4)
                    : null;
                if ($ukupnoOut !== null) {
                    $freshLine->update(['predmer_ukupno' => $ukupnoOut]);
                }
                $ukupnoIndex = $this->predmerColumnIndex($comparison, $freshLine, 'ukupno');
                if ($ukupnoIndex !== null && $ukupnoOut !== null) {
                    $format = \App\Support\OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
                    $qtyFormulaCells[] = [
                        'line_id' => (int) $freshLine->id,
                        'index' => (int) $ukupnoIndex,
                        'formatted' => \App\Support\OfferPriceFormat::format($ukupnoOut, $format),
                    ];
                }
                $qtyRecalc = [
                    'recalculated' => true,
                    'predmer_qty_updated' => true,
                    'predmer_kolicina' => $effectiveQty,
                    'composed' => [
                        'source_bid_id' => $sourceBidId,
                        'cena' => $unitOut,
                        'ukupno' => $ukupnoOut,
                        'margin_percent' => null,
                        'kolicina' => $effectiveQty,
                    ],
                    'fali_materijal' => false,
                    'fali_izvodjenje' => false,
                    'fali_kolicina' => false,
                    'gaps' => [],
                    'missing_materijal_count' => 0,
                ];

                $deferComparisonId = (int) $comparison->id;
                $deferMatchKey = $matchKey;
                $deferGridIndex = $predmerGridIndex;
                $deferText = $text;
                $deferKeep = $keepOriginal;
                $deferLineId = (int) $freshLine->id;
                $deferUnit = $unitOut;
                $deferUkupno = $ukupnoOut;
                app()->terminating(function () use (
                    $deferComparisonId,
                    $deferMatchKey,
                    $deferGridIndex,
                    $deferText,
                    $deferKeep,
                    $deferLineId,
                    $deferUnit,
                    $deferUkupno
                ) {
                    try {
                        $c = \App\Models\OfferComparison::query()->find($deferComparisonId);
                        if (! $c) {
                            return;
                        }
                        $l = $c->lines()->whereKey($deferLineId)->first();
                        if ($deferGridIndex !== null) {
                            app(\App\Support\ExcelRecapFormulaLinker::class)->storeCellValue(
                                $c,
                                $deferMatchKey,
                                (int) $deferGridIndex,
                                $deferText,
                                $deferKeep
                            );
                        }
                        // Izmena količine: samo ukupno u gridu. JC se ne dira (null bi obrisao kolonu).
                        if ($l && $deferUkupno !== null) {
                            $this->writePredmerGridPrices($c->fresh(), [[
                                'line' => $l,
                                'ukupno' => $deferUkupno,
                            ]]);
                        }
                    } catch (\Throwable $e) {
                        report($e);
                    }
                });
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // Izmena predmer ćelije → Excel formule u pozadini (/formule), ne u ovom requestu.
        $isPredmerGridEdit = $editedGrid
            || $jmKolRole !== null
            || $predmer !== []
            || (bool) preg_match('/^(g:\d+|p:(cena|kolicina|kol|jm|ukupno))$/', $cellKey);
        $isOfferUnitEdit = (bool) preg_match('/^b:\d+:jc(?:_rad|_mat)?$/', $cellKey);
        // Svaka izmena ćelije ide u vezane formule. Rekapitulacija čita poslednju vrednost.
        $needsFormula = $isPredmerGridEdit
            || $recalc !== []
            || $qtyRecalc !== []
            || $isOfferUnitEdit
            || (bool) preg_match('/^(g:\d+|p:[a-z]+|b:\d+:[a-z0-9]+)$/', $cellKey);
        $hasFormulaGrids = $needsFormula && $this->comparisonHasFormulaGrids($comparison);

        $formulaCells = $qtyFormulaCells;
        $formulaPending = $hasFormulaGrids;

        // JC ponude / digitron: izmena zamenjuje prikaz.
        // Predmer JC (p:cena / g:N cena|rad|materijal): original ostaje vidljiv + izmena ispod.
        $predmerJcRole = (string) ($predmer['predmer_role'] ?? '');
        if ($predmerJcRole === '') {
            $predmerJcRole = (string) ($this->predmerJcRoleForCell($comparison, $line, $cellKey) ?? '');
        }
        if ($predmerJcRole === '' && in_array((string) ($data['jc_role'] ?? ''), ['cena', 'cena_rad', 'cena_materijal'], true)) {
            $predmerJcRole = (string) $data['jc_role'];
        }
        $isPredmerCenaNote = in_array($predmerJcRole, ['cena', 'cena_rad', 'cena_materijal'], true);
        $isSplitJcNote = in_array($predmerJcRole, ['cena_rad', 'cena_materijal'], true);
        if (($predmer !== [] && ! $isPredmerCenaNote) || $rucna !== [] || preg_match('/^b:\d+:jc(?:_rad|_mat)?$/', $cellKey)) {
            $keepOriginal = false;
        }
        if ($isPredmerCenaNote && $predmer === []) {
            $keepOriginal = true;
        }
        // Rad/materijal: vrednost ide u ćeliju (vidljiva) + napomena za istoriju.
        // Ne sakrivaj izmenu iza „keep original” duala koji se često pregazi JS-om.
        if ($isSplitJcNote) {
            $keepOriginal = false;
            if ($pricedNote && is_string($predmer['display_text'] ?? null) && $predmer['display_text'] !== '') {
                $fiNoteKey = $isOfferJcKey
                    ? ($this->predmerUnitNoteCellKey($comparison, $line) ?? $cellKey)
                    : $cellKey;
                // FI izmena samo na predmer ćeliji — ne na JC ponude.
                if (! $isOfferJcKey || $fiNoteKey !== $cellKey) {
                    $this->writeCellNoteDisplay(
                        $comparison,
                        $matchKey,
                        $fiNoteKey,
                        (string) $predmer['display_text'],
                        (string) ($predmer['fi_label'] ?? '')
                    );
                }
                if (is_array($saved) && ! $isOfferJcKey) {
                    $saved['text'] = (string) $predmer['display_text'];
                }
            }
        } elseif ($pricedNote) {
            if ($isOfferJcKey) {
                // Ponuda ostaje sirova; FI ide u napomenu predmera.
                $keepOriginal = false;
                $fiNoteKey = $this->predmerUnitNoteCellKey($comparison, $line);
                if ($fiNoteKey) {
                    $this->writeCellNoteDisplay(
                        $comparison,
                        $matchKey,
                        $fiNoteKey,
                        (string) $predmer['display_text'],
                        (string) ($predmer['fi_label'] ?? '')
                    );
                }
            } else {
                $keepOriginal = true;
                $this->writeCellNoteDisplay(
                    $comparison,
                    $matchKey,
                    $cellKey,
                    (string) $predmer['display_text'],
                    (string) ($predmer['fi_label'] ?? '')
                );
                if (is_array($saved)) {
                    $saved['text'] = (string) $predmer['display_text'];
                }
            }
        }

        $affectsListRecap = $isQtyEdit || $predmer !== [];
        if (! $affectsListRecap && preg_match('/^b:(\d+):jc(?:_rad|_mat)?$/', $cellKey, $offerStamp)) {
            $affectsListRecap = $this->selectedSlotForBid($line, (int) $offerStamp[1], $comparison) !== null;
        }
        if ($affectsListRecap) {
            $this->markListFiChanged($comparison);
        }

        return response()->json(array_merge([
            'text' => is_array($saved) ? (string) ($saved['text'] ?? '') : '',
            'name' => is_array($saved) ? (string) ($saved['name'] ?? '') : '',
            'at' => is_array($saved) ? (string) ($saved['at'] ?? '') : '',
            'has_history' => CellNoteHistory::entries(is_array($saved) ? $saved : null) !== [],
            'formula_cells' => $formulaCells,
            // Predmer/količina ovde; Excel formule = u odgovoru (količina) ili formula_pending → /formule.
            'calc_phases' => [
                'predmer' => $needsFormula || $qtyRecalc !== [] || $predmer !== [] || $recalc !== [],
                'excel_formulas' => $hasFormulaGrids,
            ],
            'formula_pending' => $formulaPending,
            'first_izmena' => $previous === '' && $text !== '',
            'jm_qty_role' => $jmKolRole,
            'mirrored_notes' => $mirroredNotes,
            'keep_original' => $keepOriginal,
        ], $recalc, $rucna, $predmer, $qtyRecalc, $offerRecalc, (static function () use ($line) {
            $fresh = $line->fresh() ?? $line;

            return [
                'nije_pozicija' => ! $fresh->isObradaPosition(),
                'line_jm' => trim((string) ($fresh->jm ?? '')),
                'line_kolicina' => ($fresh->predmer_kolicina !== null && $fresh->predmer_kolicina !== '')
                    ? (float) $fresh->predmer_kolicina
                    : null,
            ];
        })()));
    }

    public function storeBidCellType(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        $this->abortUnlessCanEditObrada($comparison);
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');

        $data = $request->validate([
            'match_key' => 'required|string|max:191',
            'bid_id' => 'required|integer|min:1',
            'type' => 'required|in:rad,materijal,radimaterijal',
        ]);
        $matchKey = trim($data['match_key']);
        $line = $comparison->lines()->where('match_key', $matchKey)->first();
        abort_unless($line, 422, 'Pozicija nije deo ovog poređenja.');
        abort_unless($line->in_predmer, 422, 'Oznaka se može menjati samo za poziciju iz predmera.');
        $bid = $comparison->bids()->whereKey((int) $data['bid_id'])->first();
        abort_unless($bid, 422, 'Ponuda nije deo ovog poređenja.');

        $defaultType = $bid->tipAngazovanja() ?: 'radimaterijal';
        $type = (string) $data['type'];
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $cellTypes = is_array($meta['bid_cell_types'] ?? null) ? $meta['bid_cell_types'] : [];
        $rowTypes = is_array($cellTypes[$matchKey] ?? null) ? $cellTypes[$matchKey] : [];
        if ($type === $defaultType) {
            unset($rowTypes[(string) $bid->id]);
        } else {
            $rowTypes[(string) $bid->id] = $type;
        }
        if ($rowTypes === []) {
            unset($cellTypes[$matchKey]);
        } else {
            $cellTypes[$matchKey] = $rowTypes;
        }
        if ($cellTypes === []) {
            unset($meta['bid_cell_types']);
        } else {
            $meta['bid_cell_types'] = $cellTypes;
        }
        $comparison->update(['meta' => $meta]);

        // If this bid is already picked on the line, move it to the matching R/M/RM slot
        // and immediately reprice predmer columns for the UI.
        $bidId = (int) $bid->id;
            $oldSlot = $this->selectedSlotForBid($line, $bidId, $comparison);
        $isPicked = $oldSlot !== null;
        $newSlot = $this->slotForBidCellType($type);
        $composedLine = null;
        $izmenaPick = [];
        $coverage = null;
        if ($isPicked) {
            $comparison->loadMissing('bids');
            // Promena R/M/RM na već izabranoj ćeliji: premesti (ne toggle, da se ne skine).
            $this->assignPriceSlot($comparison, $line->fresh(), $bidId, $newSlot);
            $line->refresh();
            if ($oldSlot !== null && $oldSlot !== $newSlot) {
                $izmenaPick = $this->migrateJcIzmenaPickSlot($comparison, $line, $bidId, $oldSlot, $newSlot);
            } else {
                $picks = is_array($comparison->meta['jc_izmena_pick'][(string) $line->id] ?? null)
                    ? $comparison->meta['jc_izmena_pick'][(string) $line->id]
                    : [];
                $izmenaPick = $picks;
            }
            try {
                $composedLine = $this->pricedLineForPredmer($comparison->fresh(['tender', 'bids']), $line->fresh());
            } catch (\Throwable $e) {
                report($e);
                $composedLine = $this->fallbackPricedLine($comparison, $line, $bidId, null);
            }
            $coverage = $line->priceCoverage(
                $comparison->bids,
                $comparison->sheetIsMaterialOnly($line->source_file, $line->source_sheet),
                $comparison
            );
        }

        $label = match ($type) {
            'rad' => 'R',
            'materijal' => 'M',
            default => 'RM',
        };
        $title = match ($type) {
            'rad' => 'Rad',
            'materijal' => 'Materijal',
            default => 'Rad i materijal',
        };
        $this->logPrep($comparison, 'vrsta_cene_izmena', $label, [
            'file' => $line->source_file,
            'sheet' => $line->source_sheet,
            'sifra' => $line->sifra,
            'ponuda' => $bid->displayLabel(),
            'mesto' => 'celija_cena',
        ]);
        if ($isPicked) {
            $this->markListFiChanged($comparison);
        }

        return response()->json([
            'type' => $type,
            'default_type' => $defaultType,
            'label' => $label,
            'title' => $title,
            'slot_updated' => $isPicked,
            'selected_bid_id' => $isPicked ? ($coverage['combined'] ?? null) : null,
            'selected_rad_bid_id' => $isPicked ? ($coverage['rad'] ?? null) : null,
            'selected_materijal_bid_id' => $isPicked ? ($coverage['materijal'] ?? null) : null,
            'selected_bid_ids' => $isPicked ? ($coverage['combined_ids'] ?? []) : [],
            'selected_rad_bid_ids' => $isPicked ? ($coverage['rad_ids'] ?? []) : [],
            'selected_materijal_bid_ids' => $isPicked ? ($coverage['materijal_ids'] ?? []) : [],
            'qty_short_bid_ids' => $isPicked ? ($coverage['qty_short_bid_ids'] ?? []) : [],
            'izmena_puna' => $izmenaPick['puna'] ?? null,
            'izmena_rad' => $izmenaPick['rad'] ?? null,
            'izmena_materijal' => $izmenaPick['materijal'] ?? null,
            'fali_materijal' => $coverage['fali_materijal'] ?? false,
            'fali_izvodjenje' => $coverage['fali_izvodjenje'] ?? false,
            'fali_kolicina' => $coverage['fali_kolicina'] ?? false,
            'composed' => $composedLine,
            'formula_pending' => $isPicked && $this->comparisonHasFormulaGrids($comparison),
        ]);
    }

    /**
     * Keep izmena selection/amount when R/M/RM moves a picked bid between slots.
     *
     * @return array<string, int>
     */
    private function migrateJcIzmenaPickSlot(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        int $bidId,
        string $oldSlot,
        string $newSlot
    ): array {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $picks = is_array($meta['jc_izmena_pick'] ?? null) ? $meta['jc_izmena_pick'] : [];
        $amounts = is_array($meta['jc_izmena_amount'] ?? null) ? $meta['jc_izmena_amount'] : [];
        $key = (string) $line->id;
        $row = is_array($picks[$key] ?? null) ? $picks[$key] : [];
        $amountRow = is_array($amounts[$key] ?? null) ? $amounts[$key] : [];
        $hadIzmena = (int) ($row[$oldSlot] ?? 0) === $bidId;
        $oldAmount = $amountRow[$oldSlot] ?? null;
        unset($row[$oldSlot], $amountRow[$oldSlot]);
        if ($hadIzmena) {
            $row[$newSlot] = $bidId;
            if ($oldAmount !== null && is_numeric($oldAmount)) {
                $amountRow[$newSlot] = (float) $oldAmount;
            }
        }
        if ($newSlot === 'puna') {
            unset($row['rad'], $row['materijal'], $amountRow['rad'], $amountRow['materijal']);
        } else {
            unset($row['puna'], $amountRow['puna']);
        }
        $clean = [];
        $cleanAmounts = [];
        foreach (['puna', 'rad', 'materijal'] as $name) {
            if (isset($row[$name]) && (int) $row[$name] > 0) {
                $clean[$name] = (int) $row[$name];
            }
            if (isset($amountRow[$name]) && is_numeric($amountRow[$name])) {
                $cleanAmounts[$name] = (float) $amountRow[$name];
            }
        }
        if ($clean === []) {
            unset($picks[$key]);
        } else {
            $picks[$key] = $clean;
        }
        if ($cleanAmounts === []) {
            unset($amounts[$key]);
        } else {
            $amounts[$key] = $cleanAmounts;
        }
        $meta['jc_izmena_pick'] = $picks;
        $meta['jc_izmena_amount'] = $amounts;
        $comparison->update(['meta' => $meta]);

        return $clean;
    }

    public function cellNoteHistory(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        abort_unless(Auth::id(), 403);

        $data = $request->validate([
            'match_key' => 'required|string|max:191',
            'cell_key' => ['required', 'string', 'regex:/^(g:\\d{1,4}|p:[a-z]{2,12}|b:\\d{1,10}:(c\\d{1,3}|[a-z][a-z0-9_]{1,15}))$/'],
        ]);

        $matchKey = trim($data['match_key']);
        $cellKey = $data['cell_key'];
        $line = null;
        if (preg_match('/^line:(\d+)$/', $matchKey, $lineKeyMatch)) {
            $line = $comparison->lines()->whereKey((int) $lineKeyMatch[1])->first();
            if ($line) {
                $matchKey = (string) $line->match_key;
            }
        } else {
            $line = $comparison->lines()->where('match_key', $matchKey)->first();
        }
        abort_unless($line, 422, 'Pozicija nije deo ovog poređenja.');
        if (TenderTeamAccess::isDocumentationRestrictedUser($request->user())) {
            $this->authorizeTechnicalOnlyComparison($request, $comparison);
            abort_unless($this->documentationUserMayNoteCell($comparison, $line, $cellKey), 403, 'Izmena je dozvoljena samo na predmeru, bez kolona cene.');
        }
        if (preg_match('/^b:(\d+):/', $cellKey, $bidMatch)) {
            abort_unless($comparison->bids()->whereKey((int) $bidMatch[1])->exists(), 422, 'Ponuda nije deo ovog poređenja.');
        }

        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $notes = is_array($meta['cell_notes'] ?? null) ? $meta['cell_notes'] : [];
        $rowNotes = is_array($notes[$matchKey] ?? null) ? $notes[$matchKey] : [];
        $note = is_array($rowNotes[$cellKey] ?? null) ? $rowNotes[$cellKey] : null;

        return response()->json([
            'entries' => CellNoteHistory::entries($note),
        ]);
    }

    public function stampSelectedPrices(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        $this->abortUnlessCanEditObrada($comparison);
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');

        $data = $request->validate([
            'bid_id' => 'required|integer',
            'margin_percent' => 'required|numeric|min:-100|max:1000',
            'line_ids' => 'required|array|min:1|max:5000',
            'line_ids.*' => 'integer',
            // Jedinične sa grida (Excel ćelija) — fallback kad value.cena nije popunjena.
            'units' => 'nullable|array',
            'units.*' => 'nullable|numeric',
        ]);

        $bid = $comparison->bids()->whereKey((int) $data['bid_id'])->first();
        abort_unless($bid, 422, 'Ponuda nije deo ovog poređenja.');
        app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class)->hydrateAll($comparison);

        $lineIds = array_values(array_unique(array_map('intval', $data['line_ids'])));
        $lines = $comparison->lines()->whereIn('id', $lineIds)->with('values')->get()->keyBy('id');
        $clientUnits = [];
        foreach ($data['units'] ?? [] as $unitLineId => $unitAmount) {
            if (! is_numeric($unitAmount)) {
                continue;
            }
            $clientUnits[(int) $unitLineId] = (float) $unitAmount;
        }
        $margin = round((float) $data['margin_percent'], 4);
        $format = OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
        $stavke = [];
        $linesText = [];

        $slot = $this->slotForBidCellType($bid->tipAngazovanja());
        $comparison->loadMissing('bids');
        $predmerLines = [];
        $previousPecat = is_array($comparison->meta['pecat_linije'] ?? null) ? $comparison->meta['pecat_linije'] : [];
        $pecatLinijeNext = $previousPecat;
        $withoutUnit = 0;
        $restamped = 0;

        foreach ($lineIds as $lineId) {
            $line = $lines->get($lineId);
            if (! $line) {
                continue;
            }
            if (! $line->in_predmer) {
                continue;
            }
            $previous = is_array($previousPecat[(string) $line->id] ?? null) ? $previousPecat[(string) $line->id] : null;
            if (is_array($previous) && (int) ($previous['bid_id'] ?? 0) === (int) $bid->id) {
                $restamped++;
            }
            $unit = $this->stampUnitPrice($comparison, $line, $bid);
            if ($unit === null && array_key_exists((int) $line->id, $clientUnits)) {
                $clientUnit = $clientUnits[(int) $line->id];
                if (is_finite($clientUnit) && $clientUnit >= 0) {
                    $unit = $clientUnit;
                }
            }
            if ($unit === null) {
                $withoutUnit++;
                continue;
            }
            $qty = $this->predmerQuantity($comparison, $line);
            $priced = StampPrice::apply($unit, $margin, $qty, $format);
            $previousPriced = null;
            if (is_array($previous) && isset($previous['margin_percent'])) {
                $previousPriced = StampPrice::apply($unit, (float) $previous['margin_percent'], $qty, $format);
            }
            $cellType = $comparison->meta['bid_cell_types'][(string) $line->match_key][(string) $bid->id]
                ?? $bid->tipAngazovanja();
            $lineSlot = $this->slotForBidCellType(is_string($cellType) ? $cellType : null);
            $this->assignPriceSlot($comparison, $line, (int) $bid->id, $lineSlot);
            $line->refresh();
            $gridWrite = $this->gridPriceWriteForSelectedLine(
                $comparison,
                $line,
                $priced['cena'],
                $priced['ukupno'],
                $lineSlot,
                $priced['cena']
            );
            $predmerLines[] = [
                'line_id' => (int) $line->id,
                'cena' => $gridWrite['cena'] ?? $priced['cena'],
                'ukupno' => $gridWrite['ukupno'] ?? $priced['ukupno'],
                'cena_rad' => $gridWrite['cena_rad'] ?? null,
                'cena_materijal' => $gridWrite['cena_materijal'] ?? null,
                'slot' => $lineSlot,
            ];
            $pecatLinijeNext[(string) $line->id] = [
                'bid_id' => (int) $bid->id,
                'margin_percent' => $margin,
                'unit' => $unit,
                'cena' => $gridWrite['cena'] ?? $priced['cena'],
                'ukupno' => $gridWrite['ukupno'] ?? $priced['ukupno'],
                'cena_rad' => $gridWrite['cena_rad'] ?? null,
                'cena_materijal' => $gridWrite['cena_materijal'] ?? null,
                'slot' => $lineSlot,
                'at' => now()->toIso8601String(),
                'source' => 'pecat',
            ];
            $sifra = trim((string) ($line->sifra ?: $line->redni_broj ?: ''));
            $opis = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $line->opis)) ?? '');
            if (mb_strlen($opis) > 140) {
                $opis = mb_substr($opis, 0, 140);
            }
            $label = trim(($sifra !== '' ? $sifra.' · ' : '').$opis);
            if ($label === '') {
                $label = 'Pozicija '.$line->id;
            }
            $text = $label.' — jedinična '.OfferPriceFormat::format($unit, $format)
                .' → izlazna '.OfferPriceFormat::format($priced['cena'], $format);
            if ($previousPriced !== null && isset($previousPriced['cena'])) {
                $text .= ' (prethodna izlazna '.OfferPriceFormat::format($previousPriced['cena'], $format).')';
            }
            if ($priced['ukupno'] !== null) {
                $text .= ' · ukupno '.OfferPriceFormat::format($priced['ukupno'], $format);
            }
            $linesText[] = $text;
            $stavke[] = [
                'line_id' => (int) $line->id,
                'sifra' => $sifra,
                'opis' => $opis,
                'cena' => $unit,
                'cena_sa_marzom' => $priced['cena'],
                'ukupno' => $priced['ukupno'],
            ];
        }

        $pricedCount = count($stavke);
        $summary = $this->stampRenamedPhrase($pricedCount);
        if ($withoutUnit > 0) {
            $summary .= ' Bez jedinične cene: '.$withoutUnit.'.';
        }
        if ($restamped > 0) {
            $summary .= ' Ponovo pečatirano sa novim FI: '.$restamped.'.';
        }

        if ($stavke === []) {
            return response()->json([
                'ok' => false,
                'message' => 'Selektovani redovi nemaju jediničnu cenu.',
            ], 422);
        }

        $comparison->refresh();
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        foreach ($predmerLines as $predmerLine) {
            $meta = \App\Support\NultaKalkulacija::remember($meta, (int) $predmerLine['line_id'], $margin);
        }
        $predmerJcIzmena = is_array($meta['predmer_jc_izmena'] ?? null) ? $meta['predmer_jc_izmena'] : [];
        foreach ($predmerLines as $predmerLine) {
            unset($predmerJcIzmena[(string) $predmerLine['line_id']]);
        }
        $meta['predmer_jc_izmena'] = $predmerJcIzmena;
        $meta['pecat_linije'] = $pecatLinijeNext;
        $stampAt = now()->format('d.m.Y H:i');
        $stampEvent = [
            'at' => $stampAt,
            'user' => (string) (Auth::user()?->name ?: 'Korisnik'),
            'bid_id' => (int) $bid->id,
            'margin_percent' => $margin,
            'stavke' => array_slice($linesText, 0, 40),
        ];
        $pecatIstorija = is_array($meta['pecat_istorija'] ?? null) ? array_values($meta['pecat_istorija']) : [];
        $pecatIstorija[] = $stampEvent;
        $meta['pecat_istorija'] = array_slice($pecatIstorija, -30);
        $comparison->update(['meta' => $meta]);

        // Sve JC kolone predmera (rad / materijal / objedinjeno) + ukupno — ne samo ukupno.
        $freshComparison = $comparison->fresh(['tender', 'bids']);
        $finalWrites = [];
        foreach ($predmerLines as $i => $predmerLine) {
            $freshLine = $lines->get((int) $predmerLine['line_id'])?->fresh();
            if (! $freshLine) {
                continue;
            }
            $write = $this->gridPriceWriteForSelectedLine(
                $freshComparison,
                $freshLine,
                $predmerLine['cena'] ?? null,
                $predmerLine['ukupno'] ?? null,
                $predmerLine['slot'] ?? null,
                $predmerLine['cena'] ?? null
            );
            $fiSplit = $this->fiSplitPayload($freshComparison, $freshLine);
            $cenaOut = $write['cena'] ?? $predmerLine['cena'] ?? null;
            $ukupnoOut = $write['ukupno'] ?? $predmerLine['ukupno'] ?? null;
            $predmerLines[$i]['cena'] = $cenaOut;
            $predmerLines[$i]['ukupno'] = $ukupnoOut;
            $predmerLines[$i]['cena_rad'] = $write['cena_rad'] ?? null;
            $predmerLines[$i]['cena_materijal'] = $write['cena_materijal'] ?? null;
            $predmerLines[$i]['fi_split'] = $fiSplit;
            if ($cenaOut !== null || $ukupnoOut !== null) {
                $freshLine->update([
                    'predmer_cena' => $cenaOut,
                    'predmer_ukupno' => $ukupnoOut,
                ]);
            }
            $finalWrites[] = $write;
        }
        if ($finalWrites !== []) {
            $this->writePredmerGridPrices($freshComparison, $finalWrites);
        }

        $full = $summary."\n".implode("\n", $linesText);
        $savedOnPonuda = false;
        if ($bid->lista_ponuda_id) {
            $ponuda = ListaPonuda::query()->find($bid->lista_ponuda_id);
            if ($ponuda) {
                app(PonudaObradaActivityLogger::class)->log($ponuda, 'pecat_cena', $summary, null, [
                    'vrsta' => 'pecat',
                    'marza' => $margin,
                    'stavke' => array_slice($linesText, 0, 40),
                    'ponuda' => $bid->displayLabel(),
                    'comparison_id' => (int) $comparison->id,
                ]);
                $savedOnPonuda = true;
            }
        }

        $this->logPrep($comparison, 'pecat_cena', $full, [
            'ponuda' => $bid->displayLabel(),
            'bid_id' => (int) $bid->id,
            'marza' => (string) $margin,
            'broj' => (string) count($stavke),
        ]);
        $this->markListFiChanged($comparison);

        return response()->json([
            'ok' => true,
            'count' => $pricedCount,
            'skipped' => $withoutUnit,
            'message' => $summary,
            'saved_on_ponuda' => $savedOnPonuda,
            'stavke' => $stavke,
            'predmer' => $predmerLines,
            'slot' => $slot,
            'bid_id' => (int) $bid->id,
            'margin_percent' => $margin,
            'istorija' => $stampEvent,
            'formula_cells' => [],
            'formula_pending' => $this->comparisonHasFormulaGrids($comparison),
        ]);
    }

    /**
     * Rukovodilac TP: change FI % and/or base unit on an already selected predmer line.
     */
    public function updateSelectedPredmerFi(
        Request $request,
        OfferComparison $comparison,
        OfferComparisonLine $line,
        OfferComparisonComposer $composer
    ) {
        $this->ensureTables();
        $this->assertLineBelongs($comparison, $line);
        $this->abortUnlessCanEditObrada($comparison);
        abort_unless($this->canAdjustSelectedPredmerFi(), 403, 'FI i iznos na izabranoj JC može da menja Rukovodilac službe tehničke pripreme.');
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');

        $data = $request->validate([
            'margin_percent' => 'required|numeric|min:-100|max:1000',
            // Prazno = uzmi JC iz izabranih ponuda / postojeće izmene (upustivo).
            'unit_amount' => 'nullable|numeric|min:0',
        ]);

        if (! $line->in_predmer) {
            return response()->json(['message' => 'Prvo izaberi jediničnu cenu ponude za ovu poziciju.'], 422);
        }

        $comparison->loadMissing(['bids', 'lines.values']);
        $line->loadMissing('values');
        $slots = \App\Support\OfferPriceSlots::forLine($comparison, $line);
        $selectedIds = \App\Support\OfferPriceSlots::allBidIds($slots);
        $directEntry = $this->lineHasDirectPredmerPrice($comparison, $line);
        if ($selectedIds === [] && ! $directEntry && ($data['unit_amount'] ?? null) === null) {
            return response()->json(['message' => 'Prvo izaberi jediničnu cenu ponude za ovu poziciju.'], 422);
        }

        // Više ponuda (R+M ili multi u istoj ulozi), ili direktan unos u predmer: objedinjena JC/FI na liniji.
        $isLineOverride = $selectedIds === []
            || count($selectedIds) > 1
            || ($slots[\App\Support\OfferPriceSlots::SLOT_PUNA] === []
                && $slots[\App\Support\OfferPriceSlots::SLOT_RAD] !== []
                && $slots[\App\Support\OfferPriceSlots::SLOT_MATERIJAL] !== []);

        $bidId = (int) ($slots[\App\Support\OfferPriceSlots::SLOT_PUNA][0]
            ?? $slots[\App\Support\OfferPriceSlots::SLOT_RAD][0]
            ?? $slots[\App\Support\OfferPriceSlots::SLOT_MATERIJAL][0]
            ?? 0);
        $bid = $bidId > 0 ? $comparison->bids->firstWhere('id', $bidId) : null;
        if (! $isLineOverride) {
            abort_unless($bid, 422, 'Ponuda nije deo ovog poređenja.');
            $slot = $this->selectedSlotForBid($line, $bidId, $comparison);
            if ($slot === null) {
                return response()->json(['message' => 'Ponuda nije izabrana za ovu poziciju.'], 422);
            }
        } else {
            $slot = null;
        }

        // FI po defaultu je TEP 0; ovde stiže iz forme (UI puni TEP 0 ako nema sačuvanog).
        $margin = round((float) $data['margin_percent'], 4);
        $unit = $this->resolvePredmerFiUnitAmount(
            $comparison,
            $line,
            $composer,
            $data['unit_amount'] ?? null
        );
        if ($unit === null) {
            return response()->json([
                'message' => 'Jedinična je prazna, a iz izabranih ponuda nije pročitana JC. Unesi iznos ili proveri izbor R/M.',
            ], 422);
        }
        $format = OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
        $qty = $this->quantityForTotal($comparison, $line, null);
        $priced = [
            'cena' => \App\Support\NultaKalkulacija::withFi($unit, $margin),
            'ukupno' => ($qty !== null) ? round($qty * (float) \App\Support\NultaKalkulacija::withFi($unit, $margin), 4) : null,
        ];

        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $meta = \App\Support\NultaKalkulacija::remember($meta, (int) $line->id, $margin);

        $sifra = trim((string) ($line->sifra ?: ($line->redni_broj ? 'rb '.$line->redni_broj : 'pozicija')));
        $lineText = $sifra.': '.OfferPriceFormat::format($unit, $format)
            .' → '.OfferPriceFormat::format($priced['cena'], $format)
            .' (FI '.$margin.'%)'
            .($isLineOverride ? ' · objedinjeno' : '');
        $stampEvent = [
            'at' => now()->format('d.m.Y H:i'),
            'user' => (string) (Auth::user()?->name ?: 'Korisnik'),
            'bid_id' => $isLineOverride ? 0 : $bidId,
            'line_id' => (int) $line->id,
            'margin_percent' => $margin,
            'stavke' => [$lineText],
        ];
        $pecatIstorija = is_array($meta['pecat_istorija'] ?? null) ? array_values($meta['pecat_istorija']) : [];
        $pecatIstorija[] = $stampEvent;
        $meta['pecat_istorija'] = array_slice($pecatIstorija, -30);
        $comparison->update(['meta' => $meta]);
        $this->markListFiChanged($comparison);

        $this->logPrep($comparison, 'predmer_fi', $lineText, [
            'file' => $line->source_file,
            'sheet' => $line->source_sheet,
            'sifra' => $line->sifra,
            'ponuda' => $isLineOverride
                ? 'Objedinjeno ('.implode('+', array_map('strval', $selectedIds)).')'
                : (string) ($bid?->displayLabel() ?? ''),
            'marza' => (string) $margin,
            'iznos' => (string) $unit,
            'cena' => (string) $priced['cena'],
        ]);

        $comparison->load(['bids.partner:id,naziv', 'lines.values', 'tender']);
        $composed = $composer->compose($comparison);
        $composedLine = collect($composed['lines'])->firstWhere('line_id', (int) $line->id);
        if (is_array($composedLine)) {
            $raw = isset($composedLine['cena']) && is_numeric($composedLine['cena']) ? (float) $composedLine['cena'] : $unit;
            $composedLine['nulta_cena'] = $raw;
            $composedLine['nulta_ukupno'] = ($qty !== null) ? round($raw * $qty, 4) : null;
            $composedLine['nulta_sa_fi'] = $priced['cena'];
            $composedLine['nulta_fi'] = $margin;
            $composedLine['margin_percent'] = $margin;
        }

        return response()->json([
            'ok' => true,
            'line_id' => (int) $line->id,
            'bid_id' => $isLineOverride ? null : $bidId,
            'objedinjeno' => $isLineOverride,
            'unit_amount' => $unit,
            'margin_percent' => $margin,
            'fi_split' => null,
            'composed' => $composedLine,
            'istorija' => $stampEvent,
            // Faza 1 (ovaj odgovor): predmer JC/FI. Faza 2: Excel formule — poseban endpoint.
            'calc_phases' => [
                'predmer' => true,
                'excel_formulas' => $this->comparisonHasFormulaGrids($comparison),
            ],
            'formula_cells' => [],
            'formula_pending' => $this->comparisonHasFormulaGrids($comparison),
        ]);
    }

    /**
     * JC pre FI: eksplicitni unos, ili upustivo iz postojeće izmene / compose Σ izabranih.
     */
    private function resolvePredmerFiUnitAmount(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        OfferComparisonComposer $composer,
        mixed $unitAmount
    ): ?float {
        if ($unitAmount !== null && $unitAmount !== '') {
            return round((float) $unitAmount, 6);
        }

        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $pecat = is_array($meta['pecat_linije'][(string) $line->id] ?? null)
            ? $meta['pecat_linije'][(string) $line->id]
            : null;
        if (is_array($pecat) && isset($pecat['unit']) && is_numeric($pecat['unit']) && (float) $pecat['unit'] > 0) {
            return round((float) $pecat['unit'], 6);
        }
        $predmerJc = is_array($meta['predmer_jc_izmena'][(string) $line->id] ?? null)
            ? $meta['predmer_jc_izmena'][(string) $line->id]
            : null;
        if (is_array($predmerJc) && isset($predmerJc['unit']) && is_numeric($predmerJc['unit']) && (float) $predmerJc['unit'] > 0) {
            return round((float) $predmerJc['unit'], 6);
        }

        $composed = $composer->composeLine($line, $comparison->bids);
        $cena = $composed['cena'] ?? null;
        if ($cena !== null && $cena !== '' && is_numeric($cena) && (float) $cena > 0) {
            return round((float) $cena, 6);
        }

        return null;
    }

    private function canAdjustSelectedPredmerFi(): bool
    {
        return TenderTep0Access::canEdit(Auth::user());
    }

    /**
     * Skini objedinjenu FI/JC izmenu sa linije (R+M / multi) posle novog izbora cene.
     */
    private function clearObjedinjenaPredmerFi(OfferComparison $comparison, OfferComparisonLine $line): void
    {
        $comparison->refresh();
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $key = (string) $line->id;
        $changed = false;

        $predmerJc = is_array($meta['predmer_jc_izmena'] ?? null) ? $meta['predmer_jc_izmena'] : [];
        if (is_array($predmerJc[$key] ?? null) && (($predmerJc[$key]['source'] ?? '') === 'objedinjeno')) {
            unset($predmerJc[$key]);
            $meta['predmer_jc_izmena'] = $predmerJc;
            $changed = true;
        }

        $pecat = is_array($meta['pecat_linije'] ?? null) ? $meta['pecat_linije'] : [];
        if (is_array($pecat[$key] ?? null) && (
            ! empty($pecat[$key]['objedinjeno'])
            || (($pecat[$key]['source'] ?? '') === 'predmer_fi_objedinjeno')
        )) {
            unset($pecat[$key]);
            $meta['pecat_linije'] = $pecat;
            $changed = true;
        }

        if ($changed) {
            $comparison->update(['meta' => $meta]);
        }
    }

    private function stampRenamedPhrase(int $count): string
    {
        $mod10 = $count % 10;
        $mod100 = $count % 100;
        if ($mod10 === 1 && $mod100 !== 11) {
            return $count.' cena je preimenovana.';
        }
        if ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) {
            return $count.' cene su preimenovane.';
        }

        return $count.' cena je preimenovano.';
    }

    private function stampUnitPrice(OfferComparison $comparison, OfferComparisonLine $line, OfferComparisonBid $bid): ?float
    {
        $bidId = (int) $bid->id;
        // Izmena (digitron/olovka) ima prednost nad originalom iz Excela — inače pečat modal „ne vidi” unetu JC.
        $fromIzmena = $this->jcIzmenaAmount($comparison, $line, $bidId);
        if ($fromIzmena !== null) {
            return $fromIzmena;
        }
        $amountRow = is_array($comparison->meta['jc_izmena_amount'][(string) $line->id] ?? null)
            ? $comparison->meta['jc_izmena_amount'][(string) $line->id]
            : [];
        $picks = is_array($comparison->meta['jc_izmena_pick'][(string) $line->id] ?? null)
            ? $comparison->meta['jc_izmena_pick'][(string) $line->id]
            : [];
        foreach (['puna', 'rad', 'materijal'] as $slot) {
            if ((int) ($picks[$slot] ?? 0) === $bidId && isset($amountRow[$slot]) && is_numeric($amountRow[$slot])) {
                return (float) $amountRow[$slot];
            }
        }
        $value = $line->valueForBid($bidId);
        if ($value && $value->cena !== null && $value->cena !== '') {
            return (float) $value->cena;
        }

        // Isto što grid prikazuje: jedinična iz Excel ćelije kad value.cena nije uparena.
        return $this->stampUnitFromExcelCells($comparison, $line, $value);
    }

    private function stampUnitFromExcelCells(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        ?\App\Models\OfferComparisonLineValue $value
    ): ?float {
        if (! $value) {
            return null;
        }
        $headers = is_array($value->excel_headers) ? array_values($value->excel_headers) : [];
        $cells = is_array($value->excel_cells) ? array_values($value->excel_cells) : [];
        if ($headers === [] || $cells === []) {
            return null;
        }

        $indexes = [];
        foreach ($headers as $index => $header) {
            $kind = \App\Support\PredmerHeaderColumns::kind(is_scalar($header) ? (string) $header : '');
            if (\App\Support\PredmerHeaderColumns::isUnitPriceKind($kind)) {
                $indexes[] = (int) $index;
            }
        }
        $predmerCenaIdx = $this->predmerColumnIndex($comparison, $line, 'cena');
        if ($predmerCenaIdx !== null) {
            $indexes[] = (int) $predmerCenaIdx;
        }
        $indexes = array_values(array_unique($indexes));

        foreach ($indexes as $index) {
            if (! array_key_exists($index, $cells)) {
                continue;
            }
            $text = \App\Support\PredmerHeaderColumns::scalarLabel($cells[$index]);
            $parsed = LocalizedNumber::parse($text);
            if ($parsed === null) {
                $parsed = ManualCalcPrice::fromText($text);
            }
            if ($parsed !== null && is_finite($parsed)) {
                return (float) $parsed;
            }
        }

        return null;
    }

    /**
     * @return list<int>
     */
    private function stampedBidIds(OfferComparison $comparison, bool $metaOnly = false): array
    {
        $ids = [];

        $metaEvents = is_array($comparison->meta['pecat_istorija'] ?? null) ? $comparison->meta['pecat_istorija'] : [];
        foreach ($metaEvents as $event) {
            if (! is_array($event)) {
                continue;
            }
            $bidId = (int) ($event['bid_id'] ?? 0);
            if ($bidId > 0) {
                $ids[$bidId] = $bidId;
            }
        }

        // Sheet switches only need meta; full page still merges recent activity rows.
        if ($metaOnly || ! Schema::hasTable('offer_comparison_activities')) {
            return array_values($ids);
        }

        $byLabel = [];
        foreach ($comparison->bids as $bid) {
            $byLabel[$bid->displayLabel()] = (int) $bid->id;
        }

        $rows = OfferComparisonActivity::query()
            ->where('offer_comparison_id', $comparison->id)
            ->where('action', 'pecat_cena')
            ->orderByDesc('id')
            ->limit(80)
            ->get(['meta']);

        foreach ($rows as $row) {
            $meta = is_array($row->meta) ? $row->meta : [];
            $bidId = (int) ($meta['bid_id'] ?? 0);
            if ($bidId > 0) {
                $ids[$bidId] = $bidId;
                continue;
            }
            $label = trim((string) ($meta['ponuda'] ?? ''));
            if ($label !== '' && isset($byLabel[$label])) {
                $ids[$byLabel[$label]] = $byLabel[$label];
            }
        }

        return array_values($ids);
    }

    /**
     * Raniji pečati ove pripreme, najnoviji prvi. Stari zapisi su u logu pripreme.
     *
     * @return list<array{bid_id: int, at: string, user: string, margin_percent: mixed, stavke: list<string>}>
     */
    private function pecatHistoryForView(OfferComparison $comparison, bool $metaOnly = false): array
    {
        $comparison->loadMissing('bids');
        $byLabel = [];
        foreach ($comparison->bids as $bid) {
            $byLabel[$bid->displayLabel()] = (int) $bid->id;
        }

        $events = [];
        $seen = [];
        $metaEvents = is_array($comparison->meta['pecat_istorija'] ?? null) ? $comparison->meta['pecat_istorija'] : [];
        foreach ($metaEvents as $event) {
            if (! is_array($event)) {
                continue;
            }
            $row = $this->pecatHistoryRow($event, $byLabel);
            $events[] = ['sort' => $this->pecatHistorySort($row['at']), 'row' => $row];
            $seen[$this->pecatHistoryKey($row)] = true;
        }

        if ($metaOnly) {
            usort($events, fn ($a, $b) => $b['sort'] <=> $a['sort']);

            return array_values(array_map(fn ($e) => $e['row'], array_slice($events, 0, 30)));
        }

        if (Schema::hasTable('offer_comparison_activities')) {
            $rows = OfferComparisonActivity::query()
                ->where('offer_comparison_id', $comparison->id)
                ->where('action', 'pecat_cena')
                ->with('user:id,name')
                ->orderByDesc('id')
                ->limit(30)
                ->get();
            foreach ($rows as $row) {
                $meta = is_array($row->meta) ? $row->meta : [];
                $stavke = [];
                $comment = trim((string) $row->comment);
                if ($comment !== '') {
                    $parts = preg_split('/\R/u', $comment) ?: [];
                    array_shift($parts);
                    foreach ($parts as $part) {
                        $part = trim((string) $part);
                        if ($part !== '') {
                            $stavke[] = $part;
                        }
                    }
                }
                $built = $this->pecatHistoryRow([
                    'bid_id' => $meta['bid_id'] ?? 0,
                    'ponuda' => $meta['ponuda'] ?? '',
                    'at' => $row->created_at?->format('d.m.Y H:i') ?? '',
                    'user' => (string) ($row->user?->name ?: ''),
                    'margin_percent' => $meta['marza'] ?? null,
                    'stavke' => $stavke,
                ], $byLabel);
                if (isset($seen[$this->pecatHistoryKey($built)])) {
                    continue;
                }
                $events[] = ['sort' => (int) ($row->created_at?->getTimestamp() ?? 0), 'row' => $built];
                $seen[$this->pecatHistoryKey($built)] = true;
            }
        }

        usort($events, fn (array $a, array $b) => $b['sort'] <=> $a['sort']);

        return array_map(fn (array $item) => $item['row'], $events);
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, int>  $byLabel
     * @return array{bid_id: int, at: string, user: string, margin_percent: mixed, stavke: list<string>}
     */
    private function pecatHistoryRow(array $event, array $byLabel): array
    {
        $bidId = (int) ($event['bid_id'] ?? 0);
        if ($bidId <= 0) {
            $label = trim((string) ($event['ponuda'] ?? ''));
            $bidId = $label !== '' && isset($byLabel[$label]) ? $byLabel[$label] : 0;
        }
        $stavke = [];
        foreach (array_slice((array) ($event['stavke'] ?? []), 0, 40) as $line) {
            $line = trim((string) $line);
            if ($line !== '') {
                $stavke[] = $line;
            }
        }

        return [
            'bid_id' => $bidId,
            'at' => trim((string) ($event['at'] ?? '')),
            'user' => trim((string) ($event['user'] ?? '')),
            'margin_percent' => $event['margin_percent'] ?? null,
            'stavke' => $stavke,
        ];
    }

    /**
     * @param  array{bid_id: int, at: string, margin_percent: mixed}  $row
     */
    private function pecatHistoryKey(array $row): string
    {
        return $row['bid_id'].'|'.$row['at'].'|'.(string) ($row['margin_percent'] ?? '');
    }

    private function pecatHistorySort(string $at): int
    {
        try {
            $parsed = \Carbon\Carbon::createFromFormat('d.m.Y H:i', $at);

            return $parsed instanceof \Carbon\Carbon ? $parsed->getTimestamp() : 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Olovka ili digitron na jediničnoj ceni ručne kalkulacije.
     * Broj ide samo u tu ponudu. Ukupno je cena × količina pozicije.
     * Jedinica mere i količina dolaze sa predmera. Tuđe cene se ne prepisuju.
     *
     * @return array<string, mixed>
     */
    private function syncRucnaKalkulacijaPrice(OfferComparison $comparison, OfferComparisonLine $line, string $cellKey, string $text): array
    {
        if (! preg_match('/^b:(\d+):jc(?:_rad|_mat)?$/', $cellKey, $match)) {
            return [];
        }
        $bidId = (int) $match[1];
        $bid = $comparison->bids()->whereKey($bidId)->first();
        if (! $bid || ! $bid->isRucnaKalkulacija()) {
            return [];
        }

        $cena = $text === '' ? null : ManualCalcPrice::fromText($text);
        $existing = OfferComparisonLineValue::query()
            ->where('offer_comparison_line_id', $line->id)
            ->where('offer_comparison_bid_id', $bid->id)
            ->first();
        $kolicina = ($existing && $existing->kolicina !== null && $existing->kolicina !== '')
            ? (float) $existing->kolicina
            : $this->predmerQuantity($comparison, $line);
        $ukupno = ($cena !== null && $kolicina !== null) ? round($cena * $kolicina, 4) : null;
        $status = OfferComparisonLineValue::STATUS_OK;
        if ($cena !== null && $line->predmer_cena !== null && abs((float) $line->predmer_cena - $cena) > 0.01) {
            $status = OfferComparisonLineValue::STATUS_CHANGED;
        }

        OfferComparisonLineValue::updateOrCreate(
            [
                'offer_comparison_line_id' => $line->id,
                'offer_comparison_bid_id' => $bid->id,
            ],
            [
                'status' => $status,
                'kolicina' => $kolicina,
                'cena' => $cena,
                'ukupno' => $ukupno,
                'opis' => $line->opis,
            ]
        );

        $payload = [
            'rucna' => true,
            'rucna_bid_id' => $bidId,
            'rucna_cena' => $cena,
            'rucna_ukupno' => $ukupno,
        ];

        // Unos u ovu kolonu ne dira cenu ponude koja je ranije izabrana.
        $slot = $this->selectedSlotForBid($line, $bidId, $comparison);
        if ($slot === null) {
            return $payload;
        }

        $izmenaPick = $this->storeJcIzmenaPick(
            $comparison,
            $line,
            $bidId,
            $slot,
            $cena !== null,
            $cena
        );
        try {
            $composedLine = $this->pricedLineForPredmer($comparison, $line);
        } catch (\Throwable $e) {
            report($e);
            $composedLine = null;
        }
        if (is_array($composedLine)) {
            $payload['recalculated'] = true;
            $payload['composed'] = $composedLine;
            $freshLine = $line->fresh();
            $freshComparison = $comparison->fresh(['bids.partner']);
            $payload['fi_split'] = $this->fiSplitPayload($freshComparison, $freshLine);
            $payload['recalc_lines'] = $this->recalcLinesPayload($freshComparison, $freshLine);
            $payload['izmena_puna'] = $izmenaPick['puna'] ?? null;
            $payload['izmena_rad'] = $izmenaPick['rad'] ?? null;
            $payload['izmena_materijal'] = $izmenaPick['materijal'] ?? null;
        }

        return $payload;
    }

    /**
     * Digitron na jediničnoj ceni predmera. Broj posle poslednjeg = postaje predmer_cena.
     * Ukupno je ta cena puta količina. Tekst koji nije cena ne dira postojeću cenu.
     *
     * @return array<string, mixed>
     */
    private function syncPredmerUnitPrice(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        string $cellKey,
        string $text,
        bool $force = false,
        ?string $roleHint = null
    ): array {
        $detected = $this->predmerJcRoleForCell($comparison, $line, $cellKey);
        // Klijentov jc_role / predmer_kind ima prednost kad je rad ili materijal (sprečava mapiranje na objedinjenu JC).
        $role = null;
        if (in_array($roleHint, ['cena_rad', 'cena_materijal'], true)) {
            $role = $roleHint;
        } elseif ($detected !== null) {
            $role = $detected;
        } elseif (in_array($roleHint, ['cena', 'cena_rad', 'cena_materijal'], true)) {
            $role = $roleHint;
        }
        if (! $force && $role === null && ! $this->isPredmerUnitPriceCell($comparison, $line, $cellKey)) {
            return [];
        }
        if ($role === null) {
            $role = 'cena';
        }

        $entered = $text === '' ? null : (ManualCalcPrice::fromText($text) ?? LocalizedNumber::parse($text));
        if ($text !== '' && $entered === null) {
            return [];
        }

        $qty = $this->predmerQuantity($comparison, $line);
        $margin = $entered !== null ? $this->savedTep0Margin($comparison) : null;
        $format = \App\Support\OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
        $fiLabel = 'nije unesen';
        if ($margin !== null) {
            $fiLabel = abs($margin - round($margin)) < 0.0001
                ? (string) (int) round($margin)
                : rtrim(rtrim(number_format($margin, 2, ',', ''), '0'), ',');
        }

        // Kolona rada ili materijala: izmena ostaje u napomeni (original u gridu).
        // Sabiranje u „rada i materijala” samo kad postoje OBE kolone (rad + materijal).
        if ($role === 'cena_rad' || $role === 'cena_materijal') {
            $partCena = $entered;
            if ($entered !== null && $margin !== null) {
                $priced = $this->totalFromMarginedUnit($comparison, $entered, $qty, true, $margin);
                $partCena = $priced['cena'];
            }
            $otherRole = $role === 'cena_rad' ? 'cena_materijal' : 'cena_rad';
            $hasBothSplitCols = $this->predmerColumnIndex($comparison, $line, 'cena_rad') !== null
                && $this->predmerColumnIndex($comparison, $line, 'cena_materijal') !== null;

            $combined = null;
            $ukupno = null;
            if ($hasBothSplitCols) {
                $otherPart = $this->predmerPartUnitFromGridOrNote($comparison, $line, $otherRole);
                if ($partCena !== null || $otherPart !== null) {
                    $combined = (float) ($partCena ?? 0) + (float) ($otherPart ?? 0);
                }
                $ukupno = ($combined !== null && $qty !== null) ? round($combined * $qty, 4) : null;
                $line->update([
                    'predmer_cena' => $combined,
                    'predmer_ukupno' => $ukupno,
                ]);
                $this->writePredmerGridPrices($comparison, [[
                    'line' => $line,
                    'cena' => $combined,
                    'ukupno' => $ukupno,
                    'clear_cena' => $combined === null,
                    'write_roles' => ['cena'],
                ]]);
            } else {
                // Samo rad ili samo materijal: upiši u tu kolonu (bez sabiranja u „rada i materijala”).
                $partWrite = [
                    'line' => $line,
                    'write_roles' => [$role],
                ];
                if ($role === 'cena_rad') {
                    $partWrite['cena_rad'] = $partCena;
                } else {
                    $partWrite['cena_materijal'] = $partCena;
                }
                $this->writePredmerGridPrices($comparison, [$partWrite]);
            }

            $recalcLines = [];
            if ($entered !== null && $margin !== null) {
                $recalcLines[] = [
                    'role' => $role === 'cena_rad' ? 'JC rad' : 'JC materijal',
                    'label' => 'Unos u ćeliju',
                    'unit' => $entered,
                    'fi' => $margin,
                    'out' => $partCena,
                ];
            }

            return [
                'predmer' => true,
                'predmer_entry' => true,
                'predmer_role' => $role,
                'predmer_sum_combined' => $hasBothSplitCols,
                'predmer_cena' => $combined,
                'predmer_ukupno' => $ukupno,
                'predmer_part_cena' => $partCena,
                'display_text' => $partCena !== null ? \App\Support\OfferPriceFormat::format($partCena, $format) : '',
                'fi_label' => $entered !== null ? $fiLabel : '',
                'fi_split' => null,
                'recalc_lines' => $recalcLines,
                'composed' => [
                    'cena' => $combined,
                    'ukupno' => $ukupno,
                    'margin_percent' => $margin,
                ],
            ];
        }

        $cena = $entered;
        $ukupno = ($entered !== null && $qty !== null) ? round($entered * $qty, 4) : null;
        if ($entered !== null && $margin !== null) {
            $priced = $this->totalFromMarginedUnit($comparison, $entered, $qty, true, $margin);
            $cena = $priced['cena'];
            $ukupno = $priced['ukupno'];
        }
        $line->update([
            'predmer_cena' => $cena,
            'predmer_ukupno' => $ukupno,
        ]);
        $this->writePredmerGridPrices($comparison, [[
            'line' => $line,
            'cena' => $cena,
            'ukupno' => $ukupno,
            'clear_cena' => $cena === null,
            'write_roles' => ['cena'],
        ]]);
        $this->storePredmerColumnEdit($comparison, $line, $cena, $ukupno, $entered, $margin);

        $recalcLines = [];
        if ($entered !== null && $margin !== null) {
            $recalcLines[] = [
                'role' => 'Predmer',
                'label' => 'Unos u ćeliju',
                'unit' => $entered,
                'fi' => $margin,
                'out' => $cena,
            ];
        }

        return [
            'predmer' => true,
            'predmer_entry' => true,
            'predmer_role' => 'cena',
            'predmer_cena' => $cena,
            'predmer_ukupno' => $ukupno,
            'display_text' => $cena !== null ? \App\Support\OfferPriceFormat::format($cena, $format) : '',
            'fi_label' => $entered !== null ? $fiLabel : '',
            'fi_split' => null,
            'recalc_lines' => $recalcLines,
            'composed' => [
                'cena' => $cena,
                'ukupno' => $ukupno,
                'margin_percent' => $margin,
            ],
        ];
    }

    /**
     * Upis cell_notes u light meta (bez teških Excel ključeva) — pouzdano u bazu.
     *
     * @param  array<string, mixed>|null  $savedNote
     */
    private function persistLightCellNote(
        OfferComparison $comparison,
        string $matchKey,
        string $cellKey,
        ?array $savedNote
    ): void {
        $comparison->refresh();
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $blobStore = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class);
        if ($blobStore->tableReady()) {
            $meta = $blobStore->stripHeavy($meta);
            $meta['sheet_blobs'] = 1;
        }
        $notes = is_array($meta['cell_notes'] ?? null) ? $meta['cell_notes'] : [];
        $rowNotes = is_array($notes[$matchKey] ?? null) ? $notes[$matchKey] : [];
        if ($savedNote === null) {
            unset($rowNotes[$cellKey]);
        } else {
            $rowNotes[$cellKey] = $savedNote;
        }
        if ($rowNotes === []) {
            unset($notes[$matchKey]);
        } else {
            $notes[$matchKey] = $rowNotes;
        }
        $meta['cell_notes'] = $notes;
        $comparison->update(['meta' => $meta]);
        $comparison->setAttribute('meta', $meta);
        $comparison->syncOriginalAttribute('meta');
    }

    /**
     * Poseban light-meta upis JC rad/materijal — blade uvek čita ovo za prikaz.
     */
    private function persistPredmerPartIzmena(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        string $role,
        ?float $cena,
        string $displayText
    ): void {
        $comparison->refresh();
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $blobStore = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class);
        if ($blobStore->tableReady()) {
            $meta = $blobStore->stripHeavy($meta);
            $meta['sheet_blobs'] = 1;
        }
        $map = is_array($meta['predmer_part_izmena'] ?? null) ? $meta['predmer_part_izmena'] : [];
        $lineKey = (string) $line->id;
        $row = is_array($map[$lineKey] ?? null) ? $map[$lineKey] : [];
        if ($displayText === '' && $cena === null) {
            unset($row[$role]);
        } else {
            $row[$role] = [
                'cena' => $cena,
                'text' => $displayText,
                'at' => now()->format('d.m.Y H:i'),
                'user_id' => (int) Auth::id(),
                'name' => (string) (Auth::user()?->name ?: 'Korisnik'),
            ];
        }
        if ($row === []) {
            unset($map[$lineKey]);
        } else {
            $map[$lineKey] = $row;
        }
        $meta['predmer_part_izmena'] = $map;
        $comparison->update(['meta' => $meta]);
        $comparison->setAttribute('meta', $meta);
        $comparison->syncOriginalAttribute('meta');
    }

    /**
     * Upis vrednosti u jednu ćeliju sheet bloba (bez hydrateAll cele sveske).
     */
    private function persistPartPriceInSheetBlob(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        int $columnIndex,
        string $formatted,
        ?float $numeric
    ): void {
        $blobStore = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class);
        if (! $blobStore->tableReady()) {
            $comparison->refresh();
            $meta = is_array($comparison->meta) ? $comparison->meta : [];
            $rows = is_array($meta['excel_grid_rows'] ?? null) ? $meta['excel_grid_rows'] : [];
            $row = is_array($rows[(string) $line->match_key] ?? null) ? $rows[(string) $line->match_key] : null;
            if (! is_array($row) || ! is_array($row['cells'] ?? null)) {
                return;
            }
            $cells = array_values($row['cells']);
            if (! array_key_exists($columnIndex, $cells)) {
                return;
            }
            $cells[$columnIndex] = $formatted;
            $row['cells'] = $cells;
            $rows[(string) $line->match_key] = $row;
            $meta['excel_grid_rows'] = $rows;
            $comparison->update(['meta' => $meta]);

            return;
        }

        $file = trim((string) ($line->source_file ?? ''));
        $sheet = trim((string) ($line->source_sheet ?? ''));
        $blob = \App\Models\OfferComparisonSheetBlob::query()
            ->where('offer_comparison_id', $comparison->id)
            ->where('source_file', $file)
            ->where('source_sheet', $sheet)
            ->first();
        if (! $blob) {
            return;
        }
        $payload = is_array($blob->payload) ? $blob->payload : [];
        $mk = (string) $line->match_key;
        $rows = is_array($payload['grid_rows'] ?? null) ? $payload['grid_rows'] : [];
        $row = is_array($rows[$mk] ?? null) ? $rows[$mk] : null;
        if (! is_array($row) || ! is_array($row['cells'] ?? null)) {
            return;
        }
        $cells = array_values($row['cells']);
        if (! array_key_exists($columnIndex, $cells)) {
            return;
        }
        $cells[$columnIndex] = $formatted;
        $row['cells'] = $cells;
        if (is_array($row['raw'] ?? null)) {
            $raw = array_values($row['raw']);
            $raw[$columnIndex] = $numeric;
            $row['raw'] = $raw;
        }
        $rows[$mk] = $row;
        $payload['grid_rows'] = $rows;
        $blob->payload = $payload;
        $blob->save();
    }

    /**
     * Cell key napomene na jediničnoj predmera (za FI izmenu — nikad b:N:jc).
     */
    private function predmerUnitNoteCellKey(OfferComparison $comparison, OfferComparisonLine $line): ?string
    {
        $index = $this->predmerColumnIndex($comparison, $line, 'cena');
        if ($index !== null) {
            return 'g:'.$index;
        }

        return 'p:cena';
    }

    /**
     * @return 'cena'|'cena_rad'|'cena_materijal'|null
     */
    private function predmerJcRoleForCell(OfferComparison $comparison, OfferComparisonLine $line, string $cellKey): ?string
    {
        if ($cellKey === 'p:cena') {
            return 'cena';
        }
        if (! preg_match('/^g:(\d+)$/', $cellKey, $match)) {
            return null;
        }
        $index = (int) $match[1];
        $grid = $this->excelGridForLine($comparison, $line);
        $headers = is_array($grid['headers'] ?? null) ? array_values($grid['headers']) : [];
        $label = \App\Support\PredmerHeaderColumns::scalarLabel($headers[$index] ?? '');
        $kind = $label !== '' ? \App\Support\PredmerHeaderColumns::kind($label) : '';
        // Zaglavlje rad/materijal ima prednost nad Postavkama koje su greškom mapirale „cena” na tu kolonu.
        if (in_array($kind, ['cena_rad', 'cena_materijal'], true)) {
            return $kind;
        }
        foreach (['cena_rad', 'cena_materijal', 'cena'] as $role) {
            if ($this->predmerColumnIndex($comparison, $line, $role) === $index) {
                return $role;
            }
        }

        return $kind === 'cena' ? 'cena' : null;
    }

    private function predmerPartUnitFromGridOrNote(OfferComparison $comparison, OfferComparisonLine $line, string $role): ?float
    {
        $index = $this->predmerColumnIndex($comparison, $line, $role);
        if ($index === null) {
            return null;
        }
        $rowNotes = is_array($comparison->meta['cell_notes'][(string) $line->match_key] ?? null)
            ? $comparison->meta['cell_notes'][(string) $line->match_key]
            : [];
        $noteText = trim((string) ($rowNotes['g:'.$index]['text'] ?? ''));
        if ($noteText !== '') {
            $fromNote = ManualCalcPrice::fromText($noteText) ?? LocalizedNumber::parse($noteText);
            if ($fromNote !== null) {
                return (float) $fromNote;
            }
        }

        return $this->gridNumberAt($comparison, $line, $index);
    }

    private function writeCellNoteDisplay(OfferComparison $comparison, string $matchKey, string $cellKey, string $text, string $fiLabel = ''): void
    {
        $fresh = $comparison->fresh();
        if (! $fresh) {
            return;
        }
        $meta = is_array($fresh->meta) ? $fresh->meta : [];
        $notes = is_array($meta['cell_notes'] ?? null) ? $meta['cell_notes'] : [];
        $rowNotes = is_array($notes[$matchKey] ?? null) ? $notes[$matchKey] : [];
        $note = is_array($rowNotes[$cellKey] ?? null) ? $rowNotes[$cellKey] : null;
        if (! is_array($note)) {
            return;
        }
        $note['text'] = $text;
        if ($fiLabel !== '') {
            $note['fi_label'] = $fiLabel;
        } else {
            unset($note['fi_label']);
        }
        $rowNotes[$cellKey] = $note;
        $notes[$matchKey] = $rowNotes;
        $meta['cell_notes'] = $notes;
        $fresh->update(['meta' => $meta]);
        $comparison->setAttribute('meta', $fresh->meta);
    }

    private function storePredmerColumnEdit(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        ?float $cena,
        ?float $ukupno,
        ?float $unit = null,
        ?float $margin = null
    ): void {
        $comparison->refresh();
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $map = is_array($meta['predmer_jc_izmena'] ?? null) ? $meta['predmer_jc_izmena'] : [];
        $key = (string) $line->id;
        if ($cena === null) {
            unset($map[$key]);
        } else {
            $row = [
                'cena' => $cena,
                'ukupno' => $ukupno,
                'source' => 'objedinjeno',
            ];
            if ($unit !== null && $margin !== null) {
                $row['unit'] = $unit;
                $row['margin_percent'] = $margin;
            }
            $map[$key] = $row;
        }
        $meta['predmer_jc_izmena'] = $map;
        $comparison->update(['meta' => $meta]);
    }

    private function saneQuantity(?float $qty): ?float
    {
        if ($qty === null || ! is_finite($qty) || abs($qty) >= 1e8) {
            return null;
        }

        return $qty;
    }

    private function predmerQuantity(OfferComparison $comparison, OfferComparisonLine $line): ?float
    {
        // Izmena količine (cell_notes) ima prednost nad originalom u gridu.
        $qtyIndex = $this->predmerColumnIndex($comparison, $line, 'kolicina');
        $rowNotes = is_array($comparison->meta['cell_notes'][(string) $line->match_key] ?? null)
            ? $comparison->meta['cell_notes'][(string) $line->match_key]
            : [];
        $noteKeys = [];
        if ($qtyIndex !== null) {
            $noteKeys[] = 'g:'.$qtyIndex;
        }
        $noteKeys[] = 'p:kolicina';
        $noteKeys[] = 'p:kol';
        foreach ($noteKeys as $noteKey) {
            $noteText = trim((string) ($rowNotes[$noteKey]['text'] ?? ''));
            if ($noteText === '') {
                continue;
            }
            $fromNote = $this->saneQuantity(LocalizedNumber::parse($noteText) ?? ManualCalcPrice::fromText($noteText));
            if ($fromNote !== null) {
                return $fromNote;
            }
        }
        if ($line->predmer_kolicina !== null && $line->predmer_kolicina !== '') {
            $stored = $this->saneQuantity((float) $line->predmer_kolicina);
            if ($stored !== null) {
                return $stored;
            }
        }
        $fromGrid = $this->saneQuantity($this->gridNumberAt($comparison, $line, $qtyIndex));
        if ($fromGrid !== null) {
            return $fromGrid;
        }
        $guessed = $this->guessQtyFromGridRow($comparison, $line);
        if ($guessed !== null) {
            return $guessed;
        }

        return null;
    }

    /**
     * Tihi backfill: Excel ćelije već imaju JM+količinu, a line.jm / predmer_kolicina su null
     * → isObradaPosition false → pečat/ručna/Excel ponuda ih „ne vide”. Popuni DB iz grida.
     *
     * @param  \Illuminate\Support\Collection<int, OfferComparisonLine>|iterable<int, OfferComparisonLine>  $lines
     */
    private function backfillObradaPositionsFromGrid(OfferComparison $comparison, iterable $lines): int
    {
        $updated = 0;
        $lineList = [];
        foreach ($lines as $line) {
            if ($line instanceof OfferComparisonLine) {
                $lineList[] = $line;
            }
        }

        foreach ($lineList as $line) {
            $line->setRelation('comparison', $comparison);
            if (! $line->in_predmer) {
                continue;
            }
            if ($comparison->sheetExcludedFromObrada($line->source_file, $line->source_sheet)) {
                continue;
            }
            if (! $this->lineHasObradaOpis($line, $comparison)) {
                continue;
            }

            $jm = $this->resolveObradaJm($comparison, $line);
            $qty = $this->predmerQuantity($comparison, $line);
            if ($jm === null || $jm === '' || $qty === null) {
                continue;
            }

            $jm = mb_substr($jm, 0, 64);
            $sameJm = trim((string) ($line->jm ?? '')) === $jm;
            $sameQty = $line->predmer_kolicina !== null && $line->predmer_kolicina !== ''
                && abs((float) $line->predmer_kolicina - (float) $qty) < 0.0001;
            if (! $sameJm || ! $sameQty) {
                $cena = ($line->predmer_cena !== null && $line->predmer_cena !== '')
                    ? (float) $line->predmer_cena
                    : null;
                $ukupno = ($cena !== null) ? round((float) $qty * $cena, 4) : $line->predmer_ukupno;
                $line->update([
                    'jm' => $jm,
                    'predmer_kolicina' => $qty,
                    'predmer_ukupno' => $ukupno,
                ]);
                $updated++;
            }
        }

        return $updated;
    }

    /**
     * JM+količina za poziciju: ako postoji red „Obračun…” ispod, uzmi ODATLE (grid/DB).
     * Opisni red često ima pogrešan broj u drugoj koloni (100 umesto 1,00).
     *
     * @param  OfferComparisonLine|null  $obracunOut
     * @return array{jm: ?string, qty: ?float}
     */
    private function resolvePositionJmAndQty(
        OfferComparison $comparison,
        OfferComparisonLine $position,
        ?OfferComparisonLine &$obracunOut = null
    ): array {
        $obracun = $this->adjacentObracunLine($comparison, $position);
        $obracunOut = $obracun;

        if ($obracun) {
            $jm = $this->resolveObradaJm($comparison, $obracun);
            $qty = $this->predmerQuantity($comparison, $obracun);
            if ($jm === null || $jm === '') {
                $jm = $this->resolveObradaJm($comparison, $position);
            }
            if ($qty === null) {
                $qty = $this->predmerQuantity($comparison, $position);
            }

            return ['jm' => $jm, 'qty' => $qty];
        }

        return [
            'jm' => $this->resolveObradaJm($comparison, $position),
            'qty' => $this->predmerQuantity($comparison, $position),
        ];
    }

    /**
     * Prava pozicija ima šifru ili opis (ne prazan nosač).
     */
    private function lineHasObradaOpis(OfferComparisonLine $line, ?OfferComparison $comparison = null): bool
    {
        if (trim((string) ($line->sifra ?? '')) !== '') {
            return true;
        }
        $opis = $this->resolveObradaOpis($line, $comparison);

        return $opis !== '';
    }

    /**
     * Opis je obično već u liniji, ali kod ručnih kalkulacija može ostati samo
     * u Excel grid ćeliji dok se pozicija ne osveži iz grida.
     */
    private function resolveObradaOpis(OfferComparisonLine $line, ?OfferComparison $comparison = null): string
    {
        $opis = trim((string) ($line->opis ?? ''));
        if ($opis !== '') {
            return $opis;
        }

        if (! $comparison && $line->relationLoaded('comparison')) {
            $comparison = $line->comparison;
        }
        if (! $comparison) {
            return '';
        }
        foreach ($this->headerIndexesForKind($comparison, $line, 'opis') as $index) {
            $fromGrid = trim((string) ($this->gridTextAt($comparison, $line, $index) ?? ''));
            if ($fromGrid !== '') {
                return $fromGrid;
            }
        }

        return '';
    }

    private function clearObracunCarrierFields(OfferComparisonLine $obracun): void
    {
        if ($obracun->jm === null && ($obracun->predmer_kolicina === null || $obracun->predmer_kolicina === '')) {
            return;
        }
        $obracun->update([
            'jm' => null,
            'predmer_kolicina' => null,
            'predmer_ukupno' => null,
        ]);
    }

    /**
     * Za pozicije koje već imaju JM/kol: očisti susedni Obračun nosač da ne duplira obradu.
     *
     * @param  list<OfferComparisonLine>  $lines
     */
    private function clearObracunCarriersForLines(OfferComparison $comparison, array $lines): int
    {
        $cleared = 0;
        foreach ($lines as $line) {
            if (! $line->in_predmer || ! $line->isObradaPosition()) {
                continue;
            }
            if ($this->lineLooksLikeObracun($comparison, $line)) {
                $this->clearObracunCarrierFields($line);
                $cleared++;
                continue;
            }
            $obracun = $this->adjacentObracunLine($comparison, $line);
            if ($obracun && (int) $obracun->id !== (int) $line->id) {
                $beforeJm = trim((string) ($obracun->jm ?? ''));
                $beforeQty = $obracun->predmer_kolicina;
                $this->clearObracunCarrierFields($obracun);
                if ($beforeJm !== '' || ($beforeQty !== null && $beforeQty !== '')) {
                    $cleared++;
                }
            }
        }

        return $cleared;
    }

    /**
     * Naslov grupe / red „ukupno” — bez JM+količine u gridu, ili opis jasno kaže ukupno.
     */
    private function lineLooksLikeNaslovOrUkupno(OfferComparison $comparison, OfferComparisonLine $line): bool
    {
        $jm = $this->resolveObradaJm($comparison, $line);
        $qty = $this->predmerQuantity($comparison, $line);
        if (($jm !== null && $jm !== '') || $qty !== null) {
            return false;
        }

        return trim((string) ($line->sifra ?? '')) === '';
    }

    /**
     * „Obračun po…” — u opisu ili u Excel ćelijama (često JM/količina samo tu).
     */
    private function lineLooksLikeObracun(OfferComparison $comparison, OfferComparisonLine $line): bool
    {
        $opis = trim((string) ($line->opis ?? ''));
        if ($opis !== '' && OfferComparisonLine::opisIsMeasurementClause($opis)) {
            return true;
        }
        $cells = $comparison->meta['excel_grid_rows'][(string) $line->match_key]['cells'] ?? null;
        if (! is_array($cells)) {
            return false;
        }
        foreach ($cells as $raw) {
            $text = $this->gridCellScalarText($raw);
            if ($text !== null && OfferComparisonLine::opisIsMeasurementClause($text)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prethodni red pozicije (opis/šifra) iznad reda „Obračun po…”.
     */
    private function previousPositionLine(OfferComparison $comparison, OfferComparisonLine $line): ?OfferComparisonLine
    {
        $query = OfferComparisonLine::query()
            ->where('offer_comparison_id', $comparison->id)
            ->where('in_predmer', true)
            ->where('sort_order', '<', (int) $line->sort_order)
            ->orderByDesc('sort_order')
            ->limit(3);
        if (trim((string) ($line->source_sheet ?? '')) !== '') {
            $query->where('source_sheet', $line->source_sheet);
        }
        if (trim((string) ($line->source_file ?? '')) !== '') {
            $query->where('source_file', $line->source_file);
        }
        foreach ($query->get() as $candidate) {
            if ($this->lineLooksLikeObracun($comparison, $candidate)) {
                continue;
            }

            return $candidate;
        }

        return null;
    }

    /**
     * Sledeći red „Obračun po…” (JM/količina odvojeni od opisa pozicije).
     * Gleda i grid tekst — opis u DB često ostane prazan.
     */
    private function adjacentObracunLine(OfferComparison $comparison, OfferComparisonLine $line): ?OfferComparisonLine
    {
        $query = OfferComparisonLine::query()
            ->where('offer_comparison_id', $comparison->id)
            ->where('in_predmer', true)
            ->where('sort_order', '>', (int) $line->sort_order)
            ->orderBy('sort_order')
            ->limit(3);
        if (trim((string) ($line->source_sheet ?? '')) !== '') {
            $query->where('source_sheet', $line->source_sheet);
        }
        if (trim((string) ($line->source_file ?? '')) !== '') {
            $query->where('source_file', $line->source_file);
        }
        foreach ($query->get() as $candidate) {
            // Samo eksplicitni „Obračun…” — inače se podpozicije (npr. Temelji samci) pogrešno obrišu.
            if ($this->lineLooksLikeObracun($comparison, $candidate)) {
                return $candidate;
            }

            return null;
        }

        return null;
    }

    /**
     * JM za uključivanje u obradu: napomena → line.jm → Excel JM kolona → heuristika ćelija.
     */
    private function resolveObradaJm(OfferComparison $comparison, OfferComparisonLine $line): ?string
    {
        $jmIndex = $this->predmerColumnIndex($comparison, $line, 'jm');
        $rowNotes = is_array($comparison->meta['cell_notes'][(string) $line->match_key] ?? null)
            ? $comparison->meta['cell_notes'][(string) $line->match_key]
            : [];
        $noteKeys = [];
        if ($jmIndex !== null) {
            $noteKeys[] = 'g:'.$jmIndex;
        }
        $noteKeys[] = 'p:jm';
        foreach ($noteKeys as $noteKey) {
            $noteText = trim((string) ($rowNotes[$noteKey]['text'] ?? ''));
            if ($noteText !== '' && ! preg_match('/^(jm|j\.?\s*m\.?|jedinica\s*mere)$/ui', $noteText)) {
                return mb_substr($noteText, 0, 64);
            }
        }
        $stored = trim((string) ($line->jm ?? ''));
        if ($stored !== '') {
            return mb_substr($stored, 0, 64);
        }
        $fromGrid = $this->gridTextAt($comparison, $line, $jmIndex);
        if ($this->isUsableJmText($fromGrid)) {
            return mb_substr((string) $fromGrid, 0, 64);
        }
        foreach ($this->headerIndexesForKind($comparison, $line, 'jm') as $idx) {
            $text = $this->gridTextAt($comparison, $line, $idx);
            if ($this->isUsableJmText($text)) {
                return mb_substr((string) $text, 0, 64);
            }
        }
        $guessed = $this->guessJmFromGridRow($comparison, $line);
        if ($guessed !== null) {
            return $guessed;
        }

        return null;
    }

    private function isUsableJmText(?string $text): bool
    {
        $text = trim((string) $text);
        if ($text === '' || preg_match('/^(jm|j\.?\s*m\.?|jedinica\s*mere)$/ui', $text) === 1) {
            return false;
        }

        return LocalizedNumber::parse($text) === null;
    }

    /**
     * @return list<int>
     */
    private function headerIndexesForKind(OfferComparison $comparison, OfferComparisonLine $line, string $kind): array
    {
        $grid = $this->excelGridForLine($comparison, $line);
        $headers = is_array($grid['headers'] ?? null) ? array_values($grid['headers']) : [];
        $hits = [];
        foreach ($headers as $index => $header) {
            $headerKind = \App\Support\PredmerHeaderColumns::kind(
                \App\Support\PredmerHeaderColumns::scalarLabel($header)
            );
            if ($headerKind === $kind) {
                $hits[] = (int) $index;
            }
        }

        return $hits;
    }

    private function guessJmFromGridRow(OfferComparison $comparison, OfferComparisonLine $line): ?string
    {
        $cells = $comparison->meta['excel_grid_rows'][(string) $line->match_key]['cells'] ?? null;
        if (! is_array($cells)) {
            return null;
        }
        $unitRe = '/^(kom|kom\.|m|m2|m²|m3|m³|kg|t|l|h|čas|sat|paušal|pausch|%|kompl\.?|m\s*2|m\s*3)$/ui';
        foreach (array_values($cells) as $raw) {
            $text = $this->gridCellScalarText($raw);
            if ($text !== null && preg_match($unitRe, $text) === 1) {
                return mb_substr($text, 0, 64);
            }
        }

        return null;
    }

    private function guessQtyFromGridRow(OfferComparison $comparison, OfferComparisonLine $line): ?float
    {
        foreach ($this->headerIndexesForKind($comparison, $line, 'kolicina') as $idx) {
            $fromCol = $this->saneQuantity($this->gridNumberAt($comparison, $line, $idx));
            if ($fromCol !== null) {
                return $fromCol;
            }
        }
        $cells = $comparison->meta['excel_grid_rows'][(string) $line->match_key]['cells'] ?? null;
        if (! is_array($cells)) {
            return null;
        }
        $jmIndexes = array_flip($this->headerIndexesForKind($comparison, $line, 'jm'));
        $skipKinds = ['cena', 'cena_rad', 'cena_materijal', 'ukupno', 'opis', 'sifra'];
        $grid = $this->excelGridForLine($comparison, $line);
        $headers = is_array($grid['headers'] ?? null) ? array_values($grid['headers']) : [];
        foreach (array_values($cells) as $index => $raw) {
            if (isset($jmIndexes[$index])) {
                continue;
            }
            if (isset($headers[$index])) {
                $kind = \App\Support\PredmerHeaderColumns::kind(
                    \App\Support\PredmerHeaderColumns::scalarLabel($headers[$index])
                );
                if (in_array($kind, $skipKinds, true)) {
                    continue;
                }
            }
            $n = $this->saneQuantity($this->gridCellNumber($raw));
            if ($n !== null) {
                return $n;
            }
        }

        return null;
    }

    private function gridCellScalarText(mixed $raw): ?string
    {
        if (is_array($raw)) {
            $parts = [];
            array_walk_recursive($raw, function ($item) use (&$parts) {
                if (is_string($item) || is_numeric($item)) {
                    $text = trim((string) $item);
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                }
            });
            $raw = trim(implode(' ', $parts));
        }
        $text = trim(is_scalar($raw) ? (string) $raw : '');

        return $text !== '' ? $text : null;
    }

    private function gridTextAt(OfferComparison $comparison, OfferComparisonLine $line, ?int $index): ?string
    {
        if ($index === null) {
            return null;
        }
        $cells = $comparison->meta['excel_grid_rows'][(string) $line->match_key]['cells'] ?? null;
        if (! is_array($cells)) {
            return null;
        }
        $cells = array_values($cells);
        $raw = $cells[$index] ?? null;
        if (is_array($raw)) {
            $parts = [];
            array_walk_recursive($raw, function ($item) use (&$parts) {
                if (is_string($item) || is_numeric($item)) {
                    $text = trim((string) $item);
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                }
            });
            $raw = trim(implode(' ', $parts));
        }
        $text = trim(is_scalar($raw) ? (string) $raw : '');

        return $text !== '' ? $text : null;
    }

    private function predmerColumnIndex(OfferComparison $comparison, OfferComparisonLine $line, string $role): ?int
    {
        $grid = $this->excelGridForLine($comparison, $line);
        $headers = is_array($grid['headers'] ?? null) ? array_values($grid['headers']) : [];
        $accept = function (?int $index) use ($headers, $role): ?int {
            if ($index === null) {
                return null;
            }
            $i = (int) $index;
            if ($i < 0 || $i >= count($headers)) {
                return null;
            }
            $kind = \App\Support\PredmerHeaderColumns::kind(
                \App\Support\PredmerHeaderColumns::scalarLabel($headers[$i] ?? '')
            );
            // JC nikad u kolonu ukupno/količina/JM; ukupno nikad u JC kolonu.
            if (in_array($role, ['cena', 'cena_rad', 'cena_materijal'], true)
                && in_array($kind, ['ukupno', 'kolicina', 'jm', 'opis', 'isporuka'], true)) {
                return null;
            }
            if ($role === 'ukupno' && \App\Support\PredmerHeaderColumns::isUnitPriceKind($kind)) {
                return null;
            }
            if ($role === 'cena_rad' && $kind === 'cena_materijal') {
                return null;
            }
            if ($role === 'cena_materijal' && $kind === 'cena_rad') {
                return null;
            }

            return $i;
        };

        $choice = $this->valueColumnChoice($comparison, $line);
        $explicit = is_array($choice) && is_array($choice['explicit'] ?? null) ? $choice['explicit'] : [];
        $choiceKey = match ($role) {
            'cena' => 'cena',
            'cena_rad' => 'cena_rad',
            'cena_materijal' => 'cena_materijal',
            default => $role,
        };
        if (in_array($choiceKey, $explicit, true)
            && is_array($choice)
            && isset($choice[$choiceKey])
            && $choice[$choiceKey] !== ''
            && $choice[$choiceKey] !== null) {
            $hit = $accept((int) $choice[$choiceKey]);
            if ($hit !== null) {
                return $hit;
            }
        }
        $formula = is_array($comparison->meta['price_formula'] ?? null) ? $comparison->meta['price_formula'] : [];
        $formulaKey = match ($role) {
            'kolicina' => 'kolicina',
            'ukupno' => 'ukupno',
            'cena_rad' => 'jedinicna_rad',
            'cena_materijal' => 'jedinicna_materijal',
            'jm' => null,
            default => 'jedinicna',
        };
        $formulaLabel = $formulaKey === null ? '' : trim((string) ($formula[$formulaKey] ?? ''));
        if ($formulaLabel !== '' && $formulaLabel !== 'jedinicna_x_kolicina') {
            $wanted = $this->headerSlug($formulaLabel);
            foreach ($headers as $index => $header) {
                if ($wanted !== '' && $this->headerSlug($header) === $wanted) {
                    $hit = $accept((int) $index);
                    if ($hit !== null) {
                        return $hit;
                    }
                }
            }
        }

        if (is_array($choice) && isset($choice[$choiceKey]) && $choice[$choiceKey] !== '' && $choice[$choiceKey] !== null) {
            $hit = $accept((int) $choice[$choiceKey]);
            if ($hit !== null) {
                return $hit;
            }
        }
        if ($role === 'cena' && is_array($grid) && isset($grid['cena_index']) && $grid['cena_index'] !== '' && $grid['cena_index'] !== null) {
            $hit = $accept((int) $grid['cena_index']);
            if ($hit !== null) {
                return $hit;
            }
        }
        if ($role === 'ukupno' && is_array($grid) && isset($grid['ukupno_index']) && $grid['ukupno_index'] !== '' && $grid['ukupno_index'] !== null) {
            $hit = $accept((int) $grid['ukupno_index']);
            if ($hit !== null) {
                return $hit;
            }
        }

        $kind = match ($role) {
            'cena' => 'cena',
            'cena_rad' => 'cena_rad',
            'cena_materijal' => 'cena_materijal',
            default => $role,
        };
        foreach ($headers as $index => $header) {
            if (\App\Support\PredmerHeaderColumns::kind(\App\Support\PredmerHeaderColumns::scalarLabel($header)) === $kind) {
                $hit = $accept((int) $index);
                if ($hit !== null) {
                    return $hit;
                }
            }
        }

        return null;
    }

    private function dualJcMode(OfferComparison $comparison): string
    {
        $formula = is_array($comparison->meta['price_formula'] ?? null) ? $comparison->meta['price_formula'] : [];

        // Standard je jedna JC kolona; split samo eksplicitno.
        return trim((string) ($formula['dual_jc_mode'] ?? '')) === 'split' ? 'split' : 'merge';
    }

    /**
     * Jedinične cene rada/materijala (sa FI) za upis u predmer kolone.
     *
     * @return array{cena_rad: ?float, cena_materijal: ?float, combined: ?float}
     */
    private function dualJcPartsForLine(OfferComparison $comparison, OfferComparisonLine $line, ?float $combinedFallback = null): array
    {
        $comparison->loadMissing('bids');
        $margin = $this->appliedMarginPercent($comparison, $line);
        $split = PredmerFiSplit::margins(
            is_array($comparison->meta) ? $comparison->meta : [],
            (int) $line->id,
            (int) ($line->selected_rad_bid_id ?? 0),
            (int) ($line->selected_materijal_bid_id ?? 0),
            $this->marginIsDefined($comparison) ? $this->marginPercent($comparison) : null
        );
        $cenaRad = $this->marginedSlotUnit(
            $comparison,
            $line,
            (int) ($line->selected_rad_bid_id ?? 0),
            $split['rad'] ?? $margin
        );
        $cenaMat = $this->marginedSlotUnit(
            $comparison,
            $line,
            (int) ($line->selected_materijal_bid_id ?? 0),
            $split['materijal'] ?? $margin
        );
        $combined = null;
        if ($cenaRad !== null || $cenaMat !== null) {
            $combined = (float) ($cenaRad ?? 0) + (float) ($cenaMat ?? 0);
        } elseif ($combinedFallback !== null) {
            $combined = $combinedFallback;
        }

        return [
            'cena_rad' => $cenaRad,
            'cena_materijal' => $cenaMat,
            'combined' => $combined,
        ];
    }

    private function marginedSlotUnit(OfferComparison $comparison, OfferComparisonLine $line, int $bidId, ?float $margin): ?float
    {
        $unit = $this->rawSlotUnit($comparison, $line, $bidId);
        if ($unit === null) {
            return null;
        }

        return $this->totalFromMarginedUnit($comparison, $unit, null, true, $margin)['cena'];
    }

    private function rawSlotUnit(OfferComparison $comparison, OfferComparisonLine $line, int $bidId): ?float
    {
        if ($bidId <= 0) {
            return null;
        }
        $comparison->loadMissing('bids');
        $bid = $comparison->bids->firstWhere('id', $bidId);
        if (! $bid instanceof OfferComparisonBid) {
            return null;
        }
        $unit = $this->jcIzmenaAmount($comparison, $line, $bidId);
        if ($unit === null) {
            $unit = $this->stampUnitPrice($comparison, $line, $bid);
        }

        return $unit;
    }

    /**
     * Stavke pregleda posle izmene izabrane jedinične: svaka izabrana ponuda jedan red.
     *
     * @return list<array{role: string, bid_id: int, label: string, unit: float|null, fi: float|null, out: float|null}>
     */
    private function recalcLinesPayload(OfferComparison $comparison, OfferComparisonLine $line): array
    {
        $comparison->loadMissing(['bids.partner']);
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $radId = (int) ($line->selected_rad_bid_id ?? 0);
        $matId = (int) ($line->selected_materijal_bid_id ?? 0);
        $fullId = (int) ($line->selected_bid_id ?? 0);
        $tep = $this->marginIsDefined($comparison) ? $this->marginPercent($comparison) : null;
        $split = PredmerFiSplit::margins($meta, (int) $line->id, $radId, $matId, $tep);
        $shared = $this->appliedMarginPercent($comparison, $line);
        $format = OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);

        $slots = [];
        if ($radId > 0 || $matId > 0) {
            if ($radId > 0) {
                $slots[] = ['role' => 'Rad', 'bid_id' => $radId, 'fi' => $split['rad'] ?? $shared];
            }
            if ($matId > 0) {
                $slots[] = ['role' => 'Materijal', 'bid_id' => $matId, 'fi' => $split['materijal'] ?? $shared];
            }
        } elseif ($fullId > 0) {
            $slots[] = ['role' => 'Cela', 'bid_id' => $fullId, 'fi' => $shared];
        }

        $rows = [];
        foreach ($slots as $slot) {
            $bid = $comparison->bids->firstWhere('id', $slot['bid_id']);
            $unit = $this->rawSlotUnit($comparison, $line, (int) $slot['bid_id']);
            $fi = $slot['fi'] !== null ? (float) $slot['fi'] : null;
            $out = ($unit !== null && $fi !== null)
                ? OfferPriceFormat::round($unit * (1 + ($fi / 100)), $format)
                : null;
            $rows[] = [
                'role' => $slot['role'],
                'bid_id' => (int) $slot['bid_id'],
                'label' => $bid instanceof OfferComparisonBid ? $bid->displayLabel() : ('Ponuda '.$slot['bid_id']),
                'unit' => $unit,
                'fi' => $fi,
                'out' => $out,
            ];
        }

        return $rows;
    }

    /**
     * Detalj na bedžu predmera samo kad rad i materijal imaju različit FI.
     *
     * @return array{rad: array{bid_id: int, label: string, unit: float|null, fi: float, out: float|null}, mat: array{bid_id: int, label: string, unit: float|null, fi: float, out: float|null}}|null
     */
    private function fiSplitPayload(OfferComparison $comparison, OfferComparisonLine $line): ?array
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $radId = (int) ($line->selected_rad_bid_id ?? 0);
        $matId = (int) ($line->selected_materijal_bid_id ?? 0);
        $margins = PredmerFiSplit::differingMargins(
            $meta,
            (int) $line->id,
            $radId,
            $matId,
            $this->marginIsDefined($comparison) ? $this->marginPercent($comparison) : null
        );
        if ($margins === null) {
            return null;
        }

        $comparison->loadMissing(['bids.partner']);
        $format = OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
        $pack = function (int $bidId, float $fi) use ($comparison, $line, $format): array {
            $bid = $comparison->bids->firstWhere('id', $bidId);
            $unit = $this->rawSlotUnit($comparison, $line, $bidId);
            $out = $unit !== null
                ? OfferPriceFormat::round($unit * (1 + ($fi / 100)), $format)
                : null;

            return [
                'bid_id' => $bidId,
                'label' => $bid instanceof OfferComparisonBid ? $bid->displayLabel() : ('Ponuda '.$bidId),
                'unit' => $unit,
                'fi' => $fi,
                'out' => $out,
            ];
        };

        return [
            'rad' => $pack($radId, $margins['rad']),
            'mat' => $pack($matId, $margins['materijal']),
        ];
    }

    private function gridNumberAt(OfferComparison $comparison, OfferComparisonLine $line, ?int $index): ?float
    {
        if ($index === null) {
            return null;
        }
        $cells = $comparison->meta['excel_grid_rows'][(string) $line->match_key]['cells'] ?? null;
        if (! is_array($cells)) {
            return null;
        }
        $cells = array_values($cells);

        return $this->gridCellNumber($cells[$index] ?? null);
    }

    private function gridCellNumber(mixed $raw): ?float
    {
        if (is_array($raw)) {
            $parts = [];
            array_walk_recursive($raw, function ($item) use (&$parts) {
                if (is_string($item) || is_numeric($item)) {
                    $text = trim((string) $item);
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                }
            });
            $raw = trim(implode(' ', $parts));
        }

        return LocalizedNumber::parse(is_scalar($raw) ? $raw : null);
    }

    private function isPredmerUnitPriceCell(OfferComparison $comparison, OfferComparisonLine $line, string $cellKey): bool
    {
        if ($cellKey === 'p:cena') {
            return true;
        }
        if (! preg_match('/^g:(\d+)$/', $cellKey, $match)) {
            return false;
        }

        $index = (int) $match[1];
        foreach (['cena', 'cena_rad', 'cena_materijal'] as $role) {
            if ($this->predmerColumnIndex($comparison, $line, $role) === $index) {
                return true;
            }
        }

        $choice = $this->valueColumnChoice($comparison, $line);
        $listed = is_array($choice) && is_array($choice['cena_indexes'] ?? null) ? $choice['cena_indexes'] : [];
        if (in_array($index, array_map('intval', $listed), true)) {
            return true;
        }

        $grid = $this->excelGridForLine($comparison, $line);
        $headers = is_array($grid['headers'] ?? null) ? array_values($grid['headers']) : [];
        $label = \App\Support\PredmerHeaderColumns::scalarLabel($headers[$index] ?? '');

        return $label !== '' && \App\Support\PredmerHeaderColumns::isUnitPriceKind(
            \App\Support\PredmerHeaderColumns::kind($label)
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function valueColumnChoice(OfferComparison $comparison, OfferComparisonLine $line): ?array
    {
        $key = trim((string) ($line->source_file ?? '')).'||'.trim((string) ($line->source_sheet ?? ''));
        $choice = $comparison->meta['value_columns'][$key] ?? null;

        return is_array($choice) ? $choice : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function excelGridForLine(OfferComparison $comparison, OfferComparisonLine $line): ?array
    {
        $grids = is_array($comparison->meta['excel_grids'] ?? null) ? $comparison->meta['excel_grids'] : [];
        if ($grids === []) {
            $grids = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class)->excelGridsOnly($comparison);
        }
        $file = trim((string) ($line->source_file ?? ''));
        $sheet = trim((string) ($line->source_sheet ?? ''));
        foreach ($grids as $grid) {
            if (! is_array($grid)) {
                continue;
            }
            if (trim((string) ($grid['file'] ?? '')) !== $file) {
                continue;
            }
            if (trim((string) ($grid['sheet'] ?? '')) !== $sheet
                && ExcelSheetCopy::shortSheet((string) ($grid['sheet'] ?? '')) !== ExcelSheetCopy::shortSheet($sheet)) {
                continue;
            }

            return $grid;
        }

        return null;
    }

    private function writePredmerGridPrice(OfferComparison $comparison, OfferComparisonLine $line, ?float $cena, ?float $ukupno): void
    {
        $this->writePredmerGridPrices($comparison, [[
            'line' => $line,
            'cena' => $cena,
            'ukupno' => $ukupno,
        ]]);
    }

    /**
     * Payload za upis svih aktivnih JC kolona predmera (rad / materijal / objedinjeno) + ukupno.
     *
     * @return array{
     *     line: OfferComparisonLine,
     *     cena?: ?float,
     *     ukupno?: ?float,
     *     cena_rad?: ?float,
     *     cena_materijal?: ?float,
     *     write_roles?: list<string>,
     *     clear_roles?: list<string>
     * }
     */
    private function gridPriceWriteForSelectedLine(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        ?float $fallbackCena,
        ?float $fallbackUkupno,
        ?string $preferredSlot = null,
        ?float $stampedPartCena = null
    ): array {
        $line->refresh();
        $radId = (int) ($line->selected_rad_bid_id ?? 0);
        $matId = (int) ($line->selected_materijal_bid_id ?? 0);
        $fullId = (int) ($line->selected_bid_id ?? 0);
        $hasRadCol = $this->predmerColumnIndex($comparison, $line, 'cena_rad') !== null;
        $hasMatCol = $this->predmerColumnIndex($comparison, $line, 'cena_materijal') !== null;
        $hasCombinedCol = $this->predmerColumnIndex($comparison, $line, 'cena') !== null;
        $qty = $this->predmerQuantity($comparison, $line);

        $write = [
            'line' => $line,
            'ukupno' => $fallbackUkupno,
        ];
        $roles = [];

        if ($radId > 0 || $matId > 0) {
            $parts = $this->dualJcPartsForLine($comparison, $line, $fallbackCena);
            // Pečat upravo ove uloge: koristi pečatiranu izlaznu za taj deo.
            if ($stampedPartCena !== null) {
                if ($preferredSlot === 'rad' && $radId > 0) {
                    $parts['cena_rad'] = $stampedPartCena;
                } elseif ($preferredSlot === 'materijal' && $matId > 0) {
                    $parts['cena_materijal'] = $stampedPartCena;
                }
                if (($parts['cena_rad'] ?? null) !== null || ($parts['cena_materijal'] ?? null) !== null) {
                    $parts['combined'] = (float) ($parts['cena_rad'] ?? 0) + (float) ($parts['cena_materijal'] ?? 0);
                }
            }

            if ($hasRadCol && ($parts['cena_rad'] ?? null) !== null && $radId > 0) {
                $write['cena_rad'] = $parts['cena_rad'];
                $roles[] = 'cena_rad';
            }
            if ($hasMatCol && ($parts['cena_materijal'] ?? null) !== null && $matId > 0) {
                $write['cena_materijal'] = $parts['cena_materijal'];
                $roles[] = 'cena_materijal';
            }

            $combined = $parts['combined'] ?? $fallbackCena;
            $bothSelected = $radId > 0 && $matId > 0;
            if ($hasCombinedCol && $combined !== null && ($bothSelected || (! $hasRadCol && ! $hasMatCol) || $fullId > 0)) {
                $write['cena'] = $combined;
                $roles[] = 'cena';
            } elseif ($hasCombinedCol && ! $hasRadCol && ! $hasMatCol && $fallbackCena !== null) {
                $write['cena'] = $fallbackCena;
                $roles[] = 'cena';
            } elseif ($hasCombinedCol && $radId > 0 && ! $hasRadCol && ($parts['cena_rad'] ?? null) !== null) {
                // Nema kolone rada — izabrani rad ide u objedinjenu JC.
                $write['cena'] = $parts['cena_rad'];
                $roles[] = 'cena';
            } elseif ($hasCombinedCol && $matId > 0 && ! $hasMatCol && ($parts['cena_materijal'] ?? null) !== null) {
                $write['cena'] = $parts['cena_materijal'];
                $roles[] = 'cena';
            }

            $unitForTotal = $write['cena'] ?? ($bothSelected ? $combined : ($write['cena_rad'] ?? $write['cena_materijal'] ?? $fallbackCena));
            if ($unitForTotal !== null && $qty !== null) {
                $write['ukupno'] = round((float) $unitForTotal * $qty, 4);
            }
            if ($roles !== []) {
                $write['write_roles'] = $roles;
            }

            return $write;
        }

        // Objedinjena / RM selekcija — upiši glavnu JC (+ ukupno).
        if ($fallbackCena !== null) {
            $write['cena'] = $fallbackCena;
            $roles[] = 'cena';
        }
        if ($roles !== []) {
            $write['write_roles'] = $roles;
        }

        return $write;
    }

    /**
     * @param  list<array{line: OfferComparisonLine, cena: ?float, ukupno: ?float, cena_rad?: ?float, cena_materijal?: ?float}>  $prices
     */
    private function writePredmerGridPrices(OfferComparison $comparison, array $prices): void
    {
        if ($prices === []) {
            return;
        }

        $comparison->refresh();
        $blobStore = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class);
        $blobStore->hydrateAll($comparison);
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $grids = is_array($meta['excel_grid_rows'] ?? null) ? $meta['excel_grid_rows'] : [];
        $format = OfferPriceFormat::normalize($meta['price_format'] ?? null);
        $dualMode = $this->dualJcMode($comparison);
        $changed = false;
        foreach ($prices as $price) {
            $line = $price['line'];
            $row = $grids[(string) $line->match_key] ?? null;
            if (! is_array($row) || ! is_array($row['cells'] ?? null)) {
                continue;
            }

            $cells = array_values($row['cells']);
            $touchCena = array_key_exists('cena', $price)
                || array_key_exists('cena_rad', $price)
                || array_key_exists('cena_materijal', $price)
                || ! empty($price['clear_cena']);
            $parts = null;
            $hasSplitSlot = (int) ($line->selected_rad_bid_id ?? 0) > 0
                || (int) ($line->selected_materijal_bid_id ?? 0) > 0;
            if ($touchCena && ($hasSplitSlot || array_key_exists('cena_rad', $price) || array_key_exists('cena_materijal', $price))) {
                $parts = [
                    'cena_rad' => array_key_exists('cena_rad', $price) ? $price['cena_rad'] : null,
                    'cena_materijal' => array_key_exists('cena_materijal', $price) ? $price['cena_materijal'] : null,
                    'combined' => $price['cena'] ?? null,
                ];
                if (! array_key_exists('cena_rad', $price) || ! array_key_exists('cena_materijal', $price)) {
                    $resolved = $this->dualJcPartsForLine($comparison, $line, $price['cena'] ?? null);
                    if (! array_key_exists('cena_rad', $price)) {
                        $parts['cena_rad'] = $resolved['cena_rad'];
                    }
                    if (! array_key_exists('cena_materijal', $price)) {
                        $parts['cena_materijal'] = $resolved['cena_materijal'];
                    }
                    if (($parts['combined'] ?? null) === null) {
                        $parts['combined'] = $resolved['combined'];
                    }
                }
            }

            $radIndex = $this->predmerColumnIndex($comparison, $line, 'cena_rad');
            $matIndex = $this->predmerColumnIndex($comparison, $line, 'cena_materijal');
            $cenaIndex = $this->predmerColumnIndex($comparison, $line, 'cena');
            $ukupnoIndex = $this->predmerColumnIndex($comparison, $line, 'ukupno');
            $excelGrid = $this->excelGridForLine($comparison, $line);
            $gridHeaders = is_array($row['headers'] ?? null)
                ? array_values($row['headers'])
                : (is_array($excelGrid['headers'] ?? null) ? array_values($excelGrid['headers']) : []);
            $headerKindAt = static function (?int $index) use ($gridHeaders): string {
                if ($index === null || ! array_key_exists($index, $gridHeaders)) {
                    return 'other';
                }

                return \App\Support\PredmerHeaderColumns::kind(
                    \App\Support\PredmerHeaderColumns::scalarLabel($gridHeaders[$index] ?? '')
                );
            };
            // Sudar mapiranja: jedinična ne sme u kolonu ukupno (i obrnuto).
            if ($cenaIndex !== null && $ukupnoIndex !== null && (int) $cenaIndex === (int) $ukupnoIndex) {
                if ($headerKindAt($cenaIndex) === 'ukupno') {
                    $cenaIndex = null;
                } else {
                    $ukupnoIndex = null;
                }
            }
            if ($radIndex !== null && $ukupnoIndex !== null && (int) $radIndex === (int) $ukupnoIndex) {
                $radIndex = $headerKindAt($radIndex) === 'ukupno' ? null : $radIndex;
                if ($radIndex !== null) {
                    $ukupnoIndex = null;
                }
            }
            if ($matIndex !== null && $ukupnoIndex !== null && (int) $matIndex === (int) $ukupnoIndex) {
                $matIndex = $headerKindAt($matIndex) === 'ukupno' ? null : $matIndex;
                if ($matIndex !== null) {
                    $ukupnoIndex = null;
                }
            }
            $writeCombined = $parts['combined'] ?? ($price['cena'] ?? null);
            $sheetChoice = $this->valueColumnChoice($comparison, $line);
            $sheetExplicit = is_array($sheetChoice) && is_array($sheetChoice['explicit'] ?? null) ? $sheetChoice['explicit'] : [];
            $sheetSplit = in_array('cena_rad', $sheetExplicit, true) && in_array('cena_materijal', $sheetExplicit, true);
            // write_roles: samo te kolone (npr. izbor jedne JC u ponudi). Null = sve aktivne.
            $writeRoles = is_array($price['write_roles'] ?? null) ? $price['write_roles'] : null;
            $allowRole = static function (string $role) use ($writeRoles): bool {
                return $writeRoles === null || in_array($role, $writeRoles, true);
            };
            // Dozvoli upis u rad/mat i kad nema obe kolone (npr. samo JC materijala).
            $explicitPartWrite = is_array($writeRoles)
                && (
                    (in_array('cena_rad', $writeRoles, true) && $radIndex !== null)
                    || (in_array('cena_materijal', $writeRoles, true) && $matIndex !== null)
                );
            // Samo rad/mat bez 'cena' u write_roles → ne diraj objedinjenu JC.
            $onlyPartWrite = $explicitPartWrite && ! in_array('cena', $writeRoles ?? [], true);
            // Merge mode + postojeća kolona rad/mat: ipak upiši kad payload eksplicitno nosi te ključeve.
            $explicitKeyedPart = array_key_exists('cena_rad', $price) || array_key_exists('cena_materijal', $price);
            $canSplitWrite = $touchCena
                && $parts !== null
                && ($radIndex !== null || $matIndex !== null)
                && ($dualMode === 'split' || $sheetSplit || $explicitPartWrite || $explicitKeyedPart);
            if ($canSplitWrite) {
                $clearRoles = is_array($price['clear_roles'] ?? null) ? $price['clear_roles'] : [];
                if ($allowRole('cena_rad') && $radIndex !== null && array_key_exists($radIndex, $cells)) {
                    if (($parts['cena_rad'] ?? null) !== null) {
                        $cells[$radIndex] = OfferPriceFormat::format((float) $parts['cena_rad'], $format);
                    } elseif (in_array('cena_rad', $clearRoles, true)) {
                        $cells[$radIndex] = '';
                    }
                }
                if ($allowRole('cena_materijal') && $matIndex !== null && array_key_exists($matIndex, $cells)) {
                    if (($parts['cena_materijal'] ?? null) !== null) {
                        $cells[$matIndex] = OfferPriceFormat::format((float) $parts['cena_materijal'], $format);
                    } elseif (in_array('cena_materijal', $clearRoles, true)) {
                        $cells[$matIndex] = '';
                    }
                }
                // Glavna JC kolona (ako nije ista kao rad/mat) dobija zbir — osim eksplicitnog upisa samo rad/mat.
                if ($allowRole('cena')
                    && ! $onlyPartWrite
                    && $cenaIndex !== null
                    && array_key_exists($cenaIndex, $cells)
                    && $cenaIndex !== $radIndex
                    && $cenaIndex !== $matIndex) {
                    if ($writeCombined !== null) {
                        $cells[$cenaIndex] = OfferPriceFormat::format((float) $writeCombined, $format);
                    } elseif (! empty($price['clear_cena'])) {
                        $cells[$cenaIndex] = '';
                    }
                }
            } elseif ($touchCena) {
                // Merge ili nema podeljenih kolona: rad+materijal idu u jednu JC.
                // null cena ne briše kolonu — brisanje samo uz clear_cena (ručno brisanje JC).
                if ($cenaIndex !== null && array_key_exists($cenaIndex, $cells)) {
                    if ($writeCombined !== null) {
                        $cells[$cenaIndex] = OfferPriceFormat::format((float) $writeCombined, $format);
                    } elseif (! empty($price['clear_cena'])) {
                        $cells[$cenaIndex] = '';
                    } elseif (array_key_exists('cena', $price) && $price['cena'] !== null) {
                        $cells[$cenaIndex] = OfferPriceFormat::format((float) $price['cena'], $format);
                    }
                }
            }

            if ($ukupnoIndex !== null
                && array_key_exists($ukupnoIndex, $cells)
                && array_key_exists('ukupno', $price)
                && $ukupnoIndex !== $cenaIndex
                && $ukupnoIndex !== $radIndex
                && $ukupnoIndex !== $matIndex
                && $headerKindAt($ukupnoIndex) !== 'cena'
                && $headerKindAt($ukupnoIndex) !== 'cena_rad'
                && $headerKindAt($ukupnoIndex) !== 'cena_materijal') {
                $cells[$ukupnoIndex] = $price['ukupno'] === null ? '' : OfferPriceFormat::format($price['ukupno'], $format);
            }
            $row['cells'] = $cells;
            $grids[(string) $line->match_key] = $row;
            $changed = true;
        }

        if ($changed) {
            $meta['excel_grid_rows'] = $grids;
            $blobStore->writeMeta($comparison, $meta);
        }
    }

    /**
     * Ručno uneta JC već izabrane ponude postaje cena u predmeru (sa FI pri prikazu).
     */
    private function applyManualPriceToSelectedPredmer(OfferComparison $comparison, OfferComparisonLine $line, int $bidId, float $cena): void
    {
        $slot = $this->selectedSlotForBid($line, $bidId, $comparison);
        if ($slot === null) {
            return;
        }
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $notes = is_array($meta['cell_notes'] ?? null) ? $meta['cell_notes'] : [];
        $matchKey = (string) $line->match_key;
        $rowNotes = is_array($notes[$matchKey] ?? null) ? $notes[$matchKey] : [];
        $cellKey = 'b:'.$bidId.':jc';
        if (is_array($rowNotes[$cellKey] ?? null) && trim((string) ($rowNotes[$cellKey]['text'] ?? '')) !== '') {
            $formatted = rtrim(rtrim(number_format($cena, 4, '.', ''), '0'), '.');
            $nextNote = CellNoteHistory::apply(
                $rowNotes[$cellKey],
                $formatted,
                (int) Auth::id(),
                (string) (Auth::user()?->name ?: 'Korisnik'),
                now()->format('d.m.Y H:i')
            );
            if (is_array($nextNote)) {
                $rowNotes[$cellKey] = $nextNote;
                $notes[$matchKey] = $rowNotes;
                $meta['cell_notes'] = $notes;
                $comparison->meta = $meta;
            }
        }
        $this->storeJcIzmenaPick($comparison, $line, $bidId, $slot, true, $cena);
    }

    private function selectedSlotForBid(OfferComparisonLine $line, int $bidId, ?OfferComparison $comparison = null): ?string
    {
        if ($comparison !== null) {
            $slots = \App\Support\OfferPriceSlots::forLine($comparison, $line);
            if (in_array($bidId, $slots[\App\Support\OfferPriceSlots::SLOT_PUNA], true)) {
                return 'puna';
            }
            if (in_array($bidId, $slots[\App\Support\OfferPriceSlots::SLOT_RAD], true)) {
                return 'rad';
            }
            if (in_array($bidId, $slots[\App\Support\OfferPriceSlots::SLOT_MATERIJAL], true)) {
                return 'materijal';
            }

            return null;
        }

        return match (true) {
            (int) $line->selected_bid_id === $bidId => 'puna',
            (int) $line->selected_rad_bid_id === $bidId => 'rad',
            (int) $line->selected_materijal_bid_id === $bidId => 'materijal',
            default => null,
        };
    }

    private function slotForBidCellType(?string $type): string
    {
        return match ($type) {
            ListaPonuda::TIP_RAD => 'rad',
            ListaPonuda::TIP_MATERIJAL => 'materijal',
            default => 'puna',
        };
    }

    /**
     * Manual unit price on an already selected bid: new amount, then FI and total.
     *
     * @return array<string, mixed>
     */
    private function recalcSelectedPriceAfterNote(OfferComparison $comparison, OfferComparisonLine $line, string $cellKey, string $text): array
    {
        if (! preg_match('/^b:(\d+):jc(?:_rad|_mat)?$/', $cellKey, $match)) {
            return [];
        }
        $bidId = (int) $match[1];
        $slot = $this->selectedSlotForBid($line, $bidId, $comparison);
        if ($slot === null) {
            return [];
        }

        $comparison->refresh();
        $picks = is_array($comparison->meta['jc_izmena_pick'][(string) $line->id] ?? null)
            ? $comparison->meta['jc_izmena_pick'][(string) $line->id]
            : [];
        $usingIzmena = (int) ($picks[$slot] ?? 0) === $bidId;
        $amount = ManualCalcPrice::fromText($text) ?? LocalizedNumber::parse($text);
        if (! $usingIzmena && $amount === null) {
            return [];
        }

        $izmenaPick = $this->storeJcIzmenaPick($comparison, $line, $bidId, $slot, $amount !== null, $amount);
        try {
            $composedLine = $this->pricedLineForPredmer($comparison->fresh(['tender', 'bids']), $line->fresh());
        } catch (\Throwable $e) {
            report($e);
            $composedLine = $this->fallbackPricedLine($comparison, $line, $bidId, $amount);
        }

        $freshLine = $line->fresh();
        $freshComparison = $comparison->fresh(['bids.partner']);

        return [
            'recalculated' => true,
            'composed' => $composedLine,
            'fi_split' => $this->fiSplitPayload($freshComparison, $freshLine),
            'recalc_lines' => $this->recalcLinesPayload($freshComparison, $freshLine),
            'izmena_puna' => $izmenaPick['puna'] ?? null,
            'izmena_rad' => $izmenaPick['rad'] ?? null,
            'izmena_materijal' => $izmenaPick['materijal'] ?? null,
        ];
    }

    /**
     * Posle izmene JC na pečatiranoj poziciji: osveži zamrznutu izlaznu cenu (inače UI ostane na starom pečatu).
     *
     * @return array{cena: float, ukupno: float|null, margin_percent: float}|null
     */
    private function refreshPecatSnapshotForLine(OfferComparison $comparison, OfferComparisonLine $line, float $unit): ?array
    {
        $lineId = (string) $line->id;
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $map = is_array($meta['pecat_linije'] ?? null) ? $meta['pecat_linije'] : [];
        $pecat = is_array($map[$lineId] ?? null) ? $map[$lineId] : null;
        if ($pecat === null) {
            return null;
        }
        $pecatBid = (int) ($pecat['bid_id'] ?? 0);
        $selected = array_filter([
            (int) ($line->selected_bid_id ?? 0),
            (int) ($line->selected_rad_bid_id ?? 0),
            (int) ($line->selected_materijal_bid_id ?? 0),
        ]);
        if ($pecatBid <= 0 || ! in_array($pecatBid, $selected, true)) {
            return null;
        }

        $margin = isset($pecat['margin_percent'])
            ? round((float) $pecat['margin_percent'], 4)
            : $this->marginPercent($comparison);
        $qty = $this->quantityForTotal($comparison, $line, null);
        $format = OfferPriceFormat::normalize($meta['price_format'] ?? null);
        $priced = StampPrice::apply($unit, $margin, $qty, $format);
        $map[$lineId] = array_merge($pecat, [
            'cena' => $priced['cena'],
            'ukupno' => $priced['ukupno'],
            'margin_percent' => $margin,
            'at' => now()->toIso8601String(),
            'source' => 'izmena_posle_pecata',
        ]);
        $meta['pecat_linije'] = $map;
        $comparison->update(['meta' => $meta]);

        return [
            'cena' => $priced['cena'],
            'ukupno' => $priced['ukupno'],
            'margin_percent' => $margin,
        ];
    }

    /**
     * FI and total for this line only, without loading the full predmer.
     *
     * @return array{source_bid_id: int|null, cena: float|null, ukupno: float|null, margin_percent: float}
     */
    private function pricedLineForPredmer(OfferComparison $comparison, OfferComparisonLine $line): array
    {
        $line->load('values');
        $comparison->setRelation('lines', collect([$line]));
        $comparison->loadMissing(['bids', 'tender']);
        $composed = app(OfferComparisonComposer::class)->compose($comparison);
        $composedLine = collect($composed['lines'])->firstWhere('line_id', (int) $line->id);
        $rawCena = is_array($composedLine) && ($composedLine['cena'] ?? null) !== null && $composedLine['cena'] !== ''
            ? (float) $composedLine['cena']
            : null;
        $cena = $rawCena;
        $ukupno = is_array($composedLine) && ($composedLine['ukupno'] ?? null) !== null && $composedLine['ukupno'] !== ''
            ? (float) $composedLine['ukupno']
            : null;
        $sourceBidId = is_array($composedLine) && ! empty($composedLine['source_bid_id'])
            ? (int) $composedLine['source_bid_id']
            : null;
        $lineMargin = $sourceBidId !== null ? $this->appliedMarginPercent($comparison, $line) : null;
        $qty = $this->quantityForTotal($comparison, $line, is_array($composedLine) ? $composedLine : null);
        $nultaUk = ($rawCena !== null && $qty !== null) ? round($rawCena * $qty, 4) : null;

        return [
            'source_bid_id' => $sourceBidId,
            'cena' => $rawCena,
            'ukupno' => $nultaUk,
            'nulta_cena' => $rawCena,
            'nulta_ukupno' => $nultaUk,
            'nulta_sa_fi' => \App\Support\NultaKalkulacija::withFi($rawCena, $lineMargin),
            'nulta_fi' => $lineMargin,
            'margin_percent' => $lineMargin,
        ];
    }

    /**
     * @return array{source_bid_id: int, cena: float|null, ukupno: float|null, margin_percent: float}
     */
    private function fallbackPricedLine(OfferComparison $comparison, OfferComparisonLine $line, int $bidId, ?float $amount): array
    {
        $priced = $this->totalFromMarginedUnit(
            $comparison,
            $amount,
            $this->quantityForTotal($comparison, $line, null),
            true
        );

        return [
            'source_bid_id' => $bidId,
            'cena' => $priced['cena'],
            'ukupno' => $priced['ukupno'],
            'margin_percent' => $priced['margin_percent'],
        ];
    }

    /**
     * FI applies to the unit price. Total is selected quantity × that unit price.
     *
     * @return array{cena: float|null, ukupno: float|null, margin_percent: float}
     */
    private function totalFromMarginedUnit(
        OfferComparison $comparison,
        ?float $unit,
        ?float $qty,
        bool $selectedOffer,
        ?float $marginOverride = null
    ): array {
        $margin = $marginOverride !== null ? round($marginOverride, 4) : $this->marginPercent($comparison);
        $apply = $selectedOffer && ($marginOverride !== null || $this->marginIsDefined($comparison));
        $cena = $unit;
        if ($apply && $unit !== null) {
            $factor = 1 + ($margin / 100);
            $cena = OfferPriceFormat::round($unit * $factor, OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null));
        }

        return [
            'cena' => $cena,
            'ukupno' => ($cena !== null && $qty !== null) ? round($qty * $cena, 4) : null,
            'margin_percent' => $margin,
        ];
    }

    /**
     * FI used for this line: pečat, then FI sačuvan pri izboru, then TEP 0.
     */
    private function appliedMarginPercent(OfferComparison $comparison, OfferComparisonLine $line): ?float
    {
        return \App\Support\NultaKalkulacija::percent($comparison, (int) $line->id);
    }

    private function rememberIzborFi(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        ?float $margin,
        ?string $slot = null,
        ?int $bidId = null
    ): void {
        $comparison->refresh();
        $line->refresh();
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $map = is_array($meta['izbor_fi'] ?? null) ? $meta['izbor_fi'] : [];
        $key = (string) $line->id;
        if ($margin === null) {
            unset($map[$key]);
        } else {
            $prev = is_array($map[$key] ?? null) ? $map[$key] : [];
            $map[$key] = [
                'margin_percent' => round($margin, 4),
                'at' => now()->toIso8601String(),
                'source' => 'izbor',
                'slots' => PredmerFiSplit::recordSelection(
                    $prev,
                    $slot,
                    (int) ($bidId ?? 0),
                    $margin,
                    (int) ($line->selected_rad_bid_id ?? 0),
                    (int) ($line->selected_materijal_bid_id ?? 0)
                ),
            ];
        }
        $meta['izbor_fi'] = $map;
        $comparison->update(['meta' => $meta]);
    }

    /**
     * @param  array<string, mixed>|null  $composedLine
     */
    private function quantityForTotal(OfferComparison $comparison, OfferComparisonLine $line, ?array $composedLine): ?float
    {
        if (is_array($composedLine)) {
            $parts = is_array($composedLine['offer_qty_parts'] ?? null) ? $composedLine['offer_qty_parts'] : [];
            $multiIds = is_array($composedLine['source_bid_ids'] ?? null) ? $composedLine['source_bid_ids'] : [];
            // R+M ili više ponuda u istoj ulozi: JC je ponderisan na predmer → ukupno = JC × predmer.
            if (isset($parts['rad']) || isset($parts['materijal']) || count($multiIds) > 1) {
                $fromPredmer = $this->predmerQuantity($comparison, $line);
                if ($fromPredmer !== null) {
                    return $fromPredmer;
                }
            }
            if (($composedLine['qty_covered'] ?? null) !== null && $composedLine['qty_covered'] !== '') {
                return (float) $composedLine['qty_covered'];
            }
            if (($composedLine['kolicina'] ?? null) !== null && $composedLine['kolicina'] !== '') {
                return (float) $composedLine['kolicina'];
            }
        }

        return $this->predmerQuantity($comparison, $line);
    }

    public function updateDraftComment(
        Request $request,
        OfferComparison $comparison,
        OfferComparisonIzlaznaDraft $draft
    ) {
        $this->ensureTables();
        $this->ensureDraftTable();
        $this->abortUnlessCanEditObrada($comparison);
        abort_unless((int) $draft->offer_comparison_id === (int) $comparison->id, 404);
        abort_if($draft->isPublished(), 403, 'Objavljen draft se ne menja.');
        abort_unless(Schema::hasColumn('offer_comparison_izlazna_drafts', 'comment'), 503, 'Kolona comment nije kreirana — pokreni migracije.');

        $data = $request->validate([
            'comment' => 'nullable|string|max:5000',
        ]);

        $draft->update(['comment' => $data['comment'] ?? null]);
        $this->logPrep($comparison, 'komentar_pripreme', $data['comment'] ?? null, [
            'verzija' => (string) $draft->version_no,
        ]);

        return back()->with('success', 'Komentar pripreme je sačuvan.');
    }

    public function storeManualBid(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        $this->ensureBidTipColumns();

        $data = $request->validate([
            'label' => 'required|string|max:255',
            'poslovni_partner_id' => 'nullable|exists:poslovni_partners,id',
            'tip_angazovanja' => 'required|in:materijal,rad,radimaterijal',
            'idempotency_key' => 'nullable|string|min:16|max:64',
        ]);

        $label = trim((string) $data['label']);
        $duplicateExists = function () use ($comparison, $label): bool {
            return $comparison->bids()
                ->where('label', $label)
                ->get()
                ->contains(fn (OfferComparisonBid $bid) => $bid->isRucnaKalkulacija());
        };
        if ($duplicateExists()) {
            return back()
                ->withInput()
                ->with('error', 'Ručna kalkulacija sa oznakom „'.$label.'” već postoji.');
        }

        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if ($idempotencyKey !== '') {
            $idempCacheKey = 'oc-manual-bid-idemp:'.$comparison->id.':'.$idempotencyKey;
            if (! \Illuminate\Support\Facades\Cache::add($idempCacheKey, 1, now()->addMinutes(15))) {
                return redirect()
                    ->route('offer-comparison.show', $comparison)
                    ->with('success', 'Ponuda za ručnu kalkulaciju je već dodata. Osveži stranicu ako je još ne vidiš.');
            }
        }

        $lock = \Illuminate\Support\Facades\Cache::lock('oc-manual-bid-create:'.$comparison->id, 120);
        if (! $lock->get()) {
            return back()
                ->withInput()
                ->with('error', 'Dodavanje ručne kalkulacije je već u toku. Sačekaj ili osveži stranicu.');
        }

        try {
            if ($duplicateExists()) {
                return back()
                    ->withInput()
                    ->with('error', 'Ručna kalkulacija sa oznakom „'.$label.'” već postoji.');
            }

            // JM/količina često postoje u Excel ćelijama, ali još nisu upisani
            // u offer_comparison_lines. Dopuni ih pre nego što ručna kalkulacija
            // napravi svoje vrednosti, da stavke sa opisom + JM + količinom ne
            // ostanu označene kao „nije pozicija“.
            $blobStore = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class);
            $blobStore->hydrateAll($comparison);
            $comparison->refresh();
            $gridLines = $comparison->lines()->where('in_predmer', true)->get();
            $this->backfillObradaPositionsFromGrid($comparison, $gridLines);

            $maxOrder = (int) $comparison->bids()->max('sort_order');
            $bid = OfferComparisonBid::create([
                'offer_comparison_id' => $comparison->id,
                'poslovni_partner_id' => $data['poslovni_partner_id'] ?? null,
                'label' => $label,
                'tip_angazovanja' => $data['tip_angazovanja'],
                'drive_file_id' => null,
                'file_url' => null,
                'file_name' => null,
                'sort_order' => $maxOrder + 1,
                'meta' => [
                    'manual_entry' => true,
                    'rucna_kalkulacija' => true,
                ],
            ]);

            $predmerLines = $comparison->lines()->where('in_predmer', true)->get(['id', 'predmer_kolicina']);
            $now = now();
            $rows = [];
            foreach ($predmerLines as $line) {
                $rows[] = [
                    'offer_comparison_line_id' => $line->id,
                    'offer_comparison_bid_id' => $bid->id,
                    'status' => OfferComparisonLineValue::STATUS_OK,
                    'kolicina' => $line->predmer_kolicina,
                    'cena' => null,
                    'ukupno' => null,
                    'opis' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                OfferComparisonLineValue::insert($chunk);
            }

            $this->logPrep($comparison, 'rucna_ponuda', $bid->displayLabel(), [
                'ponuda' => $bid->displayLabel(),
            ]);
        } finally {
            $lock->release();
        }

        return redirect()
            ->route('offer-comparison.show', $comparison)
            ->with('success', 'Dodata ponuda za ručnu kalkulaciju „'.$label.'”. Jediničnu cenu upiši olovkom ili digitronom.');
    }

    public function storeManualLines(Request $request, OfferComparison $comparison, OfferComparisonBid $bid)
    {
        $this->ensureTables();
        $this->ensureBidTipColumns();
        abort_unless((int) $bid->offer_comparison_id === (int) $comparison->id, 404);
        abort_unless($bid->isManualEntry(), 422, 'Ručni unos cena važi samo za bidove bez Excela.');

        $data = $request->validate([
            'lines' => 'required|array',
            'lines.*.line_id' => 'required|integer',
            'lines.*.cena' => 'nullable|numeric',
            'lines.*.ukupno' => 'nullable|numeric',
        ]);

        $lineIds = collect($data['lines'])->pluck('line_id')->map(fn ($id) => (int) $id)->unique()->values();
        $lines = $comparison->lines()
            ->where('in_predmer', true)
            ->whereIn('id', $lineIds)
            ->get()
            ->keyBy('id');

        $saved = 0;
        foreach ($data['lines'] as $row) {
            $lineId = (int) $row['line_id'];
            $line = $lines->get($lineId);
            if (! $line) {
                continue;
            }

            $cenaRaw = $row['cena'] ?? null;
            $ukupnoRaw = $row['ukupno'] ?? null;
            $cena = ($cenaRaw === null || $cenaRaw === '') ? null : (float) $cenaRaw;
            $ukupno = ($ukupnoRaw === null || $ukupnoRaw === '') ? null : (float) $ukupnoRaw;
            $kolicina = $this->predmerQuantity($comparison, $line);

            if ($cena === null && $ukupno === null) {
                OfferComparisonLineValue::updateOrCreate(
                    [
                        'offer_comparison_line_id' => $line->id,
                        'offer_comparison_bid_id' => $bid->id,
                    ],
                    [
                        'status' => OfferComparisonLineValue::STATUS_MISSING,
                        'kolicina' => null,
                        'cena' => null,
                        'ukupno' => null,
                        'opis' => $line->opis,
                    ]
                );
                continue;
            }

            if ($cena !== null && $kolicina !== null) {
                $ukupno = round($cena * $kolicina, 4);
            } elseif ($cena === null && $ukupno !== null && $kolicina && abs($kolicina) > 0.0000001) {
                $cena = round($ukupno / $kolicina, 4);
                $ukupno = round($cena * $kolicina, 4);
            }

            $status = OfferComparisonLineValue::STATUS_OK;
            if ($line->predmer_cena !== null && $cena !== null
                && abs((float) $line->predmer_cena - $cena) > 0.01) {
                $status = OfferComparisonLineValue::STATUS_CHANGED;
            }

            OfferComparisonLineValue::updateOrCreate(
                [
                    'offer_comparison_line_id' => $line->id,
                    'offer_comparison_bid_id' => $bid->id,
                ],
                [
                    'status' => $status,
                    'kolicina' => $kolicina,
                    'cena' => $cena,
                    'ukupno' => $ukupno,
                    'opis' => $line->opis,
                ]
            );
            if ($cena !== null) {
                $this->applyManualPriceToSelectedPredmer($comparison, $line, (int) $bid->id, $cena);
            }
            $saved++;
        }

        $this->logPrep($comparison, 'rucne_stavke', $bid->displayLabel().' · '.$saved.' pozicija', [
            'ponuda' => $bid->displayLabel(),
            'broj' => $saved,
        ]);

        return back()->with('success', 'Sačuvan ručni unos za „'.$bid->displayLabel().'” ('.$saved.' pozicija).');
    }

    public function storeManualPredmerLine(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();

        $data = $request->validate([
            'sifra' => 'nullable|string|max:128',
            'redni_broj' => 'nullable|string|max:64',
            'opis' => 'nullable|string|max:5000',
            'jm' => 'nullable|string|max:64',
            'kolicina' => 'nullable|numeric',
            'cena' => 'nullable|numeric',
            'isporuka' => 'nullable|string|max:255',
            'naknadni_radovi' => 'nullable|boolean',
            'after_line_id' => 'nullable|integer',
            'source_file' => 'nullable|string|max:255',
            'source_sheet' => 'nullable|string|max:255',
            'cells' => 'nullable|array|max:80',
            'cells.*' => 'nullable|string|max:5000',
        ]);

        $after = $this->manualInsertAnchor($comparison, isset($data['after_line_id']) ? (int) $data['after_line_id'] : 0);
        $sourceFile = $after ? trim((string) ($after->source_file ?? '')) : trim((string) ($data['source_file'] ?? ''));
        $sourceSheet = $after ? trim((string) ($after->source_sheet ?? '')) : trim((string) ($data['source_sheet'] ?? ''));
        if ($sourceFile === '__other__') {
            $sourceFile = '';
        }
        $grids = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class)->excelGridsOnly($comparison);
        if (! $after && ! isset($grids[$sourceFile.'||'.$sourceSheet])) {
            $sourceFile = '';
            $sourceSheet = '';
        }
        $probe = new OfferComparisonLine([
            'source_file' => $sourceFile !== '' ? $sourceFile : null,
            'source_sheet' => $sourceSheet !== '' ? $sourceSheet : null,
        ]);
        $sheetGrid = $this->excelGridForLine($comparison, $probe);
        $sheetHeaders = is_array($sheetGrid['headers'] ?? null) ? array_values($sheetGrid['headers']) : [];
        $gridCells = null;
        if ($sheetHeaders !== [] && is_array($data['cells'] ?? null)) {
            $mapped = $this->predmerCellsForManualLine(
                $sheetHeaders,
                $data['cells'],
                $this->predmerColumnIndex($comparison, $probe, 'kolicina'),
                $this->predmerColumnIndex($comparison, $probe, 'cena'),
                $this->predmerColumnIndex($comparison, $probe, 'ukupno'),
                $this->manualOpisIndex($comparison, $probe),
                $this->predmerColumnIndex($comparison, $probe, 'jm')
            );
            $opis = $mapped['fields']['opis'];
            $sifra = $mapped['fields']['sifra'];
            $rb = $mapped['fields']['redni_broj'];
            $kolicina = $mapped['fields']['kolicina'];
            $cena = $mapped['fields']['cena'];
            $ukupno = $mapped['fields']['ukupno'];
            $isporuka = $mapped['fields']['isporuka'];
            $jm = $mapped['fields']['jm'];
            $gridCells = $mapped['cells'];
        } else {
            $opis = trim((string) ($data['opis'] ?? ''));
            $sifra = isset($data['sifra']) ? trim((string) $data['sifra']) : null;
            $rb = isset($data['redni_broj']) ? trim((string) $data['redni_broj']) : null;
            $sifra = $sifra !== '' ? $sifra : null;
            $rb = $rb !== '' ? $rb : null;
            $kolicina = isset($data['kolicina']) && $data['kolicina'] !== '' ? (float) $data['kolicina'] : null;
            $cena = isset($data['cena']) && $data['cena'] !== '' ? (float) $data['cena'] : null;
            $ukupno = ($kolicina !== null && $cena !== null) ? round($kolicina * $cena, 4) : null;
            $isporuka = isset($data['isporuka']) ? trim((string) $data['isporuka']) : null;
            $isporuka = $isporuka !== '' ? $isporuka : null;
            $jm = isset($data['jm']) && trim((string) $data['jm']) !== '' ? trim((string) $data['jm']) : null;
        }
        if ($opis === '') {
            return back()->withInput()->withErrors(['opis' => 'Unesi opis pozicije.']);
        }
        $naknadni = $request->boolean('naknadni_radovi', true);

        $prefix = $naknadni ? 'manual:naknadni:' : 'manual:plain:';
        $matchKey = $prefix.md5(mb_strtolower($opis).'|'.($sifra ?? '').'|'.($rb ?? '').'|'.uniqid('', true));
        $sortOrder = $after
            ? $this->openSortSlotAfter($comparison, $after)
            : ((int) $comparison->lines()->max('sort_order') + 1);

        $payload = [
            'offer_comparison_id' => $comparison->id,
            'match_key' => $matchKey,
            'sifra' => $sifra,
            'redni_broj' => $rb,
            'opis' => $opis,
            'jm' => $jm,
            'predmer_kolicina' => $kolicina,
            'predmer_cena' => $cena,
            'predmer_ukupno' => $ukupno,
            'in_predmer' => true,
            'sort_order' => $sortOrder,
        ];
        if (Schema::hasColumn('offer_comparison_lines', 'source_sheet') && ($after || $sourceSheet !== '')) {
            $payload['source_sheet'] = $after ? $after->source_sheet : $sourceSheet;
        }
        if (Schema::hasColumn('offer_comparison_lines', 'source_file') && ($after || $sourceFile !== '')) {
            $payload['source_file'] = $after ? $after->source_file : $sourceFile;
        }
        if (Schema::hasColumn('offer_comparison_lines', 'predmer_isporuka')) {
            $payload['predmer_isporuka'] = $isporuka;
        }

        $line = OfferComparisonLine::create($payload);
        $this->rememberManualInsert($comparison, $line, $after, [
            'sifra' => $sifra,
            'redni_broj' => $rb,
            'opis' => $opis,
            'jm' => $payload['jm'] ?? null,
            'kolicina' => $kolicina,
            'cena' => $cena,
            'ukupno' => $ukupno,
            'isporuka' => $isporuka,
        ], $gridCells);

        foreach ($comparison->bids as $bid) {
            OfferComparisonLineValue::updateOrCreate(
                [
                    'offer_comparison_line_id' => $line->id,
                    'offer_comparison_bid_id' => $bid->id,
                ],
                [
                    'status' => OfferComparisonLineValue::STATUS_MISSING,
                    'kolicina' => null,
                    'cena' => null,
                    'ukupno' => null,
                    'opis' => null,
                ]
            );
        }

        $this->logPrep($comparison, 'rucna_pozicija', $opis, [
            'sifra' => $sifra,
            'ispod' => $after?->sifra ?: ($after ? '#'.$after->id : null),
        ]);

        $message = $after
            ? 'Dodata naknadna pozicija odmah ispod izabranog reda.'
            : 'Dodata ručna pozicija na kraj predmera (ulazi i u predračun pri čuvanju drafta).';

        return back()->with('success', $message);
    }

    private function manualInsertAnchor(OfferComparison $comparison, int $lineId): ?OfferComparisonLine
    {
        if ($lineId <= 0) {
            return null;
        }

        return $comparison->lines()->whereKey($lineId)->first();
    }

    private function openSortSlotAfter(OfferComparison $comparison, OfferComparisonLine $after): int
    {
        $afterSort = (int) $after->sort_order;
        $afterId = (int) $after->id;
        OfferComparisonLine::query()
            ->where('offer_comparison_id', $comparison->id)
            ->where(function ($q) use ($afterSort, $afterId) {
                $q->where('sort_order', '>', $afterSort)
                    ->orWhere(function ($q2) use ($afterSort, $afterId) {
                        $q2->where('sort_order', $afterSort)->where('id', '>', $afterId);
                    });
            })
            ->increment('sort_order', 2);

        return $afterSort + 1;
    }

    /**
     * @param  array{sifra: ?string, redni_broj: ?string, opis: string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float, isporuka?: ?string}  $fields
     * @param  list<string>|null  $cells
     */
    private function rememberManualInsert(OfferComparison $comparison, OfferComparisonLine $line, ?OfferComparisonLine $after, array $fields, ?array $cells = null): void
    {
        $blobStore = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class);
        $blobStore->hydrateAll($comparison);
        // Nova linija je već u bazi. Stari učitani skup linija ne sme da izbaci njen grid red.
        $comparison->unsetRelation('lines');
        $meta = $comparison->meta ?? [];
        $places = is_array($meta['manual_insert_after'] ?? null) ? $meta['manual_insert_after'] : [];
        $places[(string) $line->match_key] = $after ? (string) $after->match_key : null;
        $meta['manual_insert_after'] = $places;

        $grids = is_array($meta['excel_grid_rows'] ?? null) ? $meta['excel_grid_rows'] : [];
        $anchorGrid = $after ? ($grids[(string) $after->match_key] ?? null) : null;
        $file = trim((string) ($line->source_file ?? ''));
        $sheet = trim((string) ($line->source_sheet ?? ''));
        $sheetMeta = is_array($meta['excel_grids'][$file.'||'.$sheet] ?? null) ? $meta['excel_grids'][$file.'||'.$sheet] : [];
        $headers = is_array($sheetMeta['headers'] ?? null) ? array_values($sheetMeta['headers']) : [];
        $storedCells = $cells ?? $this->manualGridCells(
            $headers,
            $fields,
            $this->predmerColumnIndex($comparison, $line, 'cena'),
            $this->predmerColumnIndex($comparison, $line, 'ukupno'),
            $this->predmerColumnIndex($comparison, $line, 'kolicina')
        );
        if ($headers !== []) {
            $storedCells = array_values($storedCells);
            $storedCells = array_pad(array_slice($storedCells, 0, count($headers)), count($headers), '');
        }
        $grids[(string) $line->match_key] = [
            'cells' => $storedCells,
            'images' => [],
            'row' => is_array($anchorGrid) ? ($anchorGrid['row'] ?? null) : null,
            'height_px' => null,
        ];
        $meta['excel_grid_rows'] = $grids;
        $blobStore->writeMeta($comparison, $meta);
    }

    /**
     * @param  list<mixed>  $headers
     * @param  array<int|string, mixed>  $rawCells
     * @return array{fields: array{sifra: ?string, redni_broj: ?string, opis: string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float, isporuka: ?string}, cells: list<string>}
     */
    private function predmerCellsForManualLine(array $headers, array $rawCells, ?int $kolicinaIndex, ?int $cenaIndex, ?int $ukupnoIndex, ?int $opisIndex = null, ?int $jmIndex = null): array
    {
        $cells = [];
        $fields = [
            'sifra' => null,
            'redni_broj' => null,
            'opis' => '',
            'jm' => null,
            'kolicina' => null,
            'cena' => null,
            'ukupno' => null,
            'isporuka' => null,
        ];
        foreach (array_values($headers) as $index => $label) {
            $text = trim((string) ($rawCells[$index] ?? $rawCells[(string) $index] ?? ''));
            $role = \App\Support\PredmerHeaderColumns::field(\App\Support\PredmerHeaderColumns::scalarLabel($label));
            if ($opisIndex !== null && (int) $index === (int) $opisIndex) {
                $role = 'opis';
            }
            if ($jmIndex !== null && (int) $index === (int) $jmIndex) {
                $role = 'jm';
            }
            if ($kolicinaIndex !== null && (int) $index === (int) $kolicinaIndex) {
                $role = 'kolicina';
            }
            if ($cenaIndex !== null && (int) $index === (int) $cenaIndex) {
                $role = 'cena';
            }
            if ($ukupnoIndex !== null && (int) $index === (int) $ukupnoIndex) {
                $role = 'ukupno';
            }
            if (in_array($role, ['kolicina', 'cena', 'ukupno'], true)) {
                $number = \App\Support\LocalizedNumber::parse($text);
                if ($role === 'kolicina' && ($fields['kolicina'] === null || ($kolicinaIndex !== null && (int) $index === (int) $kolicinaIndex))) {
                    $fields['kolicina'] = $number;
                }
                if ($role === 'cena' && ($fields['cena'] === null || ($cenaIndex !== null && (int) $index === (int) $cenaIndex))) {
                    $fields['cena'] = $number;
                }
                if ($role === 'ukupno' && ($fields['ukupno'] === null || ($ukupnoIndex !== null && (int) $index === (int) $ukupnoIndex))) {
                    $fields['ukupno'] = $number;
                }
                $cells[] = $number === null ? $text : $this->plainAmount($number);
            } else {
                if ($role === 'opis' && $fields['opis'] === '') {
                    $fields['opis'] = $text;
                } elseif ($role === 'jm' && $fields['jm'] === null) {
                    $fields['jm'] = $text !== '' ? $text : null;
                } elseif ($role === 'sifra' && $fields['sifra'] === null) {
                    $fields['sifra'] = $text !== '' ? $text : null;
                } elseif ($role === 'redni_broj' && $fields['redni_broj'] === null) {
                    $fields['redni_broj'] = $text !== '' ? $text : null;
                } elseif ($role === 'isporuka' && $fields['isporuka'] === null) {
                    $fields['isporuka'] = $text !== '' ? $text : null;
                }
                $cells[] = $text;
            }
        }
        if ($fields['opis'] === '') {
            $best = '';
            foreach ($cells as $text) {
                $text = trim((string) $text);
                if ($text === '' || \App\Support\LocalizedNumber::parse($text) !== null) {
                    continue;
                }
                if (mb_strlen($text) > mb_strlen($best)) {
                    $best = $text;
                }
            }
            $fields['opis'] = $best;
        }
        if ($fields['kolicina'] !== null && $fields['cena'] !== null) {
            $fields['ukupno'] = round($fields['kolicina'] * $fields['cena'], 4);
            if ($ukupnoIndex !== null && array_key_exists((int) $ukupnoIndex, $cells)) {
                $cells[(int) $ukupnoIndex] = $this->plainAmount($fields['ukupno']);
            }
        }

        return ['fields' => $fields, 'cells' => $cells];
    }

    /**
     * Kolona opisa za ručni red: sačuvani indeks, pa formula, pa reč „opis” u zaglavlju.
     * Ne koristi predmerColumnIndex — taj za nepoznatu ulogu traži kolonu jedinične cene.
     */
    private function manualOpisIndex(OfferComparison $comparison, OfferComparisonLine $line): ?int
    {
        $grid = $this->excelGridForLine($comparison, $line);
        $headers = is_array($grid) && is_array($grid['headers'] ?? null) ? array_values($grid['headers']) : [];
        $choice = $this->valueColumnChoice($comparison, $line);
        if (is_array($choice) && isset($choice['opis']) && $choice['opis'] !== '' && $choice['opis'] !== null) {
            $index = (int) $choice['opis'];
            if ($index >= 0 && $index < count($headers)) {
                return $index;
            }
        }
        $formula = is_array($comparison->meta['price_formula'] ?? null) ? $comparison->meta['price_formula'] : [];
        $label = trim((string) ($formula['opis'] ?? ''));
        if ($label !== '') {
            $wanted = $this->headerSlug($label);
            foreach ($headers as $index => $header) {
                if ($wanted !== '' && $this->headerSlug($header) === $wanted) {
                    return (int) $index;
                }
            }
        }
        foreach ($headers as $index => $header) {
            if (\App\Support\PredmerHeaderColumns::field(\App\Support\PredmerHeaderColumns::scalarLabel($header)) === 'opis') {
                return (int) $index;
            }
        }

        return null;
    }

    private function plainAmount(float $number): string
    {
        $text = rtrim(rtrim(number_format($number, 4, '.', ''), '0'), '.');

        return $text === '' ? '0' : $text;
    }

    /**
     * @param  list<mixed>  $headers
     * @param  array{sifra: ?string, redni_broj: ?string, opis: string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float, isporuka?: ?string}  $fields
     * @return list<string>
     */
    private function manualGridCells(array $headers, array $fields, mixed $cenaIndex, mixed $ukupnoIndex, mixed $kolicinaIndex = null): array
    {
        $cells = array_fill(0, max(1, count($headers)), '');
        $written = [];
        foreach ($headers as $index => $label) {
            $role = \App\Support\PredmerHeaderColumns::field(\App\Support\PredmerHeaderColumns::scalarLabel($label));
            if ($kolicinaIndex !== null && $kolicinaIndex !== '' && (int) $index === (int) $kolicinaIndex) {
                $role = 'kolicina';
            }
            if ($cenaIndex !== null && $cenaIndex !== '' && (int) $index === (int) $cenaIndex) {
                $role = 'cena';
            }
            if ($ukupnoIndex !== null && $ukupnoIndex !== '' && (int) $index === (int) $ukupnoIndex) {
                $role = 'ukupno';
            }
            if ($role === 'other' || isset($written[$role])) {
                continue;
            }
            $value = match ($role) {
                'opis' => (string) ($fields['opis'] ?? ''),
                'jm' => (string) ($fields['jm'] ?? ''),
                'sifra' => (string) ($fields['sifra'] ?? ''),
                'redni_broj' => (string) ($fields['redni_broj'] ?? ''),
                'kolicina' => $fields['kolicina'] === null ? '' : (string) $fields['kolicina'],
                'cena' => $fields['cena'] === null ? '' : (string) $fields['cena'],
                'ukupno' => $fields['ukupno'] === null ? '' : (string) $fields['ukupno'],
                'isporuka' => (string) ($fields['isporuka'] ?? ''),
                default => '',
            };
            $cells[(int) $index] = $value;
            $written[$role] = true;
        }
        if (! isset($written['opis']) && $cells !== []) {
            $cells[0] = trim($cells[0].' '.(string) ($fields['opis'] ?? ''));
        }

        return array_map(fn ($value) => trim((string) $value), $cells);
    }

    public function toggleSheetReady(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        $this->ensureSheetStatusTable();

        $data = $request->validate([
            'source' => 'required|string|in:predmer,bid',
            'bid_id' => 'nullable|integer',
            'sheet_name' => 'required|string|max:191',
            'is_ready' => 'required|boolean',
        ]);

        $sheetName = trim($data['sheet_name']);
        abort_if($sheetName === '', 422);

        $bidId = null;
        if ($data['source'] === 'bid') {
            $bidId = (int) ($data['bid_id'] ?? 0);
            abort_unless(
                $comparison->bids()->whereKey($bidId)->exists(),
                404,
                'Ponuda nije deo ove analize.'
            );
            $sourceKey = OfferComparisonSheetStatus::bidKey($bidId);
        } else {
            $sourceKey = OfferComparisonSheetStatus::predmerKey();
        }

        $ready = (bool) $data['is_ready'];
        $status = OfferComparisonSheetStatus::query()->updateOrCreate(
            [
                'offer_comparison_id' => $comparison->id,
                'source_key' => $sourceKey,
                'sheet_name' => $sheetName,
            ],
            [
                'offer_comparison_bid_id' => $bidId,
                'is_ready' => $ready,
                'ready_by' => $ready ? Auth::id() : null,
                'ready_at' => $ready ? now() : null,
            ]
        );

        $this->logPrep($comparison, 'sheet_spreman', $sheetName, [
            'sheet' => $sheetName,
            'mesto' => $ready ? 'spreman' : 'nije spreman',
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'is_ready' => $status->is_ready,
                'ready_by' => $status->ready_by,
                'ready_by_name' => $status->readyByUser?->name
                    ?? ($ready ? (Auth::user()?->name) : null),
                'ready_at' => optional($status->ready_at)?->format('d.m.Y H:i'),
            ]);
        }

        return back()->with(
            'success',
            $ready
                ? 'Sheet „'.$sheetName.'” označen kao spreman.'
                : 'Uklonjena oznaka spremnosti za sheet „'.$sheetName.'”.'
        );
    }

    public function updateSheets(Request $request, OfferComparison $comparison, OfferComparisonRunner $runner)
    {
        $this->ensureTables();
        $this->ensureSheetsColumn();

        $data = $request->validate([
            'predmer_sheets' => 'nullable|array',
            'predmer_sheets.*' => 'string|max:191',
            'bid_sheets' => 'nullable|array',
            'bid_sheets.*' => 'nullable|array',
            'bid_sheets.*.*' => 'string|max:191',
            'bid_sheet_scope' => 'nullable|array',
            'bid_sheet_scope.*' => 'integer',
            'bid_sheet_pair' => 'nullable|array',
        ]);

        $meta = $comparison->meta ?? [];
        $predmerSheets = $this->normalizeSheetList($data['predmer_sheets'] ?? null);
        if ($predmerSheets !== null) {
            $meta['predmer_sheets'] = $predmerSheets;
        } else {
            unset($meta['predmer_sheets']);
        }
        $comparison->update(['meta' => $meta]);

        $scope = array_map('intval', $data['bid_sheet_scope'] ?? []);
        $pairsIn = is_array($request->input('bid_sheet_pair')) ? $request->input('bid_sheet_pair') : [];
        foreach ($comparison->bids as $bid) {
            $bidId = (int) $bid->id;
            if (! in_array($bidId, $scope, true)) {
                continue;
            }
            $rawSheets = $data['bid_sheets'][(string) $bidId] ?? $data['bid_sheets'][$bidId] ?? [];
            $selected = $this->normalizeSheetList(is_array($rawSheets) ? $rawSheets : []) ?? [];
            // Uparivanje predstavlja eksplicitnu nameru da sheet učestvuje u
            // analizi. Ako stariji/alternativni klijent pošalje samo pair,
            // automatski ga uključujemo pre normalizacije parova.
            $rawPairs = $pairsIn[(string) $bidId] ?? $pairsIn[$bidId] ?? [];
            if (is_array($rawPairs)) {
                $pairedSheets = [];
                foreach ($rawPairs as $pair) {
                    if (! is_array($pair)) {
                        continue;
                    }
                    $pairSheet = trim((string) ($pair['sheet'] ?? ''));
                    $pairPredmer = trim((string) ($pair['predmer'] ?? ''));
                    if ($pairSheet === '' || $pairPredmer === ''
                        || mb_strlen($pairSheet) > 191 || mb_strlen($pairPredmer) > 191) {
                        continue;
                    }
                    $pairedSheets[] = $pairSheet;
                }
                $selected = $this->normalizeSheetList(array_merge($selected, $pairedSheets)) ?? [];
            }
            $bidMeta = is_array($bid->meta) ? $bid->meta : [];
            $bidMeta['sheet_pairs'] = $this->normalizeBidSheetPairs(
                $rawPairs,
                $selected
            );
            $bid->update([
                'selected_sheets' => $selected,
                'meta' => $bidMeta,
            ]);
        }

        $sheetNames = array_slice($predmerSheets ?? [], 0, 12);
        $this->logPrep($comparison, 'sheetovi', $sheetNames !== [] ? implode(', ', $sheetNames) : 'Svi sheetovi predmera');

        try {
            // Keep chosen prices across sheet re-filter; Drive downloads use disk cache.
            $runner->run($comparison->fresh(['bids']), [], true);

            return back()->with('success', 'Sheetovi ponuda su filtrirani i upareni. Poređenje je ponovo izračunato.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Greška: '.$e->getMessage());
        }
    }

    /**
     * Lightweight partner list for the manual-bid modal (not on every grid open).
     */
    public function partnersJson(OfferComparison $comparison)
    {
        $this->ensureTables();
        abort_unless($this->canEditObrada($comparison) && ! $comparison->izlaznaPublished(), 403);

        $partners = PoslovniPartner::query()
            ->visibleInLists()
            ->orderBy('naziv')
            ->limit(500)
            ->get(['id', 'naziv'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'naziv' => (string) $p->naziv])
            ->values();

        return response()->json(['partners' => $partners]);
    }

    public function saveIzlaznaDraft(
        Request $request,
        OfferComparison $comparison,
        OfferComparisonIzlaznaDraftService $drafts
    ) {
        $this->ensureTables();
        $this->ensureDraftTable();
        $this->abortUnlessCanEditObrada($comparison);
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');

        try {
            $margin = $this->marginPercent($comparison->fresh(['tender']));
            $draft = $drafts->saveDraft(
                $comparison->fresh(['bids.partner', 'lines.values', 'tender']),
                $margin
            );
            $this->logPrep($comparison, 'obrada_sacuvana', 'v'.$draft->version_no, [
                'verzija' => (string) $draft->version_no,
            ]);

            return back()->with('success', 'Verzija obrade v'.$draft->version_no.' je sačuvana. Izbori cena se čuvaju odmah; FI dolazi iz TEP 0.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Verzija nije sačuvana: '.$e->getMessage());
        }
    }

    public function openIzlaznaDraft(
        OfferComparison $comparison,
        OfferComparisonIzlaznaDraft $draft,
        OfferComparisonIzlaznaDraftService $drafts
    ) {
        $this->ensureTables();
        $this->ensureDraftTable();
        $this->abortUnlessCanEditObrada($comparison);
        abort_unless((int) $draft->offer_comparison_id === (int) $comparison->id, 404);

        try {
            $drafts->openDraft($comparison, $draft);
            $this->markListFiChanged($comparison);
            $this->storeListFiRecap($comparison->fresh(['bids', 'lines.values', 'tender', 'sheetStatuses']) ?? $comparison);
            $this->logPrep($comparison, 'varijanta_otvorena', 'v'.$draft->version_no, [
                'verzija' => (string) $draft->version_no,
            ]);

            return redirect()
                ->route('offer-comparison.show', $comparison)
                ->with('success', 'Otvorena je varijanta v'.$draft->version_no.'. Uporedna rekapitulacija je usklađena.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Varijanta nije otvorena: '.$e->getMessage());
        }
    }

    public function copyIzlaznaDraft(
        OfferComparison $comparison,
        OfferComparisonIzlaznaDraft $draft,
        OfferComparisonIzlaznaDraftService $drafts
    ) {
        $this->ensureTables();
        $this->ensureDraftTable();
        $this->abortUnlessCanEditObrada($comparison);
        abort_unless((int) $draft->offer_comparison_id === (int) $comparison->id, 404);

        try {
            $copy = $drafts->copyDraft($comparison, $draft);
            $this->logPrep($comparison, 'varijanta_kopija', 'v'.$draft->version_no.' → v'.$copy->version_no, [
                'verzija' => (string) $copy->version_no,
            ]);

            return back()->with('success', 'Novi draft v'.$copy->version_no.' je kopija v'.$draft->version_no.'.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Kopija drafta nije sačuvana: '.$e->getMessage());
        }
    }

    public function destroyIzlaznaDraft(
        OfferComparison $comparison,
        OfferComparisonIzlaznaDraft $draft,
        OfferComparisonIzlaznaDraftService $drafts
    ) {
        $this->ensureTables();
        $this->ensureDraftTable();
        $user = Auth::user();
        abort_unless(
            $user && method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'superadmin']),
            403
        );
        abort_unless((int) $draft->offer_comparison_id === (int) $comparison->id, 404);

        $version = (int) $draft->version_no;
        try {
            $drafts->deleteDraft($comparison, $draft);
            $this->logPrep($comparison, 'varijanta_obrisana', 'v'.$version, [
                'verzija' => (string) $version,
            ]);

            return back()->with('success', 'Varijanta v'.$version.' je obrisana.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Varijanta nije obrisana: '.$e->getMessage());
        }
    }

    /**
     * Admin-only: wipe the whole analysis (rows + sheet blobs + local draft/grid files).
     * Does not delete published TenderPonuda records that were created from this analysis.
     */
    public function destroy(OfferComparison $comparison, OfferComparisonIzlaznaDraftService $drafts)
    {
        $this->ensureTables();
        $user = Auth::user();
        abort_unless(
            $user && method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'superadmin']),
            403
        );

        $id = (int) $comparison->id;
        $title = (string) ($comparison->title ?: ('#'.$id));

        try {
            DB::transaction(function () use ($comparison, $drafts, $id) {
                if (Schema::hasTable('offer_comparison_izlazna_drafts')) {
                    $draftRows = OfferComparisonIzlaznaDraft::query()
                        ->where('offer_comparison_id', $id)
                        ->get();
                    foreach ($draftRows as $draft) {
                        $drafts->deleteDraft($comparison, $draft);
                    }
                }

                // Clear bid FKs on lines before cascade (safer across MySQL FK order).
                if (Schema::hasTable('offer_comparison_lines')) {
                    $nulls = [];
                    foreach (['selected_bid_id', 'selected_rad_bid_id', 'selected_materijal_bid_id'] as $col) {
                        if (Schema::hasColumn('offer_comparison_lines', $col)) {
                            $nulls[$col] = null;
                        }
                    }
                    if ($nulls !== []) {
                        OfferComparisonLine::query()
                            ->where('offer_comparison_id', $id)
                            ->update($nulls);
                    }
                }

                if (Schema::hasTable('offer_comparison_sheet_statuses')) {
                    OfferComparisonSheetStatus::query()->where('offer_comparison_id', $id)->delete();
                }
                if (Schema::hasTable('offer_comparison_sheet_blobs')) {
                    \App\Models\OfferComparisonSheetBlob::query()->where('offer_comparison_id', $id)->delete();
                }
                if (Schema::hasTable('offer_comparison_activities')) {
                    OfferComparisonActivity::query()->where('offer_comparison_id', $id)->delete();
                }
                if (Schema::hasTable('offer_comparison_view_prefs')) {
                    OfferComparisonViewPref::query()->where('offer_comparison_id', $id)->delete();
                }

                if (Schema::hasTable('offer_comparison_line_values') && Schema::hasTable('offer_comparison_lines')) {
                    $lineIds = OfferComparisonLine::query()
                        ->where('offer_comparison_id', $id)
                        ->pluck('id');
                    if ($lineIds->isNotEmpty()) {
                        OfferComparisonLineValue::query()
                            ->whereIn('offer_comparison_line_id', $lineIds)
                            ->delete();
                    }
                }
                if (Schema::hasTable('offer_comparison_lines')) {
                    OfferComparisonLine::query()->where('offer_comparison_id', $id)->delete();
                }
                if (Schema::hasTable('offer_comparison_bids')) {
                    OfferComparisonBid::query()->where('offer_comparison_id', $id)->delete();
                }

                $comparison->delete();
            });

            $storageRoot = 'offer-comparisons/'.$id;
            if (Storage::disk('local')->exists($storageRoot)) {
                Storage::disk('local')->deleteDirectory($storageRoot);
            }

            return redirect()
                ->route('offer-comparison.index', array_filter([
                    'tender_id' => request()->integer('tender_id') ?: null,
                    'project_id' => request()->integer('project_id') ?: null,
                ]))
                ->with('success', 'Analiza „'.$title.'“ (#'.$id.') je potpuno obrisana iz baze.');
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Analiza nije obrisana: '.$e->getMessage());
        }
    }

    public function downloadIzlaznaDraft(
        OfferComparison $comparison,
        OfferComparisonIzlaznaDraft $draft,
        OfferComparisonIzlaznaDraftService $drafts,
        string $kind
    ) {
        $this->ensureDraftTable();
        abort_unless((int) $draft->offer_comparison_id === (int) $comparison->id, 404);
        abort_unless(in_array($kind, ['predmer', 'predracun'], true), 404);

        $path = $drafts->absolutePath($draft, $kind);
        abort_unless($path, 404);

        $name = $kind === 'predracun'
            ? ($draft->predracun_original_name ?: 'predracun.xlsx')
            : ($draft->predmer_original_name ?: 'predmer.xlsx');

        if ($kind === 'predmer' && $this->hidePredmerPrices($comparison)) {
            $tmp = tempnam(sys_get_temp_dir(), 'pmd');
            $copy = $tmp.'.xlsx';
            if ($tmp !== false) {
                @unlink($tmp);
            }
            copy($path, $copy);

            return $this->downloadMaskedIfNeeded($comparison, $copy, $name);
        }

        return response()->download($path, $name);
    }

    public function publishIzlaznaDraft(
        Request $request,
        OfferComparison $comparison,
        OfferComparisonIzlaznaDraft $draft,
        OfferComparisonIzlaznaDraftService $drafts,
        OfferComparisonStyledIzlaznaExporter $exporter
    ) {
        $this->ensureTables();
        $this->ensureDraftTable();
        $this->abortUnlessCanEditObrada($comparison);
        abort_unless((int) $draft->offer_comparison_id === (int) $comparison->id, 404);
        if ($draft->isPublished()) {
            $message = 'Ova varijanta je već sačuvana kao izlazna ponuda.';
            if ($request->header('X-Inertia')) {
                return back()->with('error', $message);
            }
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['message' => $message], 422);
            }

            return back()->with('popup_error', $message);
        }
        if (! $comparison->tender_id) {
            return back()->with('error', 'Izlazna ponuda se otvara samo kada je analiza vezana za tender.');
        }

        try {
            $drafts->openDraft($comparison, $draft);
            $user = Auth::user();
            $allowIncomplete = $user && method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'superadmin']);
            $packIds = $this->normalizePackFileIds($request->input('pack_file_ids', []));
            $temp = $exporter->buildZip(
                $comparison->fresh(['bids', 'lines.values', 'tender']),
                $allowIncomplete,
                $request->boolean('dodatne'),
                $request->has('nulla') ? $request->boolean('nulla') : true
            );
            $this->appendSelectedPackDocs($exporter, $temp, $comparison, $packIds);
            $includeExtra = $request->boolean('dodatne');
            $name = preg_replace('/\.xlsx$/i', '.zip', $this->exportFilename($comparison, 'izlazna-v'.$draft->version_no.($includeExtra ? '-sa-dodatnim' : '')))
                ?: ('izlazna-v'.$draft->version_no.'.zip');
            $relative = 'offer-comparisons/'.$comparison->id.'/drafts/v'.$draft->version_no.'-izlazna.zip';
            $previous = is_array($draft->snapshot_json) ? ($draft->snapshot_json['izlazna_zip_path'] ?? null) : null;
            if (is_string($previous) && $previous !== '' && $previous !== $relative && \Illuminate\Support\Facades\Storage::disk('local')->exists($previous)) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($previous);
            }
            $stream = fopen($temp, 'rb');
            if ($stream === false) {
                throw new \RuntimeException('ZIP varijante nije pročitan.');
            }
            \Illuminate\Support\Facades\Storage::disk('local')->put($relative, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            @unlink($temp);

            $snapshot = is_array($draft->snapshot_json) ? $draft->snapshot_json : [];
            $snapshot['izlazna_zip_path'] = $relative;
            $snapshot['izlazna_zip_name'] = $name;
            $snapshot['izlazna_zip_files'] = $exporter->entryNames(
                \Illuminate\Support\Facades\Storage::disk('local')->path($relative)
            );
            $snapshot['pack_file_ids'] = $packIds;
            $draft->update(['snapshot_json' => $snapshot]);
            $meta = is_array($comparison->meta) ? $comparison->meta : [];
            $meta['izlazna_pack_file_ids'] = $packIds;
            $comparison->update(['meta' => $meta]);
            $this->logPrep($comparison, 'objava', 'v'.$draft->version_no.' čeka izlaznu ponudu', [
                'verzija' => (string) $draft->version_no,
            ]);
        } catch (\Throwable $e) {
            return back()->with('error', 'Objava nije uspela: '.$e->getMessage());
        }

        return redirect()
            ->route('tender-ponuda', ['tenderId' => $comparison->tender_id, 'varijanta' => $draft->id])
            ->with('success', 'Varijanta v'.$draft->version_no.' je spremna. ZIP je priložen na Upload ponude. Sačuvajte ponudu ili je sačuvajte i pošaljite mejlom.');
    }

    /**
     * Red koji u Excelu izgleda kao pozicija (JM + količina), a nije u obradi:
     * prepis JM/količine iz grida/napomena u line → isObradaPosition.
     */
    public function includeInObrada(Request $request, OfferComparison $comparison, OfferComparisonLine $line)
    {
        $this->ensureTables();
        $this->assertLineBelongs($comparison, $line);
        $this->abortUnlessCanEditObrada($comparison);
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');

        if ($comparison->sheetExcludedFromObrada($line->source_file, $line->source_sheet)) {
            return response()->json([
                'message' => 'Sheet je van obrade (opis/legenda/prilog/rekapitulacija). Prvo promeni oznaku sheeta.',
            ], 422);
        }

        app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class)->hydrateAll($comparison);
        $comparison->refresh();
        $line = $line->fresh() ?? $line;

        $data = $request->validate([
            'source_line_id' => 'nullable|integer|min:1',
        ]);
        $result = $this->includeLineInObradaCore(
            $comparison,
            $line,
            isset($data['source_line_id']) ? (int) $data['source_line_id'] : 0
        );
        if (! ($result['ok'] ?? false)) {
            return response()->json(['message' => (string) ($result['message'] ?? 'Uključivanje nije uspelo.')], 422);
        }

        $this->markListFiChanged($comparison);

        return response()->json($result);
    }

    /**
     * Sve neprepoznate pozicije na sheetu (JM+količina iz Excel grida → line).
     */
    public function includeAllInObrada(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        $this->abortUnlessCanEditObrada($comparison);
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');

        $data = $request->validate([
            'source_file' => 'nullable|string|max:255',
            'source_sheet' => 'nullable|string|max:255',
        ]);
        $file = trim((string) ($data['source_file'] ?? ''));
        $sheet = trim((string) ($data['source_sheet'] ?? ''));
        if ($file !== '' || $sheet !== '') {
            if ($comparison->sheetExcludedFromObrada($file !== '' ? $file : null, $sheet !== '' ? $sheet : null)) {
                return response()->json([
                    'message' => 'Sheet je van obrade. Prvo promeni oznaku sheeta.',
                ], 422);
            }
        }

        app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class)->hydrateAll($comparison);
        $comparison->refresh();

        $query = OfferComparisonLine::query()
            ->where('offer_comparison_id', $comparison->id)
            ->where('in_predmer', true)
            ->orderBy('sort_order');
        if ($file !== '') {
            $query->where('source_file', $file);
        }
        if ($sheet !== '') {
            $query->where('source_sheet', $sheet);
        }

        $lines = $query->get();
        // Prvo popravi JM/količinu sa Obračun redova (i pogrešne količine sa opisa).
        $repaired = $this->backfillObradaPositionsFromGrid($comparison, $lines);
        $lines = $query->get();

        $included = [];
        $skipped = [];
        $failed = [];
        foreach ($lines as $line) {
            if ($line->isObradaPosition()) {
                continue;
            }
            if ($this->lineLooksLikeNaslovOrUkupno($comparison, $line)) {
                $skipped[] = ['line_id' => (int) $line->id, 'reason' => 'naslov_ili_ukupno'];
                continue;
            }
            if (! $this->lineHasObradaOpis($line, $comparison)) {
                $skipped[] = ['line_id' => (int) $line->id, 'reason' => 'bez_opisa'];
                continue;
            }
            $result = $this->includeLineInObradaCore($comparison, $line, 0);
            if ($result['ok'] ?? false) {
                $included[] = [
                    'line_id' => (int) ($result['line_id'] ?? $line->id),
                    'jm' => $result['jm'] ?? null,
                    'kolicina' => $result['kolicina'] ?? null,
                ];
            } else {
                $failed[] = [
                    'line_id' => (int) $line->id,
                    'message' => (string) ($result['message'] ?? 'nije uključeno'),
                ];
            }
        }

        if ($included !== [] || $repaired > 0) {
            $this->markListFiChanged($comparison);
            $this->logPrep($comparison, 'ukljuci_sve_u_obradu', $sheet !== '' ? $sheet : $file, [
                'included' => (string) count($included),
                'repaired' => (string) $repaired,
                'failed' => (string) count($failed),
                'skipped' => (string) count($skipped),
            ]);
        }

        $message = count($included) > 0
            ? ('Uključeno '.count($included).' pozicija'.(count($failed) > 0 ? ', nije '.count($failed) : '').'.')
            : ($repaired > 0
                ? ('Ispravljeno '.$repaired.' pozicija (JM/količina sa Obračun redova).')
                : (count($failed) > 0
                    ? 'Nijedna pozicija nije uključena — proveri JM/količinu u gridu.'
                    : 'Nema neprepoznatih pozicija za uključivanje.'));

        return response()->json([
            'ok' => true,
            'included' => $included,
            'repaired' => $repaired,
            'skipped' => $skipped,
            'failed' => $failed,
            'message' => $message,
        ]);
    }

    /**
     * @return array{ok: bool, message?: string, line_id?: int, obracun_line_id?: ?int, jm?: string, kolicina?: ?float, nije_pozicija?: bool}
     */
    private function includeLineInObradaCore(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        int $sourceLineId = 0
    ): array {
        if (! $line->in_predmer) {
            return ['ok' => false, 'message' => 'Samo red iz predmera može ući u obradu.'];
        }
        $looksLikeObracun = $this->lineLooksLikeObracun($comparison, $line);
        if ($this->lineLooksLikeNaslovOrUkupno($comparison, $line) && $sourceLineId <= 0
            && ! $looksLikeObracun) {
            return ['ok' => false, 'message' => 'Naslov / ukupno red se ne uključuje u obradu.'];
        }

        $target = $line;
        $obracunSource = null;

        if ($sourceLineId > 0 && $sourceLineId !== (int) $line->id) {
            $src = OfferComparisonLine::query()
                ->where('offer_comparison_id', $comparison->id)
                ->whereKey($sourceLineId)
                ->first();
            if ($src && $src->in_predmer) {
                $obracunSource = $src;
            }
        }

        if (! $this->lineHasObradaOpis($target, $comparison)) {
            return ['ok' => false, 'message' => 'Pozicija mora imati opis ili šifru (Obračun red nije pozicija).'];
        }

        if ($obracunSource) {
            $jm = $this->resolveObradaJm($comparison, $obracunSource);
            $qty = $this->predmerQuantity($comparison, $obracunSource);
            if ($jm === null || $jm === '') {
                $jm = $this->resolveObradaJm($comparison, $target);
            }
            if ($qty === null) {
                $qty = $this->predmerQuantity($comparison, $target);
            }
        } else {
            $jm = $this->resolveObradaJm($comparison, $target);
            $qty = $this->predmerQuantity($comparison, $target);
        }
        if ($jm === null || $jm === '') {
            return [
                'ok' => false,
                'message' => 'Nema jedinice mere u gridu (ni na redu Obračun ispod). Unesi JM olovkom, pa ponovo uključi u obradu.',
            ];
        }
        if ($qty === null) {
            return [
                'ok' => false,
                'message' => 'Nema količine u gridu (ni na redu Obračun ispod). Unesi količinu olovkom, pa ponovo uključi u obradu.',
            ];
        }

        $cena = ($target->predmer_cena !== null && $target->predmer_cena !== '')
            ? (float) $target->predmer_cena
            : null;
        $ukupno = ($cena !== null) ? round($qty * $cena, 4) : $target->predmer_ukupno;
        $target->update([
            'jm' => mb_substr($jm, 0, 64),
            'predmer_kolicina' => $qty,
            'predmer_ukupno' => $ukupno,
        ]);
        $target->refresh();
        if ($obracunSource && (int) $obracunSource->id !== (int) $target->id && $sourceLineId > 0) {
            $obracunSource->update([
                'jm' => null,
                'predmer_kolicina' => null,
                'predmer_ukupno' => null,
            ]);
        }
        $this->logPrep($comparison, 'ukljuci_u_obradu', trim((string) ($target->sifra ?: $target->opis ?: ('#'.$target->id))), [
            'jm' => (string) $target->jm,
            'kolicina' => (string) $target->predmer_kolicina,
            'from_obracun_line_id' => $obracunSource ? (int) $obracunSource->id : null,
        ]);

        return [
            'ok' => true,
            'line_id' => (int) $target->id,
            'obracun_line_id' => $obracunSource ? (int) $obracunSource->id : null,
            'jm' => (string) $target->jm,
            'kolicina' => $target->predmer_kolicina !== null && $target->predmer_kolicina !== ''
                ? (float) $target->predmer_kolicina
                : null,
            'nije_pozicija' => ! $target->isObradaPosition(),
            'message' => 'Pozicija je uključena u obradu.',
        ];
    }

    public function selectLine(
        Request $request,
        OfferComparison $comparison,
        OfferComparisonLine $line,
        OfferComparisonComposer $composer
    ) {
        $this->ensureTables();
        $this->ensureSelectedBidColumn();
        $this->assertLineBelongs($comparison, $line);
        if (! $this->canEditObrada($comparison) || $comparison->izlaznaPublished()) {
            return response()->json(['message' => 'Ova obrada se ne menja.'], 403);
        }

        $data = $request->validate([
            'bid_id' => 'nullable|integer',
            'slot' => 'nullable|in:rad,materijal,puna,all',
            'use_izmena' => 'nullable|boolean',
            'izmena_text' => 'nullable|string|max:2000',
            'remove_selected_price' => 'nullable|boolean',
        ]);

        $bidId = isset($data['bid_id']) && (int) $data['bid_id'] > 0 ? (int) $data['bid_id'] : null;
        $slot = $data['slot'] ?? 'all';
        $removeSelectedPrice = (bool) ($data['remove_selected_price'] ?? false);
        $removeSlot = null;
        if ($removeSelectedPrice) {
            if ($bidId === null) {
                return response()->json(['message' => 'Nije izabrana cena za uklanjanje.'], 422);
            }
            $removeSlot = $this->selectedSlotForBid($line, $bidId, $comparison);
            if ($removeSlot === null) {
                return response()->json(['message' => 'Ova cena više nije izabrana za poziciju. Osveži stranicu.'], 409);
            }
            $slot = $removeSlot;
        }
        $bid = null;
        $parsedIzmena = null;

        if ($bidId !== null) {
            if (! $line->in_predmer && ! $removeSelectedPrice) {
                return response()->json(['message' => 'Cena se ne može dodati jer pozicija nije uparena sa predmerom.'], 422);
            }
            $bid = $comparison->bids()->whereKey($bidId)->first();
            if (! $bid) {
                return response()->json(['message' => 'Ponuda nije deo ovog poređenja.'], 422);
            }
            $line->loadMissing('values');
            $value = $line->valueForBid($bidId);
            if ($request->boolean('use_izmena')) {
                $rawIzmena = (string) $request->input('izmena_text');
                $parsedIzmena = ManualCalcPrice::fromText($rawIzmena)
                    ?? LocalizedNumber::parse($rawIzmena);
                if ($parsedIzmena === null) {
                    $parsedIzmena = $this->jcIzmenaAmount($comparison, $line, $bidId);
                }
            }
            if ($request->boolean('use_izmena') && $parsedIzmena === null) {
                return response()->json(['message' => 'Izmena jedinične cene nije broj. Upiši cenu u izmenu te kolone.'], 422);
            }
            if (! $removeSelectedPrice && $bid->isRucnaKalkulacija() && $parsedIzmena === null && ($value === null || $value->cena === null)) {
                return response()->json(['message' => 'Izabrana ponuda nema cenu za ovu poziciju.'], 422);
            }
            if (! $removeSelectedPrice && (! $value || $value->status === 'missing') && $parsedIzmena === null) {
                return response()->json(['message' => 'Izabrana ponuda nema cenu za ovu poziciju.'], 422);
            }
            if ($slot === 'all' || $slot === null) {
                $cellType = $comparison->meta['bid_cell_types'][(string) $line->match_key][(string) $bid->id]
                    ?? $bid->tipAngazovanja();
                $slot = $this->slotForBidCellType(is_string($cellType) ? $cellType : null);
            }
        }

        if ($removeSelectedPrice && $bidId !== null) {
            $this->removeSelectedPriceSlot($comparison, $line, $bidId, (string) $slot);
        } else {
            $this->applyPriceSlot($comparison, $line, $bidId, (string) $slot);
        }
        $izmenaPick = $this->storeJcIzmenaPick(
            $comparison,
            $line,
            $bidId,
            (string) $slot,
            $request->boolean('use_izmena'),
            ($request->boolean('use_izmena') && $bidId !== null) ? $parsedIzmena : null
        );
        $line->refresh();
        $this->clearObjedinjenaPredmerFi($comparison, $line);
        $this->logPrep($comparison, 'izbor_cene', $bid
            ? 'Izabrana '.($bid->displayLabel())
            : 'Vraćena cena predmera', [
            'file' => $line->source_file,
            'sheet' => $line->source_sheet,
            'sifra' => $line->sifra,
            'ponuda' => $bid?->displayLabel(),
            'mesto' => (string) $slot,
        ]);
        $workedNames = $this->markWorked($comparison, $line, $bidId);

        $comparison->load(['bids.partner:id,naziv', 'lines.values', 'tender']);
        $composed = $composer->compose($comparison);
        $composedLine = collect($composed['lines'])->firstWhere('line_id', (int) $line->id);
        $margin = $this->appliedMarginPercent($comparison, $line);
        $coverage = $line->priceCoverage(
            $comparison->bids,
            $comparison->sheetIsMaterialOnly($line->source_file, $line->source_sheet),
            $comparison
        );
        if (is_array($composedLine)) {
            // Izbor na redu ima prednost — composer ponekad vrati source_bid_id=null i UI onda ne crta JC.
            $fallbackBid = (int) ($coverage['combined'] ?? $coverage['rad'] ?? $coverage['materijal'] ?? 0);
            if (empty($composedLine['source_bid_id']) && $fallbackBid > 0) {
                $composedLine['source_bid_id'] = $fallbackBid;
            }
            if (empty($composedLine['source_bid_ids']) && $fallbackBid > 0) {
                $composedLine['source_bid_ids'] = array_values(array_filter(array_unique(array_merge(
                    is_array($coverage['combined_ids'] ?? null) ? $coverage['combined_ids'] : [],
                    is_array($coverage['rad_ids'] ?? null) ? $coverage['rad_ids'] : [],
                    is_array($coverage['materijal_ids'] ?? null) ? $coverage['materijal_ids'] : [],
                    [$fallbackBid]
                ))));
            }
            $rawUnit = ($composedLine['cena'] ?? null) !== null && $composedLine['cena'] !== ''
                ? (float) $composedLine['cena']
                : null;
            // Ako composer nije našao cenu a bid je izabran — uzmi JC sa ponude.
            if ($rawUnit === null && $fallbackBid > 0) {
                $bidModel = $comparison->bids->firstWhere('id', $fallbackBid);
                if ($bidModel) {
                    $rawUnit = $this->stampUnitPrice($comparison, $line, $bidModel);
                    if ($rawUnit !== null) {
                        $composedLine['cena'] = $rawUnit;
                    }
                }
            }
            $qtyNow = $this->quantityForTotal($comparison, $line, $composedLine);
            $composedLine['nulta_cena'] = $rawUnit;
            $composedLine['nulta_ukupno'] = ($rawUnit !== null && $qtyNow !== null) ? round($rawUnit * $qtyNow, 4) : null;
            $composedLine['nulta_sa_fi'] = \App\Support\NultaKalkulacija::withFi($rawUnit, $margin);
            $composedLine['nulta_fi'] = $margin;
            $composedLine['margin_percent'] = $margin;
            if (($composedLine['ukupno'] ?? null) === null && $composedLine['nulta_sa_fi'] !== null && $qtyNow !== null) {
                $composedLine['ukupno'] = round((float) $composedLine['nulta_sa_fi'] * $qtyNow, 4);
            }
        }
        $fiSplit = null;
        $gaps = $this->priceGapRows($comparison);
        $missingMaterijalCount = count($gaps);

        $fillStats = $this->fillStats($comparison->fresh(['lines']));
        $workerName = Auth::user()?->name;
        $selectedNow = $this->selectedValueBreakdown($composed, $comparison);
        $this->markListFiChanged($comparison);

        $line->refresh();
        $fiSplit = $this->fiSplitPayload($comparison->fresh(['bids.partner']), $line);
        $saFi = is_array($composedLine) ? ($composedLine['nulta_sa_fi'] ?? $composedLine['cena'] ?? null) : null;
        $ukSaFi = null;
        if ($saFi !== null) {
            $qtyPick = $this->quantityForTotal($comparison, $line, is_array($composedLine) ? $composedLine : null);
            $ukSaFi = $qtyPick !== null ? round((float) $saFi * $qtyPick, 4) : (is_array($composedLine) ? ($composedLine['ukupno'] ?? null) : null);
        }
        $gridParts = null;
        if ($bidId !== null || ($coverage['rad'] ?? null) || ($coverage['materijal'] ?? null) || ($coverage['combined'] ?? null)) {
            $gridParts = $this->gridPriceWriteForSelectedLine(
                $comparison,
                $line,
                $saFi !== null ? (float) $saFi : null,
                $ukSaFi !== null ? (float) $ukSaFi : null,
                is_string($slot) ? $slot : null,
                null
            );
            try {
                $this->writePredmerGridPrices($comparison->fresh(['bids']), [$gridParts]);
            } catch (\Throwable $e) {
                report($e);
            }
            if (is_array($composedLine)) {
                $composedLine['cena_rad'] = $gridParts['cena_rad'] ?? null;
                $composedLine['cena_materijal'] = $gridParts['cena_materijal'] ?? null;
                if (array_key_exists('cena', $gridParts) && $gridParts['cena'] !== null) {
                    $composedLine['nulta_sa_fi'] = $gridParts['cena'];
                    $composedLine['cena'] = $composedLine['cena'] ?? $gridParts['cena'];
                }
                if (array_key_exists('ukupno', $gridParts)) {
                    $composedLine['ukupno'] = $gridParts['ukupno'];
                }
            }
        } elseif ($bidId === null) {
            // Skidanje izbora — ne briši ručno unete JC, samo ostavi grid/formule.
            $fiSplit = null;
        }

        $removedPredmer = null;
        if ($removeSelectedPrice && $bidId !== null && $removeSlot !== null) {
            $comparison->refresh();
            $line->refresh();
            $slotsAfterRemoval = \App\Support\OfferPriceSlots::forLine($comparison, $line);
            if (($slotsAfterRemoval[$removeSlot] ?? []) === []) {
                $removedPredmer = $this->clearPredmerPriceAfterSelectionRemoval(
                    $comparison,
                    $line,
                    $removeSlot
                );
            }
        }
        if ($removeSelectedPrice) {
            $comparison->refresh()->load(['bids.partner:id,naziv', 'lines.values', 'tender']);
            $composed = $composer->compose($comparison);
            $composedLine = collect($composed['lines'])->firstWhere('line_id', (int) $line->id);
            $selectedNow = $this->selectedValueBreakdown($composed, $comparison);
            $margin = $this->appliedMarginPercent($comparison, $line);
            if (is_array($composedLine)) {
                $fallbackBid = (int) ($coverage['combined'] ?? $coverage['rad'] ?? $coverage['materijal'] ?? 0);
                if (empty($composedLine['source_bid_id']) && $fallbackBid > 0) {
                    $composedLine['source_bid_id'] = $fallbackBid;
                }
                if (empty($composedLine['source_bid_ids']) && $fallbackBid > 0) {
                    $composedLine['source_bid_ids'] = array_values(array_filter(array_unique(array_merge(
                        is_array($coverage['combined_ids'] ?? null) ? $coverage['combined_ids'] : [],
                        is_array($coverage['rad_ids'] ?? null) ? $coverage['rad_ids'] : [],
                        is_array($coverage['materijal_ids'] ?? null) ? $coverage['materijal_ids'] : [],
                        [$fallbackBid]
                    ))));
                }
                $rawUnit = is_numeric($composedLine['cena'] ?? null) ? (float) $composedLine['cena'] : null;
                $qtyNow = $this->quantityForTotal($comparison, $line, $composedLine);
                $composedLine['nulta_cena'] = $rawUnit;
                $composedLine['nulta_ukupno'] = ($rawUnit !== null && $qtyNow !== null)
                    ? round($rawUnit * $qtyNow, 4)
                    : null;
                $composedLine['nulta_sa_fi'] = \App\Support\NultaKalkulacija::withFi($rawUnit, $margin);
                $composedLine['nulta_fi'] = $margin;
                $composedLine['margin_percent'] = $margin;
            }
        }

        return response()->json([
            'success' => true,
            'removed_selected_price' => $removeSelectedPrice,
            'predmer_after_removal' => $removedPredmer,
            'line_id' => (int) $line->id,
            'selected_bid_id' => $coverage['combined'],
            'selected_rad_bid_id' => $coverage['rad'],
            'selected_materijal_bid_id' => $coverage['materijal'],
            'selected_bid_ids' => $coverage['combined_ids'] ?? [],
            'selected_rad_bid_ids' => $coverage['rad_ids'] ?? [],
            'selected_materijal_bid_ids' => $coverage['materijal_ids'] ?? [],
            'izmena_puna' => $izmenaPick['puna'] ?? null,
            'izmena_rad' => $izmenaPick['rad'] ?? null,
            'izmena_materijal' => $izmenaPick['materijal'] ?? null,
            'fali_materijal' => $coverage['fali_materijal'],
            'fali_izvodjenje' => $coverage['fali_izvodjenje'],
            'fali_kolicina' => $coverage['fali_kolicina'] ?? false,
            'qty_short_bid_ids' => $coverage['qty_short_bid_ids'] ?? [],
            'gaps' => $gaps,
            'worked_by_name' => $workerName,
            'worked_names' => $workedNames,
            'worked_sheet' => trim((string) ($line->source_sheet ?? '')),
            'worked_file' => trim((string) ($line->source_file ?? '')),
            'worked_bid_id' => $bidId,
            'popunjeno' => $fillStats['popunjeno'],
            'fill_percent' => $fillStats['percent'],
            'bid_counts' => $fillStats['bid_counts'],
            'line_total' => $fillStats['total'],
            'composed' => $composedLine,
            'fi_split' => $fiSplit,
            'cena_rad' => is_array($gridParts) ? ($gridParts['cena_rad'] ?? null) : null,
            'cena_materijal' => is_array($gridParts) ? ($gridParts['cena_materijal'] ?? null) : null,
            'selected_total' => $selectedNow['total'],
            'selected_by_file' => $selectedNow['by_file'],
            'izlazna_zip_ready' => $comparison->lines->isNotEmpty()
                && $comparison->lines->every(fn ($l) => $comparison->lineIsFullyCovered($l)),
            // Defer full formula paint so the pick response stays fast; client
            // paints composed cena/ukupno immediately then calls refreshFormulas.
            'formula_cells' => [],
            'formula_pending' => $this->comparisonHasFormulaGrids($comparison),
            'totals' => [
                'ukupno' => $composed['total'],
                'selected_count' => $fillStats['filled'],
                'line_count' => $fillStats['total'],
                'included_count' => $composed['included_count'],
                'missing_materijal_count' => $missingMaterijalCount,
            ],
        ]);
    }

    public function refreshFormulas(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        if (! auth()->check()) {
            return response()->json(['message' => 'Prijava je obavezna.'], 401);
        }
        $comparison->load(['lines', 'bids']);

        $calculatedAt = now()->toIso8601String();
        $linker = app(\App\Support\ExcelRecapFormulaLinker::class);
        $origins = $request->input('origins', []);
        if (is_array($origins) && $origins !== []) {
            $linker->setFormulaOrigins($origins);
        }
        $sheet = trim((string) $request->input('sheet', ''));
        if ($sheet !== '' && (! is_array($origins) || $origins === [])) {
            $linker->setFormulaSheet($sheet);
        }
        try {
            // Bez adrese i bez sheeta: ceo workbook. Sheet: samo taj sheet. Adresa: vezane ćelije.
            $formulaCells = $linker->responseCells($comparison->fresh(), []);
            $errors = $linker->errors();
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'ok' => false,
                'calc_phase' => 'excel_formulas',
                'formula_cells' => [],
                'cell_count' => 0,
                'recap_included' => false,
                'recap_cell_count' => 0,
                'calculated_at' => $calculatedAt,
                'errors' => [trim($e->getMessage()) !== '' ? $e->getMessage() : 'Formule nisu izračunate.'],
                'message' => 'Formule nisu uspele',
            ], 500);
        }

        $recapCellCount = 0;
        $recapSheets = [];
        foreach ($formulaCells as $cell) {
            $sheet = trim((string) ($cell['sheet'] ?? ''));
            if ($sheet === '') {
                continue;
            }
            $isRecap = \App\Support\PredmerSheetClassifier::isRecapOrNonPositionSheet($sheet)
                || ExcelSheetCopy::isRecapSheet($comparison, '', $sheet);
            if (! $isRecap) {
                continue;
            }
            $recapCellCount++;
            $recapSheets[$sheet] = true;
        }

        $comparison->refresh();
        $this->markListFiChanged($comparison);
        $comparison->refresh();
        $cacheAt = $comparison->meta['excel_formula_value_cache']['at'] ?? $calculatedAt;
        $hasFormulaGrids = $this->comparisonHasFormulaGrids($comparison);
        // Rekap je u obračunu ako postoje formula gridovi (ceo workbook) ili smo dobili rekap ćelije.
        $recapIncluded = $hasFormulaGrids || $recapCellCount > 0 || $recapSheets !== [];

        return response()->json([
            'success' => true,
            'ok' => true,
            'calc_phase' => 'excel_formulas',
            'formula_cells' => $formulaCells,
            'cell_count' => count($formulaCells),
            'recap_included' => $recapIncluded,
            'recap_cell_count' => $recapCellCount,
            'recap_sheets' => array_keys($recapSheets),
            'calculated_at' => is_string($cacheAt) && $cacheAt !== '' ? $cacheAt : $calculatedAt,
            'errors' => array_values(array_slice($errors, 0, 20)),
            'message' => $errors === []
                ? 'Formule gotove'
                : 'Formule gotove (sa upozorenjima)',
        ]);
    }

    public function calculateListFiRecap(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        $this->abortUnlessCanEditObrada($comparison);
        abort_unless(! $comparison->izlaznaPublished(), 403);

        $this->storeListFiRecap($comparison);

        if ($request->boolean('return_list')) {
            return redirect()
                ->route('offer-comparison.index', array_filter([
                    'tender_id' => $comparison->tender_id,
                    'project_id' => $request->integer('project_id') ?: null,
                ]))
                ->with('success', 'Uporedna rekapitulacija je osvežena.');
        }

        return redirect()
            ->route('offer-comparison.show', $comparison)
            ->with('success', 'Rekapitulacija je obračunata i sačuvana.');
    }

    public function saveRecapGroupOpis(Request $request, OfferComparison $comparison)
    {
        $this->ensureTables();
        $this->abortUnlessCanEditObrada($comparison);
        abort_unless(! $comparison->izlaznaPublished(), 403);

        $data = $request->validate([
            'sheet' => 'required|string|max:255',
            'opis' => 'required|string|max:200',
        ]);

        $comparison->refresh();
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $manual = is_array($meta['recap_manual_opis'] ?? null) ? $meta['recap_manual_opis'] : [];
        $manual[trim($data['sheet'])] = trim($data['opis']);
        $meta['recap_manual_opis'] = $manual;
        $recap = is_array($meta['list_fi_recap'] ?? null) ? $meta['list_fi_recap'] : ['sheets' => []];
        $meta['list_fi_recap'] = $this->applyManualRecapOpis($recap, $manual);
        $comparison->meta = $meta;
        $comparison->save();

        return back()->with('success', 'Opis grupe je upisan.');
    }

    /**
     * Ručno upisan opis zamenjuje „Van grupa”, ili pravi grupu kad sheet nema nijednu.
     *
     * @param  array<string, mixed>  $recap
     * @param  array<string, string>  $manual
     * @return array<string, mixed>
     */
    private function applyManualRecapOpis(array $recap, array $manual): array
    {
        $sheets = is_array($recap['sheets'] ?? null) ? $recap['sheets'] : [];
        foreach ($sheets as $index => $sheet) {
            if (! is_array($sheet)) {
                continue;
            }
            $sheetLabel = trim((string) ($sheet['label'] ?? ''));
            $opis = trim((string) ($manual[$sheetLabel] ?? ''));
            if ($opis === '') {
                continue;
            }
            $groups = is_array($sheet['groups'] ?? null) ? $sheet['groups'] : [];
            $renamed = false;
            foreach ($groups as $groupIndex => $group) {
                if (! is_array($group)) {
                    continue;
                }
                if (trim((string) ($group['label'] ?? '')) !== 'Van grupa') {
                    continue;
                }
                $groups[$groupIndex]['label'] = $opis;
                $renamed = true;
            }
            if (! $renamed && $groups === []) {
                $groups[] = [
                    'label' => $opis,
                    'base' => (float) ($sheet['base'] ?? 0),
                    'fi' => (float) ($sheet['fi'] ?? 0),
                    'margins' => is_array($sheet['margins'] ?? null) ? $sheet['margins'] : [],
                    'margin_label' => (string) ($sheet['margin_label'] ?? '—'),
                    'margin_tip' => (string) ($sheet['margin_tip'] ?? ''),
                    'positions' => is_array($sheet['positions'] ?? null) ? $sheet['positions'] : [],
                    'positions_tip' => (string) ($sheet['positions_tip'] ?? ''),
                ];
            }
            $sheets[$index]['groups'] = array_values($groups);
        }
        $recap['sheets'] = $sheets;

        return $recap;
    }

    private function storeListFiRecap(OfferComparison $comparison): void
    {
        $comparison->loadMissing(['bids', 'lines.values', 'tender', 'sheetStatuses']);
        $recap = $this->listFiRecapsForComparisons(collect([$comparison]))[(int) $comparison->id]
            ?? ['sheets' => []];
        $comparison->refresh();
        $comparison->load('sheetStatuses');
        $readySheetRecap = $this->confirmedSheetsRecap(
            $comparison,
            app(OfferComparisonComposer::class)
        );
        $calculatedAt = now()->toIso8601String();
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $manual = is_array($meta['recap_manual_opis'] ?? null) ? $meta['recap_manual_opis'] : [];
        $recap = $this->applyManualRecapOpis($recap, $manual);
        $meta['list_fi_recap'] = $recap;
        $meta['ready_sheet_recap'] = $readySheetRecap;
        $meta['list_fi_recap_calculated_at'] = $calculatedAt;
        $comparison->meta = $meta;
        $comparison->save();
    }

    private function comparisonHasFormulaGrids(OfferComparison $comparison): bool
    {
        $grids = $comparison->meta['excel_formula_grids'] ?? null;
        if (is_array($grids) && $grids !== []) {
            return true;
        }
        // Phase 1: formula grids live in sheet blobs when meta is light.
        if ((int) ($comparison->meta['sheet_blobs'] ?? 0) !== 1) {
            return false;
        }
        $store = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class);
        if (! $store->tableReady()) {
            return false;
        }

        return \App\Models\OfferComparisonSheetBlob::query()
            ->where('offer_comparison_id', $comparison->id)
            ->exists();
    }

    /**
     * @return list<array{line_id: int, index: int, formatted: string}>
     */
    private function formulaCellsAfterPriceChoice(OfferComparison $comparison, ?OfferComparisonLine $line = null): array
    {
        try {
            // Always recalculate the full workbook (recap SUMs need every sheet).
            // Optional sheet hint only limits paint output for the active sheet + recap.
            $sheets = [];
            if ($line !== null) {
                $title = trim((string) ($line->source_sheet ?? ''));
                if ($title !== '') {
                    $sheets[] = $title;
                }
            }

            return app(\App\Support\ExcelRecapFormulaLinker::class)->responseCells(
                $comparison->fresh(),
                $sheets
            );
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    public function downloadObradaDokument(
        Request $request,
        OfferComparison $comparison,
        OfferComparisonComposer $composer,
        OfferComparisonExcelWriter $writer
    ) {
        $this->ensureTables();

        $data = $request->validate([
            'line_ids' => 'required|array|min:1|max:5000',
            'line_ids.*' => 'integer',
        ]);

        $comparison->load(['bids.partner:id,naziv', 'lines.values', 'tender']);
        $allowed = $comparison->lines->pluck('id')->map(fn ($id) => (int) $id)->flip();
        $ids = [];
        foreach ($data['line_ids'] as $id) {
            $id = (int) $id;
            if ($id > 0 && $allowed->has($id) && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return back()->with('error', 'Nema vidljivih pozicija za preuzimanje.');
        }

        $margin = $this->marginPercent($comparison);
        $factor = 1 + ($margin / 100);
        $byId = collect($composer->compose($comparison)['lines'] ?? [])->keyBy(fn ($line) => (int) ($line['line_id'] ?? 0));
        $lines = [];
        $total = 0.0;
        foreach ($ids as $id) {
            $line = $byId->get($id);
            if (! is_array($line)) {
                continue;
            }
            $line['included'] = true;
            $base = $line['cena'] !== null && $line['cena'] !== '' ? (float) $line['cena'] : null;
            $priced = $base !== null ? round($base * $factor, 4) : null;
            $qty = $line['kolicina'] !== null && $line['kolicina'] !== '' ? (float) $line['kolicina'] : null;
            if ($qty !== null && $priced !== null) {
                $line['ukupno'] = round($qty * $priced, 4);
                $total += $line['ukupno'];
            } elseif ($line['ukupno'] !== null && $line['ukupno'] !== '') {
                $line['ukupno'] = round((float) $line['ukupno'] * $factor, 4);
                $total += $line['ukupno'];
            }
            $lines[] = $line;
        }

        $path = $writer->write($comparison, [
            'lines' => $lines,
            'total' => round($total, 2),
            'margin_percent' => $margin,
        ], 'Obrada');
        $filename = $this->exportFilename($comparison, 'dokument-obrade');

        return $this->downloadMaskedIfNeeded($comparison, $path, $filename);
    }

    /**
     * Excel sa pečatiranim / izabranim cenama jedne ponude (partner).
     */
    public function exportBidPrices(
        Request $request,
        OfferComparison $comparison,
        OfferComparisonComposer $composer,
        OfferComparisonExcelWriter $writer
    ) {
        $this->ensureTables();

        $data = $request->validate([
            'bid_id' => 'required|integer',
            'line_ids' => 'nullable|array|max:5000',
            'line_ids.*' => 'integer',
        ]);

        $comparison->load(['bids.partner:id,naziv', 'lines.values', 'tender']);
        $bid = $comparison->bids->firstWhere('id', (int) $data['bid_id']);
        abort_unless($bid, 422, 'Ponuda nije deo ovog poređenja.');

        $bidId = (int) $bid->id;
        $pecat = is_array($comparison->meta['pecat_linije'] ?? null) ? $comparison->meta['pecat_linije'] : [];
        $allowed = $comparison->lines->pluck('id')->map(fn ($id) => (int) $id)->flip();

        $requestedIds = [];
        foreach ($data['line_ids'] ?? [] as $id) {
            $id = (int) $id;
            if ($id > 0 && $allowed->has($id) && ! in_array($id, $requestedIds, true)) {
                $requestedIds[] = $id;
            }
        }
        $candidateIds = $requestedIds !== []
            ? $requestedIds
            : $comparison->lines->pluck('id')->map(fn ($id) => (int) $id)->all();

        $matchedIds = [];
        foreach ($candidateIds as $lineId) {
            $line = $comparison->lines->firstWhere('id', $lineId);
            if (! $line) {
                continue;
            }
            $pecatRow = is_array($pecat[(string) $lineId] ?? null) ? $pecat[(string) $lineId] : null;
            if (is_array($pecatRow) && (int) ($pecatRow['bid_id'] ?? 0) === $bidId) {
                $matchedIds[] = $lineId;
                continue;
            }
            $slots = \App\Support\OfferPriceSlots::forLine($comparison, $line);
            if (in_array($bidId, \App\Support\OfferPriceSlots::allBidIds($slots), true)) {
                $matchedIds[] = $lineId;
                continue;
            }
            if (
                (int) ($line->selected_bid_id ?? 0) === $bidId
                || (int) ($line->selected_rad_bid_id ?? 0) === $bidId
                || (int) ($line->selected_materijal_bid_id ?? 0) === $bidId
            ) {
                $matchedIds[] = $lineId;
            }
        }

        if ($matchedIds === []) {
            return back()->with('error', 'Nema pečatiranih ni izabranih cena za ovu ponudu.');
        }

        $byId = collect($composer->compose($comparison)['lines'] ?? [])->keyBy(fn ($line) => (int) ($line['line_id'] ?? 0));
        $lines = [];
        $total = 0.0;
        $partnerLabel = $bid->displayLabel();

        foreach ($matchedIds as $lineId) {
            $composed = $byId->get($lineId);
            $lineModel = $comparison->lines->firstWhere('id', $lineId);
            if (! is_array($composed) && ! $lineModel) {
                continue;
            }
            $row = is_array($composed) ? $composed : [
                'line_id' => $lineId,
                'redni_broj' => $lineModel->redni_broj,
                'sifra' => $lineModel->sifra,
                'opis' => $lineModel->opis,
                'jm' => $lineModel->jm,
                'kolicina' => $lineModel->predmer_kolicina,
                'isporuka' => $lineModel->predmer_isporuka,
            ];
            $row['included'] = true;
            $row['source'] = $partnerLabel;
            $row['oznaka'] = '';

            $pecatRow = is_array($pecat[(string) $lineId] ?? null) ? $pecat[(string) $lineId] : null;
            if (is_array($pecatRow) && (int) ($pecatRow['bid_id'] ?? 0) === $bidId) {
                $cena = isset($pecatRow['cena']) && is_numeric($pecatRow['cena']) ? (float) $pecatRow['cena'] : null;
                $ukupno = isset($pecatRow['ukupno']) && is_numeric($pecatRow['ukupno']) ? (float) $pecatRow['ukupno'] : null;
                $row['cena'] = $cena;
                $row['ukupno'] = $ukupno;
                $row['oznaka'] = 'pečat'
                    .(isset($pecatRow['margin_percent']) ? ' FI '.(float) $pecatRow['margin_percent'].'%' : '');
            } else {
                $unit = $lineModel ? $this->stampUnitPrice($comparison, $lineModel, $bid) : null;
                $qty = $lineModel ? $this->predmerQuantity($comparison, $lineModel) : (
                    isset($row['kolicina']) && is_numeric($row['kolicina']) ? (float) $row['kolicina'] : null
                );
                $row['cena'] = $unit;
                $row['ukupno'] = ($unit !== null && $qty !== null) ? round($unit * $qty, 4) : ($row['ukupno'] ?? null);
                $row['oznaka'] = 'izbor';
            }

            if ($row['ukupno'] !== null && $row['ukupno'] !== '') {
                $total += (float) $row['ukupno'];
            }
            $lines[] = $row;
        }

        if ($lines === []) {
            return back()->with('error', 'Nema pečatiranih ni izabranih cena za ovu ponudu.');
        }

        $sheetTitle = 'Cene '.$partnerLabel;
        $path = $writer->write($comparison, [
            'lines' => $lines,
            'total' => round($total, 2),
        ], $sheetTitle);
        $slug = \Illuminate\Support\Str::slug(mb_substr($partnerLabel, 0, 40)) ?: 'partner';
        $filename = $this->exportFilename($comparison, 'cene-'.$slug);

        return $this->downloadMaskedIfNeeded($comparison, $path, $filename);
    }

    public function downloadStyledIzlazna(
        Request $request,
        OfferComparison $comparison,
        OfferComparisonStyledIzlaznaExporter $exporter
    ) {
        $this->ensureTables();

        try {
            $comparison->loadMissing('tender');
            $allowIncomplete = $this->canDownloadIzlaznaAnytime($comparison);
            $includeExtra = $request->boolean('dodatne');
            $includeNulla = $request->has('nulla') ? $request->boolean('nulla') : true;
            $path = $exporter->buildZip($comparison->fresh(['bids', 'lines.values', 'tender']), $allowIncomplete, $includeExtra, $includeNulla);
            $this->appendSelectedPackDocs($exporter, $path, $comparison, $request->input('pack_file_ids', []));
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $kind = $includeExtra ? 'izlazna-ponuda-sa-dodatnim' : 'izlazna-ponuda';
        $name = preg_replace('/\.xlsx$/i', '.zip', $this->exportFilename($comparison, $kind))
            ?: 'izlazna-ponuda.zip';

        return $this->downloadMaskedIfNeeded($comparison, $path, $name);
    }

    public function tenderPackDocsJson(OfferComparison $comparison)
    {
        $this->ensureTables();
        $comparison->loadMissing('tender');
        if (! $comparison->tender) {
            return response()->json(['files' => [], 'message' => 'Analiza nije vezana za tender.']);
        }

        $selected = is_array($comparison->meta['izlazna_pack_file_ids'] ?? null)
            ? array_values(array_filter(array_map('strval', $comparison->meta['izlazna_pack_file_ids'])))
            : [];

        return response()->json([
            'files' => $this->tenderPackDocuments($comparison->tender),
            'selected' => $selected,
        ]);
    }

    public function formIzlazna(
        OfferComparison $comparison,
        OfferComparisonComposer $composer,
        OfferComparisonExcelWriter $writer
    ) {
        $this->ensureTables();

        if (! $comparison->tender_id) {
            return back()->with('error', 'Izlazna ponuda se formira samo kada je analiza vezana za tender.');
        }

        $comparison->load(['tender', 'bids.partner:id,naziv', 'lines.values']);
        $tender = $comparison->tender;
        if (! $tender) {
            return back()->with('error', 'Tender nije pronađen.');
        }

        $composed = $composer->compose($comparison);
        $path = $writer->write($comparison, $composed, 'Predmer');
        $filename = $this->exportFilename($comparison, 'izlazna-ponuda');

        $lastVersion = TenderPonuda::where('tender_id', $tender->id)->max('verzija_br') ?? 0;
        $nextVersion = (int) $lastVersion + 1;
        $folderPath = 'Tenderi/'.$tender->name.'/Tenderske Ponude/Ponuda_'.$nextVersion;

        try {
            $uploaded = (new TenderStorage)->uploadFile(
                $folderPath,
                $this->excelAsUploadedFile($path, $filename)
            );

            $ponuda = TenderPonuda::create([
                'tender_id' => $tender->id,
                'user_id' => Auth::id(),
                'prihvacena' => 'ne',
                'vrednost' => $composed['total'] ?: null,
                'valuta' => 'EUR',
                'verzija_br' => $nextVersion,
                'napomene' => 'Formirano iz analize ponuda #'.$comparison->id,
            ]);

            TenderDocument::create([
                'tender_id' => $tender->id,
                'tender_ponuda_id' => $ponuda->id,
                'folder_id' => $uploaded['folder_id'],
                'file_id' => $uploaded['file_id'],
                'name' => $uploaded['name'],
                'path' => $folderPath,
                'link' => 'https://drive.google.com/file/d/'.$uploaded['file_id'].'/view',
            ]);

            $meta = $comparison->meta ?? [];
            $meta['izlazna_ponuda_id'] = $ponuda->id;
            $meta['izlazna_ponuda_file_id'] = $uploaded['file_id'];
            $comparison->update(['meta' => $meta]);
        } catch (\Throwable $e) {
            if (is_file($path)) {
                @unlink($path);
            }

            return back()->with('error', 'Nije uspelo formiranje izlazne ponude: '.$e->getMessage());
        }

        if (is_file($path)) {
            @unlink($path);
        }

        return redirect()
            ->route('tender-ponuda', $tender->id)
            ->with('success', 'Izlazna ponuda v'.$nextVersion.' je formirana iz analize.');
    }

    public function formOsnovniPredmer(
        OfferComparison $comparison,
        OfferComparisonComposer $composer,
        OfferComparisonExcelWriter $writer
    ) {
        $this->ensureTables();

        $comparison->load(['tender', 'bids.partner:id,naziv', 'lines.values']);
        $composed = $composer->compose($comparison);
        $path = $writer->write($comparison, $composed, 'Predmer');
        $filename = $this->exportFilename($comparison, 'osnovni-predmer');

        $tender = $comparison->tender;
        if ($tender) {
            try {
                $uploaded = (new TenderStorage)->uploadFile(
                    'Tenderi/'.$tender->name.'/Analiza ponuda',
                    $this->excelAsUploadedFile($path, $filename)
                );
                $meta = $comparison->meta ?? [];
                $meta['osnovni_predmer_file_id'] = $uploaded['file_id'] ?? null;
                $meta['osnovni_predmer_url'] = $uploaded['webViewLink']
                    ?? (isset($uploaded['file_id'])
                        ? 'https://drive.google.com/file/d/'.$uploaded['file_id'].'/view'
                        : null);
                $comparison->update(['meta' => $meta]);
            } catch (\Throwable $e) {
                \Log::warning('Osnovni predmer Drive upload failed', [
                    'comparison_id' => $comparison->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $this->downloadMaskedIfNeeded($comparison, $path, $filename);
    }

    /**
     * @return \Illuminate\Http\RedirectResponse|null
     */
    private function openOrCreateProjectAnalysis(Request $request, int $projectId, ?int $tenderId)
    {
        $existingProjectAnalysis = $this->projectAnalysis($projectId);
        if ($existingProjectAnalysis) {
            return redirect()
                ->route('offer-comparison.show', $existingProjectAnalysis)
                ->with('success', 'Otvorena je postojeća projektna analiza.');
        }

        $approvedGrid = $this->approvedOutgoingGridSource($tenderId, $projectId);
        if (! $approvedGrid) {
            return null;
        }

        return $this->createProjectAnalysisFromApprovedGrid(
            $request,
            $approvedGrid,
            $projectId,
            $tenderId
        );
    }

    private function projectAnalysis(int $projectId): ?OfferComparison
    {
        return OfferComparison::query()
            ->where('project_id', $projectId)
            ->latest('id')
            ->get()
            ->first(static fn (OfferComparison $comparison): bool => (bool) data_get(
                $comparison->meta,
                'realization_analysis',
                false
            ));
    }

    private function approvedOutgoingGridSource(?int $tenderId, int $projectId): ?OfferComparison
    {
        $query = OfferComparison::query()
            ->where('status', 'ready')
            ->where(function ($q) use ($tenderId, $projectId) {
                $q->where('project_id', $projectId);
                if ($tenderId) {
                    $q->orWhere('tender_id', $tenderId);
                }
            })
            ->where(function ($q) {
                $q->whereNull('meta->realization_analysis')
                    ->orWhere('meta->realization_analysis', false);
            })
            ->latest('id');

        foreach ($query->get() as $comparison) {
            $ponudaId = (int) data_get($comparison->meta, 'izlazna_ponuda_id', 0);
            if ($ponudaId > 0 && TenderPonuda::query()
                ->whereKey($ponudaId)
                ->where('prihvacena', 'da')
                ->exists()) {
                return $comparison;
            }

            if (! Schema::hasTable('offer_comparison_izlazna_drafts')) {
                continue;
            }
            $publishedApproved = $comparison->izlaznaDrafts()
                ->where('status', 'published')
                ->whereNotNull('tender_ponuda_id')
                ->whereHas('tenderPonuda', fn ($q) => $q->where('prihvacena', 'da'))
                ->exists();
            if ($publishedApproved) {
                return $comparison;
            }
        }

        return null;
    }

    private function createProjectAnalysisFromApprovedGrid(
        Request $request,
        OfferComparison $source,
        int $projectId,
        ?int $tenderId
    ) {
        $source->load(['lines.values', 'bids']);
        app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class)->hydrateAll($source);

        $sourceMeta = is_array($source->meta) ? $source->meta : [];
        $sourcePonudaId = (int) data_get($sourceMeta, 'izlazna_ponuda_id', 0);
        $meta = $sourceMeta;
        unset(
            $meta['izlazna_ponuda_id'],
            $meta['izlazna_ponuda_file_id'],
            $meta['izlazna_draft_id'],
            $meta['pecat_linije'],
            $meta['izbor_fi'],
            $meta['jc_izmena_pick'],
            $meta['jc_izmena_amount'],
            $meta['price_slot_picks']
        );
        $meta['realization_analysis'] = true;
        $meta['predmer_source'] = 'approved_outgoing_grid';
        $meta['project_analysis_source_comparison_id'] = (int) $source->id;
        $meta['project_analysis_source_ponuda_id'] = $sourcePonudaId ?: null;
        $meta['project_analysis_zero_columns'] = true;
        $meta['project_analysis_nulta'] = $this->snapshotApprovedNulta($source);

        try {
            $comparison = DB::transaction(function () use ($request, $source, $projectId, $tenderId, $meta) {
                $comparison = OfferComparison::create([
                    'project_id' => $projectId,
                    'tender_id' => $tenderId,
                    'user_id' => Auth::id(),
                    'title' => $request->input('title') ?: 'Projektna analiza · '.now()->format('d.m.Y H:i'),
                    'predmer_name' => $source->predmer_name ?: 'Predmer iz odobrene izlazne ponude',
                    'status' => 'ready',
                    'meta' => $meta,
                ]);

                $lineIdMap = [];
                foreach ($source->lines as $line) {
                    $copy = $line->only([
                        'match_key', 'sifra', 'redni_broj', 'opis', 'jm', 'source_sheet', 'source_file',
                        'predmer_kolicina', 'predmer_cena', 'predmer_ukupno', 'predmer_isporuka',
                        'in_predmer', 'sort_order',
                    ]);
                    $copy['offer_comparison_id'] = $comparison->id;
                    $copy['selected_bid_id'] = null;
                    $copy['selected_rad_bid_id'] = null;
                    $copy['selected_materijal_bid_id'] = null;
                    $newLine = OfferComparisonLine::create($copy);
                    $lineIdMap[(string) $line->id] = (int) $newLine->id;
                }

                // Nulta kalkulacija je sačuvana po ID-u linije; pri kopiranju
                // grida ID-jevi linija se menjaju, zato ih preslikaj na novi grid.
                // meta je cast niz — ne sme se menjati preko $comparison->meta['kljuc'].
                $savedMeta = is_array($comparison->meta) ? $comparison->meta : [];
                $nultaFi = is_array($savedMeta['nulta_fi'] ?? null) ? $savedMeta['nulta_fi'] : [];
                if ($nultaFi !== []) {
                    $remapped = [];
                    foreach ($nultaFi as $oldLineId => $value) {
                        $newLineId = $lineIdMap[(string) $oldLineId] ?? null;
                        if ($newLineId) {
                            $remapped[(string) $newLineId] = $value;
                        }
                    }
                    $savedMeta['nulta_fi'] = $remapped;
                }

                $nultaSnapshot = is_array($savedMeta['project_analysis_nulta'] ?? null)
                    ? $savedMeta['project_analysis_nulta']
                    : [];
                if ($nultaSnapshot !== []) {
                    $remappedNulta = [];
                    foreach ($nultaSnapshot as $oldLineId => $value) {
                        $newLineId = $lineIdMap[(string) $oldLineId] ?? null;
                        if ($newLineId && is_array($value)) {
                            $remappedNulta[(string) $newLineId] = $value;
                        }
                    }
                    $savedMeta['project_analysis_nulta'] = $remappedNulta;
                }

                $blobStore = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class);
                $comparison->meta = $blobStore->replaceAllAndStripMeta($comparison, $savedMeta);
                $comparison->update([
                    'status' => 'ready',
                    'meta' => $comparison->meta,
                    'error_message' => null,
                ]);

                return $comparison;
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Projektna analiza nije kreirana: '.$e->getMessage());
        }

        return redirect()
            ->route('offer-comparison.show', $comparison)
            ->with('success', 'Projektna analiza je otvorena iz odobrenog izlaznog grida, sa predmerom i nultim kolonama.');
    }

    /**
     * Nulta jedinična iz odobrenog grida, pre kopiranja (ključevi su stari ID-jevi linija).
     *
     * @return array<string, array<string, mixed>>
     */
    private function snapshotApprovedNulta(OfferComparison $source): array
    {
        $composed = app(OfferComparisonComposer::class)->compose($source);
        $byId = [];
        foreach ($composed['lines'] as $row) {
            $byId[(int) ($row['line_id'] ?? 0)] = $row;
        }

        $out = [];
        foreach ($source->lines as $line) {
            $row = $byId[(int) $line->id] ?? null;
            if (! is_array($row)) {
                continue;
            }
            $bidIds = is_array($row['source_bid_ids'] ?? null) ? $row['source_bid_ids'] : [];
            if ($bidIds === [] && empty($row['source_bid_id'])) {
                continue;
            }
            if (! isset($row['cena']) || ! is_numeric($row['cena'])) {
                continue;
            }
            $cena = round((float) $row['cena'], 4);
            $qty = $line->predmer_kolicina !== null ? (float) $line->predmer_kolicina : null;
            $fi = NultaKalkulacija::percent($source, (int) $line->id);
            $payload = [
                'cena' => $cena,
                'ukupno' => $qty !== null ? round($cena * $qty, 4) : null,
                'fi_percent' => $fi,
                'jm' => $line->jm,
                'kolicina' => $qty,
                'isporuka' => $line->predmer_isporuka,
            ];
            $out[(string) $line->id] = array_filter(
                $payload,
                static fn ($value) => $value !== null && $value !== ''
            );
        }

        return $out;
    }

    private function collectListaDocuments(?int $tenderId, ?int $projectId, ?int $grupaId = null, bool $excelOnly = false)
    {
        if (! Schema::hasTable('lista_ponudas') || ! Schema::hasTable('ponuda_dokuments')) {
            return collect();
        }

        $listaQuery = ListaPonuda::query()
            ->with(['poslovniPartner:id,naziv', 'documents', 'grupaRadova:id,sifra,naziv', 'grupeRadova:id,sifra,naziv']);

        // Isti opseg kao /analiza-ponuda: lista upita za tender, plus vezani projekat
        if ($tenderId) {
            $relatedProjectIds = Project::query()->where('tender_id', $tenderId)->pluck('id');
            if ($projectId) {
                $relatedProjectIds = $relatedProjectIds->push($projectId)->unique()->values();
            }
            $listaQuery->where(function ($q) use ($tenderId, $relatedProjectIds) {
                $q->where('tender_id', $tenderId);
                if ($relatedProjectIds->isNotEmpty()) {
                    $q->orWhereIn('project_id', $relatedProjectIds);
                }
            });
        } elseif ($projectId) {
            $tenderFromProject = Project::query()->where('id', $projectId)->value('tender_id');
            $listaQuery->where(function ($q) use ($projectId, $tenderFromProject) {
                $q->where('project_id', $projectId);
                if ($tenderFromProject) {
                    $q->orWhere('tender_id', $tenderFromProject);
                }
            });
        } else {
            return collect();
        }

        if ($grupaId) {
            $listaQuery->where(function ($q) use ($grupaId) {
                $q->where('grupa_radova_id', $grupaId)
                    ->orWhereHas('grupeRadova', fn ($g) => $g->where('grupa_radovas.id', $grupaId));
            });
        }

        $out = collect();
        $seenKeys = [];
        $excludeDriveIds = $this->driveFileIdsUsedInOpenIzlaznaDrafts($tenderId, $projectId);
        $excludeListaIds = $this->listaPonudaIdsUsedInOpenIzlaznaDrafts($tenderId, $projectId);

        foreach ($listaQuery->latest()->limit(500)->get() as $lista) {
            if (isset($excludeListaIds[(int) $lista->id])) {
                continue;
            }

            $partnerName = $lista->poslovniPartner?->naziv
                ?: ($lista->poslovni_partner_name ?: $lista->naziv_ponudjaca ?: 'Ponuda #'.$lista->id);
            $partnerId = $lista->poslovni_partner_id;

            $grupe = collect();
            if ($lista->grupaRadova) {
                $grupe->push($lista->grupaRadova);
            }
            foreach ($lista->grupeRadova as $g) {
                $grupe->push($g);
            }
            $grupe = $grupe->unique('id')->values();
            $grupaIds = $grupe->pluck('id')->map(fn ($id) => (int) $id)->all();
            $grupaLabels = $grupe->map(fn ($g) => trim(($g->sifra ? $g->sifra.' — ' : '').$g->naziv))->filter()->values()->all();
            $grupaLabel = $grupaLabels !== [] ? implode(', ', $grupaLabels) : 'Bez kategorije';

            foreach ($lista->documents as $doc) {
                /** @var PonudaDokument $doc */
                $fid = trim((string) ($doc->google_file_id ?: ''));
                if ($fid === '') {
                    // path ponekad drži file id
                    $path = trim((string) ($doc->path ?: ''));
                    if ($path !== '' && ! str_contains($path, '/') && ! str_contains($path, '\\')) {
                        $fid = $path;
                    }
                }
                if ($fid === '') {
                    continue;
                }
                if (isset($excludeDriveIds[$fid])) {
                    continue;
                }

                $filename = (string) ($doc->filename ?: '');
                if ($this->looksLikePdf($filename)) {
                    continue;
                }
                $isExcel = $this->looksLikeExcel($filename);
                if ($excelOnly && ! $isExcel) {
                    continue;
                }

                $dedupeKey = $fid.'|'.$doc->id;
                if (isset($seenKeys[$dedupeKey])) {
                    continue;
                }
                $seenKeys[$dedupeKey] = true;

                $fileLabel = $filename !== '' ? $filename : ('dokument-'.$doc->id);
                $out->push([
                    'lista_ponuda_id' => $lista->id,
                    'dokument_id' => $doc->id,
                    'drive_file_id' => $fid,
                    'file_name' => $fileLabel,
                    'file_url' => 'https://drive.google.com/file/d/'.$fid.'/view',
                    'partner_id' => $partnerId,
                    'partner_name' => $partnerName,
                    'label' => $partnerName,
                    'grupa_ids' => $grupaIds,
                    'grupa_label' => $grupaLabel,
                    'is_excel' => $isExcel,
                    'is_pdf' => $this->looksLikePdf($filename),
                    'option_label' => $partnerName.' · '.$grupaLabel.' · '.$fileLabel
                        .($isExcel ? '' : ($this->looksLikePdf($filename) ? ' (PDF)' : ' (nije Excel)')),
                ]);
            }
        }

        return $out
            ->sortBy([
                ['is_excel', 'desc'],
                ['option_label', 'asc'],
            ])
            ->values();
    }

    /**
     * Drive file ID-jevi ponuda koje su već u analizi sa neobjavljenim izlaznim draftom.
     *
     * @return array<string, true>
     */
    private function driveFileIdsUsedInOpenIzlaznaDrafts(?int $tenderId, ?int $projectId): array
    {
        $comparisonIds = $this->comparisonIdsWithOpenIzlaznaDraft($tenderId, $projectId);
        if ($comparisonIds === []) {
            return [];
        }

        return OfferComparisonBid::query()
            ->whereIn('offer_comparison_id', $comparisonIds)
            ->whereNotNull('drive_file_id')
            ->pluck('drive_file_id')
            ->map(fn ($id) => trim((string) $id))
            ->filter()
            ->unique()
            ->mapWithKeys(fn ($id) => [$id => true])
            ->all();
    }

    /**
     * @return array<int, true>
     */
    private function listaPonudaIdsUsedInOpenIzlaznaDrafts(?int $tenderId, ?int $projectId): array
    {
        $comparisonIds = $this->comparisonIdsWithOpenIzlaznaDraft($tenderId, $projectId);
        if ($comparisonIds === []) {
            return [];
        }

        return OfferComparisonBid::query()
            ->whereIn('offer_comparison_id', $comparisonIds)
            ->whereNotNull('lista_ponuda_id')
            ->pluck('lista_ponuda_id')
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->mapWithKeys(fn ($id) => [$id => true])
            ->all();
    }

    /**
     * @return list<int>
     */
    private function comparisonIdsWithOpenIzlaznaDraft(?int $tenderId, ?int $projectId): array
    {
        if (! Schema::hasTable('offer_comparisons') || ! Schema::hasTable('offer_comparison_izlazna_drafts')) {
            return [];
        }
        if (! $tenderId && ! $projectId) {
            return [];
        }

        $q = OfferComparison::query()
            ->whereHas('izlaznaDrafts', fn ($d) => $d->where('status', '!=', 'published'));

        if ($tenderId) {
            $q->where('tender_id', $tenderId);
        } elseif ($projectId) {
            $q->where('project_id', $projectId);
        }

        return $q->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function resolveIdParam(Request $request, string $key): ?int
    {
        $raw = $request->input($key);
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_int($raw) || (is_string($raw) && ctype_digit($raw))) {
            $id = (int) $raw;

            return $id > 0 ? $id : null;
        }
        if (is_string($raw) && preg_match('/(\d+)/', $raw, $m)) {
            $id = (int) $m[1];

            return $id > 0 ? $id : null;
        }

        return null;
    }

    private function looksLikeExcel(string $filename): bool
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return in_array($ext, ['xlsx', 'xls', 'xlsm', 'csv'], true);
    }

    private function looksLikePdf(string $filename): bool
    {
        return strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'pdf';
    }

    /**
     * Dokumenti finalne verzije: prihvaćena ponuda, inače poslednja verzija.
     *
     * @return array{folder: string, verzija_br: int, prihvacena: bool, label: string, files: list<array{file_id: string, name: string, path: string, url: string}>}
     */
    private function finalVersionDocuments(Tender $tender): array
    {
        $resolved = app(\App\Services\Predmer\TenderLatestPonudaPathResolver::class)->resolve($tender);
        $folder = (string) ($resolved['folder_path'] ?? '');
        $files = [];
        if ($folder !== '') {
            $this->walkFinalVersionFiles(new TenderStorage, $folder, $files);
        }
        usort($files, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return [
            'folder' => $folder,
            'verzija_br' => (int) ($resolved['verzija_br'] ?? 0),
            'prihvacena' => (bool) ($resolved['prihvacena'] ?? false),
            'label' => (string) ($resolved['source_label'] ?? ''),
            'files' => array_slice($files, 0, 40),
        ];
    }

    /**
     * @param  list<array{file_id: string, name: string, path: string, url: string}>  $files
     */
    private function walkFinalVersionFiles(TenderStorage $storage, string $folder, array &$files): void
    {
        if (count($files) >= 40) {
            return;
        }
        try {
            $items = $storage->listContentsReliable($folder, false);
        } catch (\Throwable) {
            return;
        }
        foreach ($items as $item) {
            if (! is_object($item) || ! method_exists($item, 'type') || ! method_exists($item, 'path')) {
                continue;
            }
            if ($item->type() === 'dir') {
                $this->walkFinalVersionFiles($storage, (string) $item->path(), $files);
                continue;
            }
            if ($item->type() !== 'file') {
                continue;
            }
            $path = (string) $item->path();
            $name = basename($path);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $mimeType = $this->driveItemMimeType($item);
            $supportedByName = in_array($ext, ['xlsx', 'xls', 'xlsm', 'csv', 'pdf'], true);
            $supportedByMime = in_array($mimeType, [
                'application/pdf',
                'text/csv',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.google-apps.spreadsheet',
                'application/vnd.google-apps.document',
            ], true);
            if ($name === '' || str_starts_with($name, '~$') || (! $supportedByName && ! $supportedByMime)) {
                continue;
            }
            $fileId = $this->driveItemFileId($item);
            if ($fileId === null) {
                continue;
            }
            $files[] = [
                'file_id' => $fileId,
                'name' => $name,
                'path' => $path,
                'url' => 'https://drive.google.com/file/d/'.$fileId.'/view',
            ];
            if (count($files) >= 40) {
                return;
            }
        }
    }

    private function collectDobijenTenderOffers(Tender $tender, ?int $projectId)
    {
        $docs = $this->collectListaDocuments((int) $tender->id, $projectId, null, false);
        $date = $tender->rok_za_predaju ?? $tender->created_at;
        if (! $date) {
            return $docs->filter(fn (array $doc) => $this->listaBelongsToTender((int) $doc['lista_ponuda_id'], (int) $tender->id))->values();
        }
        $day = $date->toDateString();
        $allowed = ListaPonuda::query()
            ->where('tender_id', $tender->id)
            ->where(function ($query) use ($day) {
                $query->whereDate('datum_ponude', $day)
                    ->orWhere(function ($inner) use ($day) {
                        $inner->whereNull('datum_ponude')->whereDate('created_at', $day);
                    });
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $allowed = array_flip($allowed);

        return $docs
            ->filter(fn (array $doc) => isset($allowed[(int) ($doc['lista_ponuda_id'] ?? 0)]))
            ->values();
    }

    private function listaBelongsToTender(int $listaId, int $tenderId): bool
    {
        if ($listaId <= 0) {
            return false;
        }

        return ListaPonuda::query()
            ->whereKey($listaId)
            ->where('tender_id', $tenderId)
            ->exists();
    }

    /**
     * Excel predmer iz tenderske dokumentacije tendera (bez izlaznih ponuda, ulaznih ponuda i analize).
     *
     * @return list<array{file_id: string, name: string, path: string, url: string}>
     */
    private function predmerFilesFromTenderDokumentacija(Tender $tender): array
    {
        $storage = new TenderStorage;
        $files = [];
        $this->walkTenderPredmerFiles(
            $storage,
            'Tenderi/'.$tender->name,
            [
                'tenderske ponude',
                'tenderskeponude',
                'zapisnicisastanaka',
                'analiza ponuda',
                'ulazne ponude',
            ],
            $files
        );
        usort($files, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return array_slice($files, 0, 20);
    }

    /**
     * Svi fajlovi iz tenderske dokumentacije za paket investitoru (ne samo Excel).
     *
     * @return list<array{file_id: string, name: string, path: string}>
     */
    private function tenderPackDocuments(Tender $tender): array
    {
        $storage = new TenderStorage;
        $files = [];
        $this->walkTenderPackFiles(
            $storage,
            'Tenderi/'.$tender->name,
            [
                'tenderske ponude',
                'tenderskeponude',
                'zapisnicisastanaka',
                'analiza ponuda',
                'ulazne ponude',
            ],
            $files
        );
        usort($files, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return array_slice($files, 0, 80);
    }

    /**
     * @param  list<string>  $excludeDirs
     * @param  list<array{file_id: string, name: string, path: string}>  $files
     */
    private function walkTenderPackFiles(TenderStorage $storage, string $folder, array $excludeDirs, array &$files): void
    {
        if (count($files) >= 80) {
            return;
        }

        try {
            $items = $storage->listContentsReliable($folder, false);
        } catch (\Throwable) {
            return;
        }

        foreach ($items as $item) {
            if (! is_object($item) || ! method_exists($item, 'type') || ! method_exists($item, 'path')) {
                continue;
            }
            if ($item->type() === 'dir') {
                $dirName = mb_strtolower(basename((string) $item->path()));
                if (in_array($dirName, $excludeDirs, true)) {
                    continue;
                }
                $this->walkTenderPackFiles($storage, (string) $item->path(), $excludeDirs, $files);
                continue;
            }
            if ($item->type() !== 'file') {
                continue;
            }

            $path = (string) $item->path();
            $name = basename($path);
            if ($name === '' || str_starts_with($name, '~$')) {
                continue;
            }
            $fileId = $this->driveItemFileId($item);
            if ($fileId === null) {
                continue;
            }
            $files[] = [
                'file_id' => $fileId,
                'name' => $name,
                'path' => $path,
            ];
            if (count($files) >= 80) {
                return;
            }
        }
    }

    /**
     * @param  mixed  $raw
     * @return list<string>
     */
    private function normalizePackFileIds($raw): array
    {
        if (! is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $id) {
            $id = trim((string) $id);
            if ($id === '' || isset($ids[$id])) {
                continue;
            }
            $ids[$id] = $id;
            if (count($ids) >= 30) {
                break;
            }
        }

        return array_values($ids);
    }

    /**
     * @param  list<string>|mixed  $rawIds
     */
    private function appendSelectedPackDocs(
        OfferComparisonStyledIzlaznaExporter $exporter,
        string $zipPath,
        OfferComparison $comparison,
        $rawIds
    ): void {
        $ids = $this->normalizePackFileIds($rawIds);
        if ($ids === []) {
            return;
        }
        $comparison->loadMissing('tender');
        $tender = $comparison->tender;
        if (! $tender) {
            return;
        }

        $allowed = [];
        foreach ($this->tenderPackDocuments($tender) as $file) {
            $allowed[(string) $file['file_id']] = $file;
        }

        $storage = new TenderStorage;
        $temps = [];
        $toAdd = [];
        try {
            foreach ($ids as $id) {
                if (! isset($allowed[$id])) {
                    continue;
                }
                $meta = $allowed[$id];
                try {
                    $downloaded = $storage->downloadGoogleFileIdToTemp($id);
                } catch (\Throwable $e) {
                    throw new \RuntimeException(
                        'Dokument iz tenderske dokumentacije nije preuzet ('.$meta['name'].'): '.$e->getMessage()
                    );
                }
                $temps[] = $downloaded['path'];
                $toAdd[] = [
                    'path' => $downloaded['path'],
                    'name' => $meta['name'] !== '' ? $meta['name'] : (string) ($downloaded['name'] ?? 'dokument'),
                ];
            }
            $exporter->appendDokumentacija($zipPath, $toAdd);
        } finally {
            foreach ($temps as $temp) {
                if (is_string($temp) && is_file($temp)) {
                    @unlink($temp);
                }
            }
        }
    }

    /**
     * @param  list<string>  $excludeDirs
     * @param  list<array{file_id: string, name: string, path: string, url: string}>  $files
     */
    private function walkTenderPredmerFiles(TenderStorage $storage, string $folder, array $excludeDirs, array &$files): void
    {
        if (count($files) >= 20) {
            return;
        }

        try {
            $items = $storage->listContentsReliable($folder, false);
        } catch (\Throwable) {
            return;
        }

        foreach ($items as $item) {
            if (! is_object($item) || ! method_exists($item, 'type') || ! method_exists($item, 'path')) {
                continue;
            }
            if ($item->type() === 'dir') {
                $dirName = mb_strtolower(basename((string) $item->path()));
                if (in_array($dirName, $excludeDirs, true)) {
                    continue;
                }
                $this->walkTenderPredmerFiles($storage, (string) $item->path(), $excludeDirs, $files);
                continue;
            }
            if ($item->type() !== 'file') {
                continue;
            }

            $path = (string) $item->path();
            $name = basename($path);
            if ($name === '' || str_starts_with($name, '~$') || ! $this->looksLikeExcel($name)) {
                continue;
            }
            $fileId = $this->driveItemFileId($item);
            if ($fileId === null) {
                continue;
            }
            $files[] = [
                'file_id' => $fileId,
                'name' => $name,
                'path' => $path,
                'url' => 'https://drive.google.com/file/d/'.$fileId.'/view',
            ];
            if (count($files) >= 20) {
                return;
            }
        }
    }

    private function driveItemFileId(object $item): ?string
    {
        if ($item instanceof \App\Support\DriveListItem && is_string($item->id) && $item->id !== '') {
            return $item->id;
        }
        if (method_exists($item, 'extraMetadata')) {
            $id = $item->extraMetadata()['id'] ?? null;
            if (is_string($id) && $id !== '') {
                return $id;
            }
        }

        return null;
    }

    private function driveItemMimeType(object $item): ?string
    {
        if ($item instanceof \App\Support\DriveListItem) {
            return $item->mimeType ? strtolower($item->mimeType) : null;
        }
        if (method_exists($item, 'mimeType')) {
            $mimeType = $item->mimeType();

            return is_string($mimeType) && $mimeType !== '' ? strtolower($mimeType) : null;
        }
        if (method_exists($item, 'extraMetadata')) {
            $mimeType = $item->extraMetadata()['mimeType'] ?? $item->extraMetadata()['mime_type'] ?? null;

            return is_string($mimeType) && $mimeType !== '' ? strtolower($mimeType) : null;
        }

        return null;
    }

    /**
     * @return list<\Illuminate\Http\UploadedFile>
     */
    private function collectPredmerUploads(Request $request): array
    {
        $files = [];
        if ($request->hasFile('predmer_files')) {
            $raw = $request->file('predmer_files');
            if (is_array($raw)) {
                foreach ($raw as $f) {
                    if ($f instanceof UploadedFile && $f->isValid()) {
                        $files[] = $f;
                    }
                }
            } elseif ($raw instanceof UploadedFile && $raw->isValid()) {
                $files[] = $raw;
            }
        }
        // legacy single field
        if ($files === [] && $request->hasFile('predmer_file')) {
            $f = $request->file('predmer_file');
            if ($f instanceof UploadedFile && $f->isValid()) {
                $files[] = $f;
            }
        }

        return $files;
    }

    /**
     * @param  array<string, mixed>  $localPaths
     */
    private function cleanupLocalPaths(array $localPaths): void
    {
        foreach ($localPaths as $p) {
            if (is_string($p) && is_file($p)) {
                @unlink($p);
            } elseif (is_array($p)) {
                foreach ($p as $nested) {
                    if (is_string($nested) && is_file($nested)) {
                        @unlink($nested);
                    }
                }
            }
        }
    }

    public function extractBidPdfBoq(
        Request $request,
        OfferComparison $comparison,
        OfferComparisonBid $bid,
        OfferComparisonRunner $runner,
        \App\Services\DocumentAi\PdfBoqPipeline $pipeline,
    ) {
        $this->ensureTables();
        abort_unless((int) $bid->offer_comparison_id === (int) $comparison->id, 404);
        abort_unless(! $bid->isManualEntry(), 422, 'Ručna ponuda nema PDF.');

        $project = $comparison->project_id
            ? Project::find($comparison->project_id)
            : ($comparison->tender?->project);

        if (! $bid->drive_file_id) {
            return back()->with('error', 'Ponuda nema Drive fajl.');
        }

        $localPath = null;
        try {
            $dl = $runner->downloadOfferFilePublic($project, $bid->drive_file_id);
            $localPath = $dl['path'];
            $name = $dl['name'] ?? $bid->file_name ?? 'ponuda.pdf';
            if (strtolower(pathinfo($name, PATHINFO_EXTENSION) ?: '') !== 'pdf'
                && strtolower(pathinfo($localPath, PATHINFO_EXTENSION) ?: '') !== 'pdf') {
                return back()->with('error', 'Fajl nije PDF. Za Excel koristi sheet filter.');
            }

            $result = $pipeline->run($localPath, $name);
            if ($result['items'] === []) {
                return back()->with('error', 'Document AI nije prepoznao stavke. Probaj Excel verziju.');
            }

            $meta = $bid->meta ?? [];
            $meta['pdf_boq'] = [
                'status' => 'draft',
                'provider' => $result['document']->source,
                'extracted_at' => now()->toIso8601String(),
                'items' => array_map(static fn ($it) => [
                    'sifra' => $it['sifra'] ?? null,
                    'redni_broj' => $it['redni_broj'] ?? null,
                    'opis' => $it['opis'] ?? null,
                    'jm' => $it['jm'] ?? $it['jedinica'] ?? null,
                    'kolicina' => $it['kolicina'] ?? null,
                    'cena' => $it['cena'] ?? null,
                    'ukupno' => $it['ukupno'] ?? null,
                ], $result['items']),
            ];
            $bid->update(['meta' => $meta, 'file_name' => $bid->file_name ?: $name]);

            return redirect()
                ->route('offer-comparison.show', $comparison)
                ->with('success', 'Draft tabela pozicija ('.count($result['items']).', '.$result['document']->source.'). Pregledaj i potvrdi.')
                ->with('open_pdf_boq_bid_id', $bid->id);
        } catch (\App\Services\DocumentAi\DocumentAiException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return back()->with('error', 'PDF tabela: '.$e->getMessage());
        } finally {
            if (is_string($localPath) && is_file($localPath)) {
                @unlink($localPath);
            }
        }
    }

    public function confirmBidPdfBoq(
        Request $request,
        OfferComparison $comparison,
        OfferComparisonBid $bid,
        OfferComparisonRunner $runner,
    ) {
        $this->ensureTables();
        abort_unless((int) $bid->offer_comparison_id === (int) $comparison->id, 404);

        $data = $request->validate([
            'items' => 'nullable|array',
            'items.*.sifra' => 'nullable|string|max:128',
            'items.*.opis' => 'nullable|string|max:2000',
            'items.*.jm' => 'nullable|string|max:64',
            'items.*.kolicina' => 'nullable|numeric',
            'items.*.cena' => 'nullable|numeric',
            'items.*.ukupno' => 'nullable|numeric',
            'rerun' => 'nullable|boolean',
        ]);

        $meta = $bid->meta ?? [];
        $draft = is_array($meta['pdf_boq'] ?? null) ? $meta['pdf_boq'] : [];
        $items = is_array($data['items'] ?? null) && $data['items'] !== []
            ? $data['items']
            : (is_array($draft['items'] ?? null) ? $draft['items'] : []);

        if ($items === []) {
            return back()->with('error', 'Nema stavki za potvrdu.');
        }

        $meta['pdf_boq'] = array_merge($draft, [
            'status' => 'confirmed',
            'confirmed_at' => now()->toIso8601String(),
            'items' => array_values($items),
        ]);
        $bid->update(['meta' => $meta]);

        if ($request->boolean('rerun', true)) {
            try {
                $runner->run($comparison->fresh(['bids']));
            } catch (\Throwable $e) {
                return redirect()
                    ->route('offer-comparison.show', $comparison)
                    ->with('success', 'Tabela potvrđena, ali rerun nije uspeo: '.$e->getMessage());
            }
        }

        return redirect()
            ->route('offer-comparison.show', $comparison)
            ->with('success', 'PDF tabela potvrđena ('.count($items).' stavki).');
    }

    private function applyPriceSlot(OfferComparison $comparison, OfferComparisonLine $line, ?int $bidId, string $slot): void
    {
        $hasSplit = Schema::hasColumn('offer_comparison_lines', 'selected_rad_bid_id')
            && Schema::hasColumn('offer_comparison_lines', 'selected_materijal_bid_id');

        if (! $hasSplit) {
            $line->update(['selected_bid_id' => $slot === 'all' ? null : $bidId]);

            return;
        }

        $current = \App\Support\OfferPriceSlots::forLine($comparison, $line);
        // bidId null / slot all → obriši sve; inače toggle (multi-select u istoj ulozi).
        $next = \App\Support\OfferPriceSlots::toggle($current, (string) $slot, $bidId);
        \App\Support\OfferPriceSlots::persist($comparison, $line, $next);
        $comparison->refresh();
        $line->refresh();
    }

    private function removeSelectedPriceSlot(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        int $bidId,
        string $slot
    ): void {
        $hasSplit = Schema::hasColumn('offer_comparison_lines', 'selected_rad_bid_id')
            && Schema::hasColumn('offer_comparison_lines', 'selected_materijal_bid_id');

        if (! $hasSplit) {
            if ((int) ($line->selected_bid_id ?? 0) === $bidId) {
                $line->update(['selected_bid_id' => null]);
            }

            return;
        }

        $slots = \App\Support\OfferPriceSlots::forLine($comparison, $line);
        $next = \App\Support\OfferPriceSlots::remove($slots, $slot, $bidId);
        \App\Support\OfferPriceSlots::persist($comparison, $line, $next);
        $comparison->refresh();
        $line->refresh();
    }

    /**
     * Clear the JC represented by a removed offer relation while preserving other selected roles.
     *
     * @return array{role: string, cena: ?float, ukupno: ?float, part_cena: null}
     */
    private function clearPredmerPriceAfterSelectionRemoval(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        string $slot
    ): array {
        $role = match ($slot) {
            'rad' => 'cena_rad',
            'materijal' => 'cena_materijal',
            default => 'cena',
        };
        $index = $role === 'cena'
            ? $this->predmerColumnIndex($comparison, $line, 'cena')
            : $this->predmerColumnIndex($comparison, $line, $role);

        if ($role === 'cena' || $index === null) {
            $remainingIds = \App\Support\OfferPriceSlots::allBidIds(
                \App\Support\OfferPriceSlots::forLine($comparison, $line)
            );
            if ($role === 'cena' || $remainingIds === []) {
                $cellKey = $this->predmerUnitNoteCellKey($comparison, $line) ?? 'p:cena';
                $this->clearPredmerCellNote($comparison, $line, $cellKey);
                $this->syncPredmerUnitPrice($comparison, $line, $cellKey, '', true, 'cena');
                $role = 'cena';
            }

            $line->refresh();

            return [
                'role' => $role,
                'cena' => is_numeric($line->predmer_cena) ? (float) $line->predmer_cena : null,
                'ukupno' => is_numeric($line->predmer_ukupno) ? (float) $line->predmer_ukupno : null,
                'part_cena' => null,
            ];
        }

        $cellKey = 'g:'.$index;
        $this->clearPredmerCellNote($comparison, $line, $cellKey);
        $this->persistPredmerPartIzmena($comparison, $line, $role, null, '');

        $otherRole = $role === 'cena_rad' ? 'cena_materijal' : 'cena_rad';
        $otherIndex = $this->predmerColumnIndex($comparison, $line, $otherRole);
        $remainingSlots = \App\Support\OfferPriceSlots::forLine($comparison, $line);
        $otherSlot = $role === 'cena_rad' ? 'materijal' : 'rad';
        $line->refresh();
        $combined = $otherIndex !== null
            ? $this->predmerPartUnitFromGridOrNote($comparison, $line, $otherRole)
            : (! empty($remainingSlots[$otherSlot]) && is_numeric($line->predmer_cena)
                ? (float) $line->predmer_cena
                : null);
        $quantity = $this->predmerQuantity($comparison, $line);
        $total = $combined !== null && $quantity !== null
            ? round($combined * $quantity, 4)
            : null;

        $line->update([
            'predmer_cena' => $combined,
            'predmer_ukupno' => $total,
        ]);
        $priceWrite = [
            'line' => $line,
            'cena' => $combined,
            'ukupno' => $total,
            'write_roles' => ['cena', $role],
            'clear_roles' => [$role],
            'clear_cena' => $combined === null,
            $role => null,
        ];
        $this->writePredmerGridPrices($comparison, [$priceWrite]);
        $this->persistPartPriceInSheetBlob($comparison, $line, $index, '', null);
        $this->storePredmerColumnEdit($comparison, $line, $combined, $total);
        $line->refresh();

        return [
            'role' => $role,
            'cena' => is_numeric($line->predmer_cena) ? (float) $line->predmer_cena : null,
            'ukupno' => is_numeric($line->predmer_ukupno) ? (float) $line->predmer_ukupno : null,
            'part_cena' => null,
        ];
    }

    private function clearPredmerCellNote(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        string $cellKey
    ): void {
        $note = $comparison->meta['cell_notes'][(string) $line->match_key][$cellKey] ?? null;
        if (! is_array($note)) {
            return;
        }

        $savedNote = CellNoteHistory::apply(
            $note,
            '',
            (int) Auth::id(),
            (string) (Auth::user()?->name ?: 'Korisnik'),
            now()->format('d.m.Y H:i')
        );
        $this->persistLightCellNote($comparison, (string) $line->match_key, $cellKey, $savedNote);
    }

    private function assignPriceSlot(OfferComparison $comparison, OfferComparisonLine $line, int $bidId, string $slot): void
    {
        $hasSplit = Schema::hasColumn('offer_comparison_lines', 'selected_rad_bid_id')
            && Schema::hasColumn('offer_comparison_lines', 'selected_materijal_bid_id');

        if (! $hasSplit) {
            $line->update(['selected_bid_id' => $bidId]);

            return;
        }

        $current = \App\Support\OfferPriceSlots::forLine($comparison, $line);
        $next = \App\Support\OfferPriceSlots::assign($current, (string) $slot, $bidId);
        \App\Support\OfferPriceSlots::persist($comparison, $line, $next);
        $comparison->refresh();
        $line->refresh();
    }

    private function jcIzmenaAmount(OfferComparison $comparison, OfferComparisonLine $line, int $bidId, ?string $jcRole = null): ?float
    {
        $notes = is_array($comparison->meta['cell_notes'][$line->match_key] ?? null)
            ? $comparison->meta['cell_notes'][$line->match_key]
            : [];
        $suffixes = match ($jcRole) {
            'cena_rad' => ['jc_rad', 'jc'],
            'cena_materijal' => ['jc_mat', 'jc'],
            'cena' => ['jc'],
            default => ['jc', 'jc_rad', 'jc_mat'],
        };
        $text = null;
        foreach ($suffixes as $suffix) {
            $raw = $notes['b:'.$bidId.':'.$suffix]['text'] ?? null;
            if (is_scalar($raw) && trim((string) $raw) !== '') {
                $text = (string) $raw;
                break;
            }
        }
        $fromExpr = ManualCalcPrice::fromText($text);
        $bid = $comparison->relationLoaded('bids')
            ? $comparison->bids->firstWhere('id', $bidId)
            : $comparison->bids()->whereKey($bidId)->first();
        if ($bid instanceof OfferComparisonBid && $bid->isRucnaKalkulacija()) {
            return $fromExpr;
        }
        if ($fromExpr !== null) {
            return $fromExpr;
        }

        return LocalizedNumber::parse($text);
    }

    /**
     * @return array<string, int>
     */
    private function storeJcIzmenaPick(OfferComparison $comparison, OfferComparisonLine $line, ?int $bidId, string $slot, bool $useIzmena, ?float $amount = null): array
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $picks = is_array($meta['jc_izmena_pick'] ?? null) ? $meta['jc_izmena_pick'] : [];
        $amounts = is_array($meta['jc_izmena_amount'] ?? null) ? $meta['jc_izmena_amount'] : [];
        $key = (string) $line->id;
        $row = is_array($picks[$key] ?? null) ? $picks[$key] : [];
        $amountRow = is_array($amounts[$key] ?? null) ? $amounts[$key] : [];

        if ($bidId === null || $slot === 'all') {
            if ($slot === 'all') {
                $row = [];
                $amountRow = [];
            } else {
                unset($row[$slot], $amountRow[$slot]);
            }
        } elseif ($useIzmena) {
            $row[$slot] = $bidId;
            $parsed = $amount ?? $this->jcIzmenaAmount($comparison, $line, $bidId);
            if ($parsed !== null) {
                $amountRow[$slot] = $parsed;
            }
        } else {
            unset($row[$slot], $amountRow[$slot]);
        }

        if ($slot === 'puna') {
            unset($row['rad'], $row['materijal'], $amountRow['rad'], $amountRow['materijal']);
        } elseif ($slot === 'rad' || $slot === 'materijal') {
            unset($row['puna'], $amountRow['puna']);
        }

        $clean = [];
        $cleanAmounts = [];
        foreach (['puna', 'rad', 'materijal'] as $name) {
            if (isset($row[$name]) && (int) $row[$name] > 0) {
                $clean[$name] = (int) $row[$name];
                if (isset($amountRow[$name]) && is_numeric($amountRow[$name])) {
                    $cleanAmounts[$name] = (float) $amountRow[$name];
                }
            }
        }
        if ($clean === []) {
            unset($picks[$key], $amounts[$key]);
        } else {
            $picks[$key] = $clean;
            if ($cleanAmounts === []) {
                unset($amounts[$key]);
            } else {
                $amounts[$key] = $cleanAmounts;
            }
        }
        $meta['jc_izmena_pick'] = $picks;
        $meta['jc_izmena_amount'] = $amounts;
        $comparison->update(['meta' => $meta]);

        return $clean;
    }

    /**
     * @return list<array{file: string, sheet: string, label: string, reason: string}>
     */
    private function priceGapRows(OfferComparison $comparison): array
    {
        $bids = $comparison->relationLoaded('bids') ? $comparison->bids : $comparison->bids()->get();
        $lines = $comparison->relationLoaded('lines') ? $comparison->lines : $comparison->lines()->get();
        $out = [];
        foreach ($lines as $line) {
            if (! $comparison->lineCountsForObrada($line)) {
                continue;
            }
            $coverage = $line->priceCoverage(
                $bids,
                $comparison->sheetIsMaterialOnly($line->source_file, $line->source_sheet),
                $comparison
            );
            if (! $coverage['fali_materijal'] && ! $coverage['fali_izvodjenje'] && empty($coverage['fali_kolicina'])) {
                continue;
            }
            $label = trim((string) ($line->sifra ?: ''));
            if ($line->redni_broj) {
                $label = $label !== '' ? $label.' / rb '.$line->redni_broj : 'rb '.$line->redni_broj;
            }
            if ($label === '') {
                $label = 'pozicija #'.$line->id;
            }
            $reason = match (true) {
                ! empty($coverage['fali_kolicina']) && ($coverage['fali_materijal'] || $coverage['fali_izvodjenje'])
                    => ($coverage['fali_materijal'] ? 'fali materijal' : 'fali izvođenje').' + fali količina',
                ! empty($coverage['fali_kolicina']) => 'fali količina',
                $coverage['fali_materijal'] => 'fali materijal',
                default => 'fali izvođenje',
            };
            $out[] = [
                'line_id' => (int) $line->id,
                'file' => trim((string) ($line->source_file ?: 'Bez fajla')),
                'sheet' => trim((string) ($line->source_sheet ?: '')),
                'label' => $label,
                'reason' => $reason,
            ];
        }

        return $out;
    }

    /**
     * @return array{hidden_bid_ids: list<int>, hidden_files: list<string>, hidden_bid_sheets: list<string>, sheet: string, bid: string, kind: string}
     */
    private function viewPrefsForCurrentUser(OfferComparison $comparison): array
    {
        $empty = [
            'hidden_bid_ids' => [],
            'hidden_files' => [],
            'hidden_bid_sheets' => [],
            'sheet' => '',
            'bid' => '',
            'kind' => 'all',
        ];
        if (! Auth::id() || ! Schema::hasTable('offer_comparison_view_prefs')) {
            return $empty;
        }

        $row = OfferComparisonViewPref::query()
            ->where('user_id', (int) Auth::id())
            ->where('offer_comparison_id', (int) $comparison->id)
            ->first();
        if (! $row || ! is_array($row->prefs)) {
            return $empty;
        }

        return array_merge($empty, $row->prefs);
    }

    /**
     * @return array{sheets: list<array{file: string, sheet: string, rows: int}>, bid_ids: list<int>}
     */
    /**
     * @param  list<array{file: string, sheet: string, rows: int, key: string}>|null  $catalog
     */
    private function gridPick(Request $request, OfferComparison $comparison, ?array $catalog = null): array
    {
        $allowed = [];
        foreach ($catalog ?? $this->sheetCatalog($comparison) as $row) {
            $allowed[$row['key']] = $row;
        }
        $sheets = [];
        foreach ((array) $request->input('sheets', []) as $key) {
            $key = $this->canonicalSheetKey((string) $key);
            if ($key !== null && isset($allowed[$key])) {
                $sheets[] = $allowed[$key];
            }
        }
        $validBids = $comparison->bids()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $bidIds = array_values(array_intersect(
            array_map('intval', (array) $request->input('bid_ids', [])),
            $validBids
        ));

        return ['sheets' => $sheets, 'bid_ids' => $bidIds];
    }

    /**
     * Fast path for grid_fragment: decode sheets[] without scanning all lines.
     *
     * @return array{sheets: list<array{file: string, sheet: string, rows: int, key: string}>, bid_ids: list<int>}
     */
    private function gridPickFromRequestKeys(Request $request, OfferComparison $comparison): array
    {
        $sheets = [];
        foreach ((array) $request->input('sheets', []) as $key) {
            $key = $this->canonicalSheetKey((string) $key);
            $unpacked = $key !== null ? $this->unpackSheet($key) : null;
            if ($unpacked === null) {
                continue;
            }
            $sheets[] = [
                'file' => $unpacked['file'],
                'sheet' => $unpacked['sheet'],
                'rows' => 0,
                'key' => $key,
            ];
        }
        $validBids = $comparison->relationLoaded('bids')
            ? $comparison->bids->pluck('id')->map(fn ($id) => (int) $id)->all()
            : $comparison->bids()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $bidIds = array_values(array_intersect(
            array_map('intval', (array) $request->input('bid_ids', [])),
            $validBids
        ));

        return ['sheets' => $sheets, 'bid_ids' => $bidIds];
    }

    /**
     * Sheet key iz selecta može do servera stići jednom ili dvaput URL-kodiran.
     * U oba slučaja vrati isti kanonski ključ koji koristi sheetCatalog().
     */
    private function canonicalSheetKey(string $key): ?string
    {
        $decoded = rawurldecode($key);
        $unpacked = $this->unpackSheet($decoded);
        if ($unpacked === null) {
            return null;
        }

        return $this->packSheet($unpacked['file'], $unpacked['sheet']);
    }

    /**
     * @return array{file: string, sheet: string}|null
     */
    private function unpackSheet(string $key): ?array
    {
        $parts = explode("\t", $key, 2);
        if (count($parts) !== 2) {
            return null;
        }

        return [
            'file' => rawurldecode($parts[0]),
            'sheet' => rawurldecode($parts[1]),
        ];
    }

    /**
     * @return list<array{file: string, sheet: string, rows: int, key: string}>
     */
    private function sheetCatalog(OfferComparison $comparison): array
    {
        $hasSourceColumns = Schema::hasColumn('offer_comparison_lines', 'source_file')
            && Schema::hasColumn('offer_comparison_lines', 'source_sheet');
        if ($hasSourceColumns) {
            $rows = $comparison->lines()
                ->reorder()
                ->selectRaw('source_file, source_sheet, COUNT(*) as row_count')
                ->groupBy('source_file', 'source_sheet')
                ->get()
                ->map(fn ($row) => [
                    'file' => $file = trim((string) ($row->source_file ?? '')),
                    'sheet' => $sheet = trim((string) ($row->source_sheet ?? '')),
                    'rows' => (int) $row->row_count,
                    'key' => $this->packSheet($file, $sheet),
                ])
                ->all();
        } else {
            $count = (int) $comparison->lines()->count();
            $rows = $count > 0
                ? [['file' => '', 'sheet' => '', 'rows' => $count, 'key' => $this->packSheet('', '')]]
                : [];
        }

        $known = [];
        foreach ($rows as $row) {
            $known[$row['file'].'||'.$row['sheet']] = true;
        }
        $grids = is_array($comparison->meta['excel_grids'] ?? null) ? $comparison->meta['excel_grids'] : [];
        $order = [];
        $index = 0;
        foreach ($grids as $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $file = trim((string) ($grid['file'] ?? ''));
            $sheet = trim((string) ($grid['sheet'] ?? ''));
            $lookup = $file.'||'.$sheet;
            $order[$lookup] = $index++;
            if (! isset($known[$lookup]) && ($file !== '' || $sheet !== '')) {
                $rows[] = [
                    'file' => $file,
                    'sheet' => $sheet,
                    'rows' => 0,
                    'key' => $this->packSheet($file, $sheet),
                ];
            }
        }
        if (Schema::hasTable('offer_comparison_sheet_blobs')) {
            $blobs = \App\Models\OfferComparisonSheetBlob::query()
                ->where('offer_comparison_id', $comparison->id)
                ->orderBy('id')
                ->get(['source_file', 'source_sheet']);
            foreach ($blobs as $blob) {
                $file = trim((string) $blob->source_file);
                $sheet = trim((string) $blob->source_sheet);
                if ($file === '' && $sheet === '') {
                    continue;
                }
                $lookup = $file.'||'.$sheet;
                $order[$lookup] ??= $index++;
                if (isset($known[$lookup])) {
                    continue;
                }
                $sameSheetAlreadyListed = false;
                foreach ($rows as $row) {
                    if (ExcelSheetCopy::sameSheet(
                        (string) $row['file'],
                        (string) $row['sheet'],
                        $file,
                        $sheet
                    )) {
                        $sameSheetAlreadyListed = true;
                        break;
                    }
                }
                if (! $sameSheetAlreadyListed) {
                    $rows[] = [
                        'file' => $file,
                        'sheet' => $sheet,
                        'rows' => 0,
                        'key' => $this->packSheet($file, $sheet),
                    ];
                }
                $known[$lookup] = true;
            }
        }
        foreach (ExcelSheetCopy::listedSheets($comparison) as $extra) {
            $file = $extra['file'];
            $sheet = $extra['sheet'];
            $duplicate = false;
            foreach ($rows as $row) {
                if (ExcelSheetCopy::sameSheet($row['file'], $row['sheet'], $file, $sheet)) {
                    $duplicate = true;
                    break;
                }
            }
            if ($duplicate || ($file === '' && $sheet === '')) {
                continue;
            }
            $rows[] = [
                'file' => $file,
                'sheet' => $sheet,
                'rows' => 0,
                'key' => $this->packSheet($file, $sheet),
                'role' => 'rekapitulacija',
            ];
        }
        foreach ($rows as $index => $row) {
            if (ExcelSheetCopy::isRecapSheet($comparison, (string) $row['file'], (string) $row['sheet'])) {
                $rows[$index]['role'] = 'rekapitulacija';
            }
        }
        usort($rows, function (array $a, array $b) use ($order) {
            $ia = $order[$a['file'].'||'.$a['sheet']] ?? 100000;
            $ib = $order[$b['file'].'||'.$b['sheet']] ?? 100000;
            if ($ia !== $ib) {
                return $ia <=> $ib;
            }

            return strcmp($a['file'].$a['sheet'], $b['file'].$b['sheet']);
        });

        return $rows;
    }

    /**
     * Uporedna rekapitulacija za listu analiza: izabrane cene bez FI i sa FI, po sheetu.
     *
     * @param  \Illuminate\Support\Collection<int, OfferComparison>  $comparisons
     * @return array<int, array{sheets: list<array{label: string, base: float, fi: float, margins: list<float>, margin_label: string, margin_tip: string, positions: list<string>, positions_tip: string}>, base_total: float, fi_total: float, margins: list<float>, margin_label: string, margin_tip: string}>
     */
    /**
     * Količina kao na gridu analize: ćelija količine, pa sastavljena, pa predmer.
     *
     * @param  array<string, mixed>  $composedLine
     */
    private function recapFormulaQuantity(OfferComparison $comparison, OfferComparisonLine $line, array $composedLine): ?float
    {
        // Upisana količina (beleška) je izmena koju analiza već koristi. Original u gridu ostaje ispod nje.
        $noted = $this->notedPredmerQuantity($comparison, $line);
        if ($noted !== null) {
            return $noted;
        }
        $fromCache = $this->cachedFormulaQuantity($comparison, $line);
        if ($fromCache !== null) {
            return $fromCache;
        }
        $fromGrid = $this->saneQuantity($this->gridNumberAt(
            $comparison,
            $line,
            $this->predmerColumnIndex($comparison, $line, 'kolicina')
        ));
        if ($fromGrid !== null) {
            return $fromGrid;
        }
        if (isset($composedLine['kolicina']) && $composedLine['kolicina'] !== '' && is_numeric($composedLine['kolicina'])) {
            $fromComposed = $this->saneQuantity((float) $composedLine['kolicina']);
            if ($fromComposed !== null) {
                return $fromComposed;
            }
        }
        if ($line->predmer_kolicina !== null && $line->predmer_kolicina !== '') {
            return $this->saneQuantity((float) $line->predmer_kolicina);
        }
        $guessed = $this->guessQtyFromGridRow($comparison, $line);
        if ($guessed !== null) {
            return $guessed;
        }

        return null;
    }

    private function notedPredmerQuantity(OfferComparison $comparison, OfferComparisonLine $line): ?float
    {
        $qtyIndex = $this->predmerColumnIndex($comparison, $line, 'kolicina');
        $rowNotes = is_array($comparison->meta['cell_notes'][(string) $line->match_key] ?? null)
            ? $comparison->meta['cell_notes'][(string) $line->match_key]
            : [];
        $noteKeys = [];
        if ($qtyIndex !== null) {
            $noteKeys[] = 'g:'.$qtyIndex;
        }
        $noteKeys[] = 'p:kolicina';
        $noteKeys[] = 'p:kol';
        foreach ($noteKeys as $noteKey) {
            $noteText = trim((string) ($rowNotes[$noteKey]['text'] ?? ''));
            if ($noteText === '') {
                continue;
            }
            $fromNote = $this->saneQuantity(LocalizedNumber::parse($noteText) ?? ManualCalcPrice::fromText($noteText));
            if ($fromNote !== null) {
                return $fromNote;
            }
        }

        return null;
    }

    private function cachedFormulaQuantity(OfferComparison $comparison, OfferComparisonLine $line): ?float
    {
        $qtyIndex = $this->predmerColumnIndex($comparison, $line, 'kolicina');
        if ($qtyIndex === null) {
            return null;
        }
        $cache = $comparison->meta['excel_formula_value_cache']['by_match_key'][(string) $line->match_key] ?? null;
        if (! is_array($cache)) {
            return null;
        }
        $raw = $cache[$qtyIndex] ?? $cache[(string) $qtyIndex] ?? null;
        if (! is_numeric($raw)) {
            return null;
        }

        return $this->saneQuantity((float) $raw);
    }

    private function markListFiChanged(OfferComparison $comparison): void
    {
        $fresh = $comparison->fresh();
        if (! $fresh) {
            return;
        }
        $meta = is_array($fresh->meta) ? $fresh->meta : [];
        $meta['list_fi_changed_at'] = now()->toIso8601String();
        $fresh->update(['meta' => $meta]);
        $comparison->setAttribute('meta', $fresh->meta);
    }

    private function lineHasDirectPredmerPrice(OfferComparison $comparison, OfferComparisonLine $line): bool
    {
        $izmena = $comparison->meta['predmer_jc_izmena'][(string) $line->id] ?? null;

        return is_array($izmena) && isset($izmena['cena']) && is_numeric($izmena['cena']);
    }

    private function savedTep0Margin(OfferComparison $comparison): ?float
    {
        if (! $this->marginIsDefined($comparison)) {
            return null;
        }

        return $this->marginPercent($comparison);
    }

    /**
     * Izlazna bez FI i sa FI za jednu poziciju, istim redom kao ćelija na predmeru.
     *
     * @param  array<string, mixed>  $composedLine
     * @return array{base: float, fi: float, parts: list<array{role: string, margin: float|null}>}|null
     */
    private function listIzlaznaAmounts(OfferComparison $comparison, OfferComparisonLine $line, array $composedLine): ?array
    {
        $qty = $this->recapFormulaQuantity($comparison, $line, $composedLine);
        if ($qty === null) {
            return null;
        }
        if (! isset($composedLine['cena']) || ! is_numeric($composedLine['cena'])) {
            return null;
        }
        $unit = (float) $composedLine['cena'];
        $base = round($qty * $unit, 4);
        $margin = $this->appliedMarginPercent($comparison, $line);
        if ($margin === null) {
            $fi = $base;
        } else {
            $priced = $this->totalFromMarginedUnit($comparison, $unit, $qty, true, $margin);
            $fi = $priced['ukupno'] !== null ? (float) $priced['ukupno'] : $base;
        }

        return [
            'base' => $base,
            'fi' => $fi,
            'parts' => [['role' => '', 'margin' => $margin]],
        ];
    }

    private function attachListGridRows(OfferComparison $comparison): void
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $hasRows = is_array($meta['excel_grid_rows'] ?? null) && $meta['excel_grid_rows'] !== [];
        $hasCache = is_array($meta['excel_formula_value_cache']['by_match_key'] ?? null)
            && $meta['excel_formula_value_cache']['by_match_key'] !== [];
        if ($hasRows && $hasCache) {
            return;
        }
        $store = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class);
        if (! $store->tableReady()) {
            return;
        }
        $rows = [];
        $cacheRows = [];
        $blobs = \App\Models\OfferComparisonSheetBlob::query()
            ->where('offer_comparison_id', $comparison->id)
            ->get(['payload']);
        foreach ($blobs as $blob) {
            $payload = is_array($blob->payload) ? $blob->payload : [];
            if (! $hasRows) {
                foreach (is_array($payload['grid_rows'] ?? null) ? $payload['grid_rows'] : [] as $matchKey => $row) {
                    $rows[(string) $matchKey] = $row;
                }
            }
            if (! $hasCache) {
                foreach (is_array($payload['formula_cache_rows'] ?? null) ? $payload['formula_cache_rows'] : [] as $matchKey => $values) {
                    $cacheRows[(string) $matchKey] = $values;
                }
            }
        }
        if (! $hasRows && $rows !== []) {
            $meta['excel_grid_rows'] = $rows;
        }
        if (! $hasCache && $cacheRows !== []) {
            $cache = is_array($meta['excel_formula_value_cache'] ?? null) ? $meta['excel_formula_value_cache'] : [];
            $cache['by_match_key'] = $cacheRows;
            $meta['excel_formula_value_cache'] = $cache;
        }
        if ((! $hasRows && $rows !== []) || (! $hasCache && $cacheRows !== [])) {
            $comparison->meta = $meta;
            $comparison->syncOriginalAttribute('meta');
        }
    }

    private function listFiRecapsForComparisons($comparisons): array
    {
        $composer = app(OfferComparisonComposer::class);
        $out = [];
        foreach ($comparisons as $comparison) {
            if (! $comparison instanceof OfferComparison) {
                continue;
            }
            $comparison->loadMissing(['lines.values', 'bids', 'tender']);
            $this->attachListGridRows($comparison);
            $selected = $comparison->lines
                ->filter(fn ($line) => $line->in_predmer
                    && ! $comparison->sheetExcludedFromObrada($line->source_file, $line->source_sheet)
                    && $line->hasChosenPrice())
                ->values();
            if ($selected->isEmpty()) {
                continue;
            }

            $hadLines = $comparison->relationLoaded('lines');
            $savedLines = $hadLines ? $comparison->getRelation('lines') : null;
            $comparison->setRelation('lines', $selected);
            try {
                $composed = $composer->compose($comparison);
            } finally {
                if ($hadLines) {
                    $comparison->setRelation('lines', $savedLines);
                } else {
                    $comparison->unsetRelation('lines');
                }
            }

            $linesById = $selected->keyBy(fn ($line) => (int) $line->id);
            $groupDetector = app(\App\Support\PredmerRecapGroupDetector::class);
            $groupMap = $groupDetector->forComparison($comparison);
            $buckets = [];
            $baseTotal = 0.0;
            $fiTotal = 0.0;
            $allMarginEntries = [];
            foreach ($composed['lines'] ?? [] as $composedLine) {
                $lineId = (int) ($composedLine['line_id'] ?? 0);
                $line = $linesById->get($lineId);
                if (! $line) {
                    continue;
                }
                if (empty($composedLine['source_bid_id']) || ($composedLine['cena'] ?? null) === null || $composedLine['cena'] === '') {
                    continue;
                }
                $amounts = $this->listIzlaznaAmounts($comparison, $line, $composedLine);
                if ($amounts === null) {
                    continue;
                }
                $baseUk = $amounts['base'];
                $fiUk = $amounts['fi'];

                $file = trim((string) ($line->source_file ?? ''));
                $sheet = trim((string) ($line->source_sheet ?? ''));
                $short = preg_match('/^F\d+:\s*(.+)$/u', $sheet, $m) ? $m[1] : $sheet;
                if (preg_match('/rekapitulac/iu', $short) === 1) {
                    continue;
                }
                $label = $short !== '' ? $short : ($file !== '' ? $file : 'Bez sheeta');
                $key = $file.'|'.$sheet;
                if (! isset($buckets[$key])) {
                    $spec = $groupMap['sheets'][$key] ?? null;
                    $groupBuckets = [];
                    foreach (is_array($spec['groups'] ?? null) ? $spec['groups'] : [] as $groupDef) {
                        $groupId = (string) ($groupDef['id'] ?? '');
                        if ($groupId === '') {
                            continue;
                        }
                        $groupBuckets[$groupId] = [
                            'id' => $groupId,
                            'label' => (string) ($groupDef['label'] ?? 'Grupa'),
                            'ranges' => is_array($groupDef['ranges'] ?? null) ? $groupDef['ranges'] : [],
                            'base' => 0.0,
                            'fi' => 0.0,
                            'positions' => [],
                            'margin_entries' => [],
                        ];
                    }
                    $buckets[$key] = [
                        'label' => $label,
                        'base' => 0.0,
                        'fi' => 0.0,
                        'positions' => [],
                        'margin_entries' => [],
                        'group_buckets' => $groupBuckets,
                        'nulla_label' => (string) ($spec['nulla_label'] ?? 'NULLA'),
                    ];
                }
                $posLabel = $this->shortPositionLabel($line);
                $lineMargins = [];
                foreach ($amounts['parts'] as $part) {
                    $suffix = match ($part['role']) {
                        'rad' => ' rad',
                        'mat' => ' mat',
                        default => '',
                    };
                    $lineMargins[] = ['label' => $posLabel.$suffix, 'margin' => $part['margin']];
                }
                $buckets[$key]['base'] = round($buckets[$key]['base'] + $baseUk, 4);
                $buckets[$key]['fi'] = round($buckets[$key]['fi'] + $fiUk, 4);
                $buckets[$key]['positions'][] = $posLabel;
                foreach ($lineMargins as $lineMargin) {
                    $buckets[$key]['margin_entries'][] = $lineMargin;
                }
                $excelRow = (int) ($groupMap['rows'][(string) ($line->match_key ?? '')] ?? 0);
                $groupIds = $groupDetector->groupIdsForRow(
                    array_values($buckets[$key]['group_buckets']),
                    $excelRow
                );
                if ($groupIds === [] && $buckets[$key]['group_buckets'] !== []) {
                    if (! isset($buckets[$key]['group_buckets']['_other'])) {
                        $buckets[$key]['group_buckets']['_other'] = [
                            'id' => '_other',
                            'label' => 'Van grupa',
                            'ranges' => [],
                            'base' => 0.0,
                            'fi' => 0.0,
                            'positions' => [],
                            'margin_entries' => [],
                        ];
                    }
                    $groupIds = ['_other'];
                }
                foreach ($groupIds as $groupId) {
                    if (! isset($buckets[$key]['group_buckets'][$groupId])) {
                        continue;
                    }
                    $buckets[$key]['group_buckets'][$groupId]['base'] = round(
                        $buckets[$key]['group_buckets'][$groupId]['base'] + $baseUk,
                        4
                    );
                    $buckets[$key]['group_buckets'][$groupId]['fi'] = round(
                        $buckets[$key]['group_buckets'][$groupId]['fi'] + $fiUk,
                        4
                    );
                    $buckets[$key]['group_buckets'][$groupId]['positions'][] = $posLabel;
                    foreach ($lineMargins as $lineMargin) {
                        $buckets[$key]['group_buckets'][$groupId]['margin_entries'][] = $lineMargin;
                    }
                }
                foreach ($lineMargins as $lineMargin) {
                    $allMarginEntries[] = $lineMargin;
                }
                $baseTotal = round($baseTotal + $baseUk, 4);
                $fiTotal = round($fiTotal + $fiUk, 4);
            }

            if ($buckets === []) {
                continue;
            }

            $sheets = [];
            foreach ($buckets as $bucket) {
                $positions = array_values(array_unique(array_filter($bucket['positions'])));
                $tipParts = array_slice($positions, 0, 12);
                if (count($positions) > 12) {
                    $tipParts[] = '… +'.(count($positions) - 12);
                }
                $marginSummary = $this->summarizeListFiMargins($bucket['margin_entries']);
                $groups = [];
                foreach ($bucket['group_buckets'] ?? [] as $groupBucket) {
                    if (($groupBucket['positions'] ?? []) === []) {
                        continue;
                    }
                    $groupPositions = array_values(array_unique(array_filter($groupBucket['positions'])));
                    $groupTipParts = array_slice($groupPositions, 0, 12);
                    if (count($groupPositions) > 12) {
                        $groupTipParts[] = '… +'.(count($groupPositions) - 12);
                    }
                    $groupMargins = $this->summarizeListFiMargins($groupBucket['margin_entries'] ?? []);
                    $groups[] = [
                        'label' => (string) ($groupBucket['label'] ?? 'Grupa'),
                        'base' => (float) $groupBucket['base'],
                        'fi' => (float) $groupBucket['fi'],
                        'margins' => $groupMargins['margins'],
                        'margin_label' => $groupMargins['label'],
                        'margin_tip' => $groupMargins['tip'],
                        'positions' => $groupPositions,
                        'positions_tip' => $groupTipParts === [] ? '' : implode(' · ', $groupTipParts),
                    ];
                }
                $nulla = null;
                $sheets[] = [
                    'label' => $bucket['label'],
                    'base' => (float) $bucket['base'],
                    'fi' => (float) $bucket['fi'],
                    'margins' => $marginSummary['margins'],
                    'margin_label' => $marginSummary['label'],
                    'margin_tip' => $marginSummary['tip'],
                    'positions' => $positions,
                    'positions_tip' => $tipParts === [] ? '' : implode(' · ', $tipParts),
                    'groups' => $groups,
                    'nulla' => $nulla,
                ];
            }

            $totalMargins = $this->summarizeListFiMargins($allMarginEntries);
            $out[(int) $comparison->id] = [
                'sheets' => $sheets,
                'base_total' => $baseTotal,
                'fi_total' => $fiTotal,
                'margins' => $totalMargins['margins'],
                'margin_label' => $totalMargins['label'],
                'margin_tip' => $totalMargins['tip'],
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{label: string, margin: float|null}>  $entries
     * @return array{margins: list<float>, label: string, tip: string}
     */
    private function summarizeListFiMargins(array $entries): array
    {
        $fmt = function (?float $margin): string {
            if ($margin === null) {
                return 'nije unesen';
            }

            return rtrim(rtrim(number_format($margin, 2, ',', ''), '0'), ',').'%';
        };

        $unique = [];
        $tipParts = [];
        foreach ($entries as $entry) {
            $margin = $entry['margin'];
            $key = $margin === null ? 'null' : (string) round((float) $margin, 4);
            if ($margin !== null) {
                $unique[$key] = round((float) $margin, 4);
            } else {
                $unique[$key] = null;
            }
            $tipParts[] = $entry['label'].': '.$fmt($margin === null ? null : (float) $margin);
        }

        $margins = array_values(array_filter($unique, fn ($v) => $v !== null));
        sort($margins);

        if ($unique === []) {
            return ['margins' => [], 'label' => '—', 'tip' => ''];
        }

        $hasNone = array_key_exists('null', $unique);

        if (count($unique) === 1) {
            $only = reset($unique);

            return [
                'margins' => $only === null ? [] : [$only],
                'label' => $fmt($only === null ? null : (float) $only),
                'tip' => '',
            ];
        }

        $labelParts = [];
        foreach ($margins as $pct) {
            $labelParts[] = $fmt((float) $pct);
        }
        if ($hasNone) {
            $labelParts[] = 'nije unesen';
        }
        $tipLimited = array_slice($tipParts, 0, 12);
        if (count($tipParts) > 12) {
            $tipLimited[] = '… +'.(count($tipParts) - 12);
        }

        return [
            'margins' => $margins,
            'label' => implode(' / ', $labelParts),
            'tip' => implode(' · ', $tipLimited),
        ];
    }

    private function shortPositionLabel(OfferComparisonLine $line): string
    {
        $sifra = trim((string) ($line->sifra ?? ''));
        if ($sifra !== '') {
            return $sifra;
        }
        $rb = trim((string) ($line->redni_broj ?? ''));
        if ($rb !== '') {
            return 'rb '.$rb;
        }
        $opis = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($line->opis ?? ''))) ?? '');

        return $opis !== '' ? \Illuminate\Support\Str::limit($opis, 36) : ('#'.$line->id);
    }

    /**
     * Zbir sa FI za svaki predmer sheet označen kao spreman, ne samo za sheet u prikazu.
     *
     * @return list<array{file: string, sheet: string, short: string, filled: int, total: int, value: float}>
     */
    private function confirmedSheetsRecap(OfferComparison $comparison, OfferComparisonComposer $composer): array
    {
        $readyNames = [];
        foreach ($comparison->sheetStatuses as $status) {
            if ((string) $status->source_key !== OfferComparisonSheetStatus::predmerKey() || ! $status->is_ready) {
                continue;
            }
            $name = trim((string) $status->sheet_name);
            if ($name !== '') {
                $readyNames[$name] = true;
            }
        }
        if ($readyNames === []) {
            return [];
        }

        $targets = [];
        foreach ($this->sheetCatalog($comparison) as $row) {
            $sheet = trim((string) ($row['sheet'] ?? ''));
            $file = trim((string) ($row['file'] ?? ''));
            if ($sheet === '' && $file === '') {
                continue;
            }
            $short = preg_match('/^F\d+:\s*(.+)$/u', $sheet, $m) ? $m[1] : $sheet;
            $marked = isset($readyNames[$sheet]) || ($short !== '' && isset($readyNames[$short]));
            if (! $marked || $comparison->sheetExcludedFromObrada($file, $sheet)) {
                continue;
            }
            $targets[] = [
                'file' => $file,
                'sheet' => $sheet,
                'short' => $short !== '' ? $short : ($file !== '' ? $file : 'Bez sheeta'),
            ];
        }
        if ($targets === []) {
            return [];
        }

        $lines = $this->linesForPick($comparison, [
            'sheets' => array_map(
                fn (array $target) => ['file' => $target['file'], 'sheet' => $target['sheet'], 'rows' => 0],
                $targets
            ),
            'bid_ids' => [],
        ]);
        $hadLines = $comparison->relationLoaded('lines');
        $savedLines = $hadLines ? $comparison->getRelation('lines') : null;
        $comparison->setRelation('lines', $lines);
        try {
            $composed = $composer->compose($comparison);
        } finally {
            if ($hadLines) {
                $comparison->setRelation('lines', $savedLines);
            } else {
                $comparison->unsetRelation('lines');
            }
        }

        $composedById = [];
        foreach ($composed['lines'] ?? [] as $composedLine) {
            $composedById[(int) ($composedLine['line_id'] ?? 0)] = $composedLine;
        }

        $buckets = [];
        foreach ($targets as $target) {
            $buckets[$target['file'].'|'.$target['sheet']] = $target + [
                'filled' => 0,
                'total' => 0,
                'value' => 0.0,
            ];
        }
        foreach ($lines as $line) {
            $key = trim((string) ($line->source_file ?? '')).'|'.trim((string) ($line->source_sheet ?? ''));
            if (! isset($buckets[$key]) || $comparison->sheetExcludedFromObrada($line->source_file, $line->source_sheet)) {
                continue;
            }
            $buckets[$key]['total']++;
            if ($line->hasChosenPrice()) {
                $buckets[$key]['filled']++;
            }
            $composedLine = $composedById[(int) $line->id] ?? null;
            if (! is_array($composedLine) || empty($composedLine['source_bid_id']) || ($composedLine['cena'] ?? null) === null || $composedLine['cena'] === '') {
                continue;
            }
            $qty = $this->recapFormulaQuantity($comparison, $line, $composedLine);
            if ($qty === null) {
                continue;
            }
            $priced = $this->totalFromMarginedUnit($comparison, (float) $composedLine['cena'], $qty, true);
            if ($priced['ukupno'] !== null) {
                $buckets[$key]['value'] = round($buckets[$key]['value'] + (float) $priced['ukupno'], 4);
            }
        }

        return array_values(array_map(fn (array $bucket) => [
            'file' => $bucket['file'],
            'sheet' => $bucket['sheet'],
            'short' => $bucket['short'],
            'filled' => (int) $bucket['filled'],
            'total' => (int) $bucket['total'],
            'value' => (float) $bucket['value'],
        ], $buckets));
    }

    /**
     * @param  array{sheets: list<array{file: string, sheet: string, rows?: int}>, bid_ids?: list<int>}  $pick
     */
    private function linesQueryForPick(OfferComparison $comparison, array $pick)
    {
        $query = $comparison->lines();
        if (! Schema::hasColumn('offer_comparison_lines', 'source_file')) {
            return $query;
        }
        $query->where(function ($outer) use ($pick) {
            foreach ($pick['sheets'] as $sheet) {
                $outer->orWhere(function ($q) use ($sheet) {
                    $file = $sheet['file'];
                    $name = $sheet['sheet'];
                    if ($file === '') {
                        $q->where(function ($w) {
                            $w->whereNull('source_file')->orWhere('source_file', '');
                        });
                    } else {
                        $q->where('source_file', $file);
                    }
                    if ($name === '') {
                        $q->where(function ($w) {
                            $w->whereNull('source_sheet')->orWhere('source_sheet', '');
                        });
                    } else {
                        $short = ExcelSheetCopy::shortSheet($name);
                        $names = array_values(array_unique(array_filter(
                            [$name, $short],
                            static fn (string $value) => $value !== ''
                        )));
                        $q->where(function ($w) use ($names, $short) {
                            $w->whereIn('source_sheet', $names);
                            // Excel parseri ponekad sačuvaju prefiks reda, npr.
                            // „F12: ARMIRAČKI”, dok linija ostane na kratkom nazivu.
                            if ($short !== '') {
                                $w->orWhere('source_sheet', 'like', 'F%: '.$short);
                            }
                        });
                    }
                });
            }
        });

        return $query;
    }

    /**
     * @param  array{sheets: list<array{file: string, sheet: string, rows?: int}>, bid_ids?: list<int>}  $pick
     */
    private function countLinesForPick(OfferComparison $comparison, array $pick): int
    {
        if (($pick['sheets'] ?? []) === []) {
            return 0;
        }

        return (int) $this->linesQueryForPick($comparison, $pick)->count();
    }

    /**
     * @param  array{sheets: list<array{file: string, sheet: string, rows?: int}>, bid_ids?: list<int>}  $pick
     */
    private function excelCopyRowCountForPick(OfferComparison $comparison, array $pick): int
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $grids = is_array($meta['excel_sheet_grids'] ?? null) ? $meta['excel_sheet_grids'] : [];
        $max = 0;
        foreach ($pick['sheets'] ?? [] as $sheet) {
            $file = trim((string) ($sheet['file'] ?? ''));
            $name = trim((string) ($sheet['sheet'] ?? ''));
            $found = ExcelSheetCopy::find($grids, $file, $name);
            if (! is_array($found)) {
                continue;
            }
            $rows = is_array($found['rows'] ?? null) ? $found['rows'] : [];
            $max = max($max, count($rows));
        }

        return $max;
    }

    /**
     * @param  array{sheets: list<array{file: string, sheet: string, rows?: int}>, bid_ids?: list<int>}  $pick
     * @return \Illuminate\Support\Collection<int, OfferComparisonLine>
     */
    private function linesForPick(OfferComparison $comparison, array $pick, int $offset = 0, ?int $limit = null)
    {
        if (($pick['sheets'] ?? []) === []) {
            return collect();
        }
        $query = $this->linesQueryForPick($comparison, $pick)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->with('values');
        if ($offset > 0) {
            $query->offset($offset);
        }
        if ($limit !== null && $limit > 0) {
            $query->limit($limit);
        }

        return $query->get();
    }

    /**
     * Linije za Excel-copy page: po excel_row brojevima vidljivog chunk-a (ne po sort_order offsetu).
     * Padding ±2 da „Obračun” red pored pozicije ostane u mapi.
     *
     * @param  array{sheets: list<array{file: string, sheet: string, rows?: int}>, bid_ids?: list<int>}  $pick
     * @return \Illuminate\Support\Collection<int, OfferComparisonLine>
     */
    private function linesForExcelCopyPage(
        OfferComparison $comparison,
        array $pick,
        int $offset = 0,
        ?int $limit = null
    ) {
        if ($limit === null || $limit <= 0) {
            return $this->linesForPick($comparison, $pick, 0, null);
        }

        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $grids = is_array($meta['excel_sheet_grids'] ?? null) ? $meta['excel_sheet_grids'] : [];
        $gridRows = is_array($meta['excel_grid_rows'] ?? null) ? $meta['excel_grid_rows'] : [];

        $excelRowNums = [];
        $matchKeys = [];
        foreach ($pick['sheets'] ?? [] as $sheet) {
            $file = trim((string) ($sheet['file'] ?? ''));
            $name = trim((string) ($sheet['sheet'] ?? ''));
            $found = ExcelSheetCopy::find($grids, $file, $name);
            if (! is_array($found) || ! is_array($found['rows'] ?? null)) {
                continue;
            }
            $slice = array_slice(array_values($found['rows']), max(0, $offset), $limit);
            foreach ($slice as $copyRow) {
                $rowNo = (int) ($copyRow['excel_row'] ?? 0);
                if ($rowNo <= 0) {
                    continue;
                }
                for ($delta = -2; $delta <= 2; $delta++) {
                    $padded = $rowNo + $delta;
                    if ($padded <= 0) {
                        continue;
                    }
                    $excelRowNums[$padded] = true;
                    $matchKeys['xl:'.md5($file.'|'.$name.'|'.$padded)] = true;
                }
            }
        }

        foreach ($gridRows as $mk => $grow) {
            if (! is_array($grow)) {
                continue;
            }
            $rowNo = (int) ($grow['row'] ?? 0);
            if ($rowNo > 0 && isset($excelRowNums[$rowNo])) {
                $matchKeys[(string) $mk] = true;
            }
        }

        if ($matchKeys === []) {
            return $this->linesForPick($comparison, $pick, $offset, $limit);
        }

        $keys = array_keys($matchKeys);
        $lines = $this->linesQueryForPick($comparison, $pick)
            ->whereIn('match_key', $keys)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->with('values')
            ->get();

        $manual = $this->linesQueryForPick($comparison, $pick)
            ->where('match_key', 'like', 'manual:%')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->with('values')
            ->get()
            ->filter(function (OfferComparisonLine $line) use ($excelRowNums, $gridRows) {
                $grow = $gridRows[(string) $line->match_key] ?? null;
                $rowNo = is_array($grow) ? (int) ($grow['row'] ?? 0) : 0;

                return $rowNo > 0 && isset($excelRowNums[$rowNo]);
            });

        return $lines
            ->concat($manual)
            ->unique('id')
            ->sortBy([
                ['sort_order', 'asc'],
                ['id', 'asc'],
            ])
            ->values();
    }

    /**
     * @param  array{sheets: list<array{file: string, sheet: string}>, bid_ids?: list<int>}  $pick
     */
    private function pickIncludesRecapSheet(OfferComparison $comparison, array $pick): bool
    {
        foreach ($pick['sheets'] ?? [] as $row) {
            $file = trim((string) ($row['file'] ?? ''));
            $sheet = trim((string) ($row['sheet'] ?? ''));
            if ($sheet !== '' && ExcelSheetCopy::isRecapSheet($comparison, $file, $sheet)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Keep only Excel blobs for files in the current sheet pick (request memory only).
     *
     * @param  array{sheets: list<array{file: string, sheet: string}>, bid_ids?: list<int>}  $pick
     */
    private function slimMetaForSheetPick(OfferComparison $comparison, array $pick, bool $keepSiblingSheets = false): void
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        if ($meta === [] || ($pick['sheets'] ?? []) === []) {
            return;
        }

        $files = [];
        $sheets = [];
        foreach ($pick['sheets'] as $row) {
            $file = trim((string) ($row['file'] ?? ''));
            $sheet = trim((string) ($row['sheet'] ?? ''));
            if ($file !== '') {
                $files[$file] = true;
            }
            if ($sheet !== '') {
                $sheets[$sheet] = true;
                $short = ExcelSheetCopy::shortSheet($sheet);
                if ($short !== '') {
                    $sheets[$short] = true;
                }
            }
        }
        if ($files === [] && $sheets === []) {
            return;
        }

        $lineKeys = [];
        foreach ($comparison->lines as $line) {
            $lineKeys[(string) $line->match_key] = true;
        }
        if (isset($meta['excel_grid_rows']) && is_array($meta['excel_grid_rows'])) {
            $keptRows = [];
            foreach ($meta['excel_grid_rows'] as $key => $row) {
                if (isset($lineKeys[(string) $key])) {
                    $keptRows[$key] = $row;
                }
            }
            $meta['excel_grid_rows'] = $keptRows;
        }

        $keepGridKey = function (string $key) use ($files, $sheets, $keepSiblingSheets): bool {
            $parts = explode('||', $key, 2);
            $file = trim((string) ($parts[0] ?? ''));
            $sheet = trim((string) ($parts[1] ?? ''));
            if ($files !== [] && $file !== '' && ! isset($files[$file])) {
                return false;
            }
            // Recap paint: keep sibling sheets of the same file for cross-sheet formulas.
            if ($keepSiblingSheets && $files !== [] && $file !== '' && isset($files[$file])) {
                return true;
            }
            if ($sheets === []) {
                return $files === [] || ($file !== '' && isset($files[$file]));
            }
            $short = ExcelSheetCopy::shortSheet($sheet);

            return isset($sheets[$sheet]) || ($short !== '' && isset($sheets[$short]));
        };

        foreach (['excel_grids', 'excel_sheet_grids', 'excel_formula_grids', 'excel_recap_tables'] as $bucket) {
            if (! isset($meta[$bucket]) || ! is_array($meta[$bucket])) {
                continue;
            }
            $kept = [];
            foreach ($meta[$bucket] as $key => $value) {
                if ($keepGridKey((string) $key)) {
                    $kept[$key] = $value;
                }
            }
            $meta[$bucket] = $kept;
        }

        // Oznake i komentari sheeta ostaju celi: panel tenderske dokumentacije
        // lista sve sheetove, i kad je u gridu otvoren samo jedan.

        // Formula cache: keep only rows on the visible page (full refresh still in DB).
        if (isset($meta['excel_formula_value_cache']) && is_array($meta['excel_formula_value_cache'])) {
            $cache = $meta['excel_formula_value_cache'];
            if (isset($cache['by_match_key']) && is_array($cache['by_match_key']) && $lineKeys !== []) {
                $keptCache = [];
                foreach ($cache['by_match_key'] as $key => $value) {
                    if (isset($lineKeys[(string) $key])) {
                        $keptCache[$key] = $value;
                    }
                }
                $cache['by_match_key'] = $keptCache;
            }
            $meta['excel_formula_value_cache'] = $cache;
        }

        $comparison->meta = $meta;
        // In-memory only — do not persist a slimmed meta blob.
        $comparison->syncOriginalAttribute('meta');
    }

    private function packSheet(string $file, string $sheet): string
    {
        return rawurlencode($file)."\t".rawurlencode($sheet);
    }

    /**
     * @param  array{sheets: list<array{file: string, sheet: string, rows: int}>, bid_ids: list<int>}  $pick
     */
    private function gridPickLabel(array $pick, OfferComparison $comparison): string
    {
        $sheetLabels = collect($pick['sheets'])->map(function (array $row) {
            $name = $row['sheet'] !== '' ? $row['sheet'] : 'bez sheeta';

            return $row['file'] !== '' ? $row['file'].' · '.$name : $name;
        });
        $sheets = $sheetLabels->take(6)->implode(', ');
        if ($sheetLabels->count() > 6) {
            $sheets .= ' i još '.($sheetLabels->count() - 6);
        }

        return $sheets;
    }

    private function logPrep(OfferComparison $comparison, string $action, ?string $comment = null, array $meta = []): void
    {
        app(OfferComparisonActivityLogger::class)->log($comparison, $action, $comment, $meta);
    }

    private function cellPlaceLabel(string $cellKey): string
    {
        if (preg_match('/^g:(\d+)$/', $cellKey, $match)) {
            return 'kolona '.((int) $match[1] + 1);
        }
        if (preg_match('/^p:([a-z]+)$/', $cellKey, $match)) {
            return $match[1];
        }
        if (preg_match('/^b:\d+:([a-z]+)$/', $cellKey, $match)) {
            return match ($match[1]) {
                'opis' => 'opis ponude',
                'kol' => 'količina ponude',
                'jc' => 'jc ponude',
                'uk' => 'ukupno ponude',
                'isp' => 'isporuka ponude',
                'jm' => 'jm ponude',
                'nema' => 'ponuda nema stavku',
                default => $match[1],
            };
        }

        return $cellKey;
    }

    /**
     * Da li izmena ćelije zadržava original u prikazu (dual original + izmena).
     */
    private function cellNoteKeepsOriginalDisplay(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        string $cellKey
    ): bool {
        if (preg_match('/^b:\d+:jc(?:_rad|_mat)?$/', $cellKey) || in_array($cellKey, ['p:cena', 'p:ukupno', 'p:sifra'], true)) {
            return false;
        }
        if (preg_match('/^g:(\d+)$/', $cellKey, $match)) {
            $index = (int) $match[1];
            // Rad / materijal: original + izmena (kao JM/količina).
            if ($this->predmerColumnIndex($comparison, $line, 'cena_rad') === $index
                || $this->predmerColumnIndex($comparison, $line, 'cena_materijal') === $index) {
                return true;
            }
            if ($this->predmerColumnIndex($comparison, $line, 'cena') === $index
                || $this->predmerColumnIndex($comparison, $line, 'ukupno') === $index) {
                return false;
            }
            $grid = $this->excelGridForLine($comparison, $line);
            $headers = is_array($grid) && is_array($grid['headers'] ?? null) ? array_values($grid['headers']) : [];
            $headerLabel = \App\Support\PredmerHeaderColumns::scalarLabel($headers[$index] ?? '');
            $kind = \App\Support\PredmerHeaderColumns::kind($headerLabel);
            $field = \App\Support\PredmerHeaderColumns::field($headerLabel);
            if (in_array($kind, ['cena_rad', 'cena_materijal'], true)) {
                return true;
            }
            $isCodeColumn = $field === 'sifra' || (
                $index === 0
                && $headerLabel !== ''
                && $field !== 'redni_broj'
                && ! in_array($kind, ['opis', 'jm', 'isporuka', 'kolicina', 'ukupno'], true)
                && ! \App\Support\PredmerHeaderColumns::isUnitPriceKind($kind)
            );
            if ($isCodeColumn || \App\Support\PredmerHeaderColumns::isUnitPriceKind($kind) || $kind === 'ukupno') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return 'kolicina'|'jm'|null
     */
    private function jmOrQtyCellRole(OfferComparison $comparison, OfferComparisonLine $line, string $cellKey): ?string
    {
        if (preg_match('/^b:\d+:(kol|jm)$/', $cellKey, $match)) {
            return $match[1] === 'kol' ? 'kolicina' : 'jm';
        }
        if (preg_match('/^p:(kolicina|kol|jm)$/', $cellKey, $match)) {
            return $match[1] === 'kol' ? 'kolicina' : $match[1];
        }
        if (! preg_match('/^g:(\d+)$/', $cellKey, $match)) {
            return null;
        }
        $index = (int) $match[1];
        if ($this->predmerColumnIndex($comparison, $line, 'kolicina') === $index) {
            return 'kolicina';
        }
        if ($this->predmerColumnIndex($comparison, $line, 'jm') === $index) {
            return 'jm';
        }
        $grid = $this->excelGridForLine($comparison, $line);
        $headers = is_array($grid['headers'] ?? null) ? array_values($grid['headers']) : [];
        $label = \App\Support\PredmerHeaderColumns::scalarLabel($headers[$index] ?? '');
        $kind = \App\Support\PredmerHeaderColumns::kind($label);

        return in_array($kind, ['kolicina', 'jm'], true) ? $kind : null;
    }

    /**
     * Ažuriraj samo ciljanu ćeliju: ponuda → line_value te ponude; predmer → predmer polje.
     * Bez uzajamnog kopiranja na ostale kolone/ponude.
     */
    private function applyJmOrQtyLineFields(
        OfferComparison $comparison,
        OfferComparisonLine $line,
        string $role,
        string $text,
        string $cellKey = ''
    ): void {
        if ($role === 'kolicina') {
            $qty = $text === '' ? null : LocalizedNumber::parse($text);
            if ($text !== '' && $qty === null) {
                $qty = ManualCalcPrice::fromText($text);
            }
            if (preg_match('/^b:(\d+):kol$/', $cellKey, $bidMatch)) {
                $bidId = (int) $bidMatch[1];
                $row = OfferComparisonLineValue::query()
                    ->where('offer_comparison_line_id', $line->id)
                    ->where('offer_comparison_bid_id', $bidId)
                    ->first();
                $cena = ($row && $row->cena !== null && $row->cena !== '')
                    ? (float) $row->cena
                    : null;
                if ($cena === null) {
                    $jcNote = trim((string) ($comparison->meta['cell_notes'][(string) $line->match_key]['b:'.$bidId.':jc']['text'] ?? ''));
                    if ($jcNote !== '') {
                        $cena = ManualCalcPrice::fromText($jcNote) ?? LocalizedNumber::parse($jcNote);
                    }
                }
                $ukupno = ($qty !== null && $cena !== null) ? round($qty * $cena, 4) : null;
                OfferComparisonLineValue::query()->updateOrCreate(
                    [
                        'offer_comparison_line_id' => $line->id,
                        'offer_comparison_bid_id' => $bidId,
                    ],
                    [
                        'kolicina' => $qty,
                        'ukupno' => $ukupno,
                        'cena' => $cena ?? $row?->cena,
                        'status' => $row?->status ?? OfferComparisonLineValue::STATUS_OK,
                        'opis' => $row?->opis ?? $line->opis,
                    ]
                );

                return;
            }
            // Predmer količina (p:kol / g:N) — ne dira količine ponuda.
            // R+M split: ukupno = (JC rad + JC mat) × kol; inače JC × kol.
            $cena = null;
            $splitBoth = (int) ($line->selected_rad_bid_id ?? 0) > 0
                && (int) ($line->selected_materijal_bid_id ?? 0) > 0;
            if ($splitBoth) {
                $parts = $this->dualJcPartsForLine($comparison, $line, null);
                $cena = $parts['combined'];
            }
            if ($cena === null && $line->predmer_cena !== null && $line->predmer_cena !== '') {
                $cena = (float) $line->predmer_cena;
            }
            $ukupno = ($qty !== null && $cena !== null) ? round($qty * $cena, 4) : null;
            $line->update([
                'predmer_kolicina' => $qty,
                'predmer_ukupno' => $ukupno,
            ]);

            return;
        }

        if ($role === 'jm') {
            if (preg_match('/^b:\d+:jm$/', $cellKey)) {
                return;
            }
            $line->update(['jm' => $text === '' ? null : mb_substr($text, 0, 64)]);
        }
    }

    /**
     * FI % is set on TEP 0 (null/empty = missing; 0 is a valid value).
     * Tender relation is often loaded with only id,name — then FI is read separately.
     */
    private function marginIsDefined(OfferComparison $comparison): bool
    {
        $value = $this->tenderMarginRaw($comparison);

        return $value !== null && $value !== '';
    }

    /**
     * FI for processing / outgoing offer: always from tender TEP 0 (not from obrada form).
     */
    private function marginPercent(OfferComparison $comparison): float
    {
        if (! $this->marginIsDefined($comparison)) {
            return round((float) ($comparison->meta['margin_percent'] ?? 0), 4);
        }

        return round((float) $this->tenderMarginRaw($comparison), 4);
    }

    private function tenderMarginRaw(OfferComparison $comparison): mixed
    {
        $tenderId = (int) ($comparison->tender_id ?? 0);
        if ($tenderId <= 0 && $comparison->project_id) {
            $tenderId = (int) (Project::query()->whereKey($comparison->project_id)->value('tender_id') ?? 0);
        }
        if ($tenderId <= 0) {
            return null;
        }

        $tender = $comparison->relationLoaded('tender') ? $comparison->tender : null;
        if (
            $tender
            && (int) $tender->id === $tenderId
            && array_key_exists('tep0_marza_percent', $tender->getAttributes())
        ) {
            return $tender->tep0_marza_percent;
        }

        return Tender::query()->whereKey($tenderId)->value('tep0_marza_percent');
    }

    /** Član tima tendera (i administrator) preuzima izlazni ZIP i dok pozicije nisu sve pokrivene. */
    private function canDownloadIzlaznaAnytime(OfferComparison $comparison): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }
        if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'superadmin'])) {
            return true;
        }
        $tender = $comparison->relationLoaded('tender') ? $comparison->tender : $comparison->tender()->first();
        if ($tender instanceof Tender) {
            return TenderTeamAccess::userInTenderTeam($user, $tender);
        }

        return false;
    }

    private function canViewPreparationLog(OfferComparison $comparison): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }
        if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'superadmin'])) {
            return true;
        }
        if ((int) $comparison->user_id === (int) $user->id) {
            return true;
        }
        $tender = $comparison->relationLoaded('tender') ? $comparison->tender : $comparison->tender()->first();
        if ($tender instanceof Tender) {
            return TenderTeamAccess::userInTenderTeam($user, $tender)
                || TenderTeamAccess::canManageDocsAndOffersUi($user, $tender);
        }

        return false;
    }

    private function hidePredmerPrices(OfferComparison $comparison): bool
    {
        return PredmerCommercialAccess::hidePricesOnApprovedOffer(
            Auth::user(),
            $comparison->tender_id ? (int) $comparison->tender_id : null
        );
    }

    private function downloadMaskedIfNeeded(OfferComparison $comparison, string $path, string $name): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        if ($this->hidePredmerPrices($comparison) && is_file($path)) {
            app(PredmerWorkbookPriceMask::class)->maskPath($path);
        }

        return response()->download($path, $name)->deleteFileAfterSend(true);
    }

    private function canEditObrada(OfferComparison $comparison): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }
        if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'superadmin'])) {
            return true;
        }
        $tender = $comparison->relationLoaded('tender') ? $comparison->tender : $comparison->tender()->first();
        if ($tender instanceof Tender) {
            return TenderTeamAccess::userInTenderTeam($user, $tender)
                || TenderTeamAccess::canManageDocsAndOffersUi($user, $tender);
        }

        return (int) $comparison->user_id === (int) $user->id;
    }

    private function abortUnlessCanEditObrada(OfferComparison $comparison): void
    {
        abort_unless($this->canEditObrada($comparison), 403);
    }

    /**
     * @return array{total: int, filled: int, percent: int, popunjeno: list<string>, bid_counts: array<int, int>}
     */
    private function fillStats(OfferComparison $comparison): array
    {
        $lines = $comparison->relationLoaded('lines')
            ? $comparison->lines
            : $comparison->lines()->get();
        $workLines = $lines->filter(fn ($l) => $comparison->lineCountsForObrada($l));
        $total = $workLines->count();
        $filled = $workLines->filter(fn ($l) => $l->hasChosenPrice())->count();
        $groups = [];
        $bidCounts = [];
        foreach ($lines as $line) {
            if (! $comparison->lineCountsForObrada($line)) {
                continue;
            }
            $chosenIds = array_filter([
                $line->selected_bid_id ? (int) $line->selected_bid_id : null,
                $line->selected_rad_bid_id ? (int) $line->selected_rad_bid_id : null,
                $line->selected_materijal_bid_id ? (int) $line->selected_materijal_bid_id : null,
            ]);
            foreach (array_unique($chosenIds) as $bidId) {
                $bidCounts[$bidId] = ($bidCounts[$bidId] ?? 0) + 1;
            }
            if (! $line->in_predmer) {
                continue;
            }
            $sheet = trim((string) ($line->source_sheet ?? ''));
            if ($sheet === '') {
                continue;
            }
            $file = trim((string) ($line->source_file ?? ''));
            $key = $file.'|'.$sheet;
            if (! isset($groups[$key])) {
                $groups[$key] = ['total' => 0, 'filled' => 0];
            }
            $groups[$key]['total']++;
            if ($line->hasChosenPrice()) {
                $groups[$key]['filled']++;
            }
        }
        $popunjeno = [];
        foreach ($groups as $key => $counts) {
            if ($counts['total'] > 0 && $counts['filled'] === $counts['total']) {
                $popunjeno[] = $key;
            }
        }

        return [
            'total' => $total,
            'filled' => $filled,
            'percent' => $total > 0 ? (int) round(100 * $filled / $total) : 0,
            'popunjeno' => $popunjeno,
            'bid_counts' => $bidCounts,
        ];
    }

    /**
     * @return list<string>
     */
    private function markWorked(OfferComparison $comparison, OfferComparisonLine $line, ?int $bidId): array
    {
        $userId = Auth::id();
        if (! $userId) {
            return [];
        }
        $now = now();
        $sheet = trim((string) ($line->source_sheet ?? ''));
        $workerIds = [];
        if ($bidId && $sheet !== '' && Schema::hasColumn('offer_comparison_sheet_statuses', 'worked_by')) {
            $workerIds = [(int) $userId];
            $hasWorkers = Schema::hasColumn('offer_comparison_sheet_statuses', 'worker_ids');
            $matches = OfferComparisonSheetStatus::query()
                ->where('offer_comparison_id', $comparison->id)
                ->where('source_key', OfferComparisonSheetStatus::predmerKey())
                ->get()
                ->filter(function (OfferComparisonSheetStatus $st) use ($sheet) {
                    $name = (string) $st->sheet_name;
                    $short = preg_match('/^F\d+:\s*(.+)$/u', $name, $m) ? $m[1] : $name;

                    return $name === $sheet || $short === $sheet;
                });
            if ($matches->isEmpty()) {
                $payload = [
                    'worked_by' => $userId,
                    'worked_at' => $now,
                ];
                if ($hasWorkers) {
                    $payload['worker_ids'] = $workerIds;
                }
                OfferComparisonSheetStatus::updateOrCreate(
                    [
                        'offer_comparison_id' => $comparison->id,
                        'source_key' => OfferComparisonSheetStatus::predmerKey(),
                        'sheet_name' => $sheet,
                    ],
                    $payload
                );
            } else {
                $workerIds = [(int) $userId];
                foreach ($matches as $st) {
                    $workerIds = array_merge($workerIds, $this->statusWorkerIds($st));
                }
                $workerIds = array_values(array_unique($workerIds));
                foreach ($matches as $st) {
                    $payload = [
                        'worked_by' => $userId,
                        'worked_at' => $now,
                    ];
                    if ($hasWorkers) {
                        $payload['worker_ids'] = $workerIds;
                    }
                    $st->update($payload);
                }
            }
        }
        if ($bidId && Schema::hasColumn('offer_comparison_bids', 'worked_by')) {
            OfferComparisonBid::query()->whereKey($bidId)->update([
                'worked_by' => $userId,
                'worked_at' => $now,
            ]);
        }

        if ($workerIds === []) {
            return [];
        }
        $names = \App\Models\User::query()->whereIn('id', $workerIds)->pluck('name', 'id');
        $ordered = [];
        foreach ($workerIds as $id) {
            if (isset($names[$id])) {
                $ordered[] = (string) $names[$id];
            }
        }

        return $ordered;
    }

    /**
     * @return list<array{key: string, file: string, sheet: string, headers: list<mixed>, kolicina: ?int, cena: ?int, ukupno: ?int}>
     */
    /**
     * @param  list<array{file?: string, sheet?: string}>|null  $onlySheets
     * @return list<array<string, mixed>>
     */
    private function valueColumnSheets(OfferComparison $comparison, ?array $onlySheets = null): array
    {
        $grids = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class)
            ->excelGridsOnly($comparison, $onlySheets);
        $saved = is_array($comparison->meta['value_columns'] ?? null) ? $comparison->meta['value_columns'] : [];
        $sheets = [];
        foreach ($grids as $key => $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $headers = array_values(is_array($grid['headers'] ?? null) ? $grid['headers'] : []);
            if ($headers === []) {
                continue;
            }
            $choice = is_array($saved[$key] ?? null) ? $saved[$key] : [];
            $explicit = is_array($choice['explicit'] ?? null) ? $choice['explicit'] : [];
            $flatHeaders = array_map(fn ($header) => $this->scalarHeaderLabel($header), $headers);
            $file = (string) ($grid['file'] ?? '');
            $sheet = (string) ($grid['sheet'] ?? '');
            if ($file === '' || $sheet === '') {
                if (str_contains((string) $key, '||')) {
                    [$fileFromKey, $sheetFromKey] = \App\Models\OfferComparisonSheetBlob::unpackKey((string) $key);
                    $file = $file !== '' ? $file : $fileFromKey;
                    $sheet = $sheet !== '' ? $sheet : $sheetFromKey;
                } elseif (str_contains((string) $key, "\t")) {
                    [$fileFromKey, $sheetFromKey] = array_pad(explode("\t", (string) $key, 2), 2, '');
                    $file = $file !== '' ? $file : rawurldecode($fileFromKey);
                    $sheet = $sheet !== '' ? $sheet : rawurldecode($sheetFromKey);
                }
            }
            $sheetRow = [
                'key' => (string) $key,
                'file' => $file,
                'sheet' => $sheet,
                'headers' => $flatHeaders,
                'explicit' => $explicit,
                'is_recap' => $this->isRecapColumnSheet($comparison, $file, $sheet),
            ];
            foreach (['opis', 'jm', 'kolicina', 'cena', 'cena_rad', 'cena_materijal', 'ukupno'] as $role) {
                $sheetRow[$role.'_guess'] = $this->guessHeaderIndex($flatHeaders, $role);
                $sheetRow[$role] = in_array($role, $explicit, true)
                    ? $this->chosenColumnIndex($choice, $role, null)
                    : null;
            }
            $sheets[] = $sheetRow;
        }

        return $sheets;
    }

    /**
     * @param  list<array{file?: string, sheet?: string}>|null  $onlySheets
     * @return array{
     *   unique_headers: list<array{label: string, is_price: bool, checked: bool}>,
     *   recap_sheets: list<array{key: string, file: string, sheet: string, headers: list<array{index: int, label: string, checked: bool}}>
     * }
     */
    private function priceColumnPicker(OfferComparison $comparison, ?array $onlySheets = null): array
    {
        $grids = app(\App\Services\OfferComparison\OfferComparisonSheetBlobStore::class)
            ->excelGridsOnly($comparison, $onlySheets);
        $saved = is_array($comparison->meta['value_columns'] ?? null) ? $comparison->meta['value_columns'] : [];
        $savedHeaders = is_array($comparison->meta['price_column_headers'] ?? null)
            ? $comparison->meta['price_column_headers']
            : null;
        $checkedNorms = [];
        if (is_array($savedHeaders)) {
            foreach ($savedHeaders as $label) {
                $norm = $this->normalizeHeaderLabel($this->scalarHeaderLabel($label));
                if ($norm !== '') {
                    $checkedNorms[$norm] = true;
                }
            }
        } else {
            foreach ($grids as $key => $grid) {
                if (! is_array($grid)) {
                    continue;
                }
                $sheetName = (string) ($grid['sheet'] ?? '');
                $fileName = (string) ($grid['file'] ?? '');
                if ($this->isRecapColumnSheet($comparison, $fileName, $sheetName)) {
                    continue;
                }
                $headers = array_values(is_array($grid['headers'] ?? null) ? $grid['headers'] : []);
                $choice = is_array($saved[(string) $key] ?? null) ? $saved[(string) $key] : [];
                $indexes = [];
                if (isset($choice['cena_indexes']) && is_array($choice['cena_indexes'])) {
                    $indexes = array_map('intval', $choice['cena_indexes']);
                } elseif (array_key_exists('cena', $choice) && $choice['cena'] !== null && $choice['cena'] !== '') {
                    $indexes = [(int) $choice['cena']];
                }
                foreach ($indexes as $index) {
                    if (! isset($headers[$index])) {
                        continue;
                    }
                    $norm = $this->normalizeHeaderLabel($this->scalarHeaderLabel($headers[$index]));
                    if ($norm !== '') {
                        $checkedNorms[$norm] = true;
                    }
                }
            }
        }
        $hasSavedChoice = is_array($savedHeaders) || $checkedNorms !== [];

        $unique = [];
        $recapSheets = [];
        foreach ($grids as $key => $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $headers = array_values(is_array($grid['headers'] ?? null) ? $grid['headers'] : []);
            if ($headers === []) {
                continue;
            }
            $sheetName = (string) ($grid['sheet'] ?? '');
            $fileName = (string) ($grid['file'] ?? '');
            $isRecap = $this->isRecapColumnSheet($comparison, $fileName, $sheetName);
            if ($isRecap) {
                $recapHeaders = [];
                $choice = is_array($saved[(string) $key] ?? null) ? $saved[(string) $key] : [];
                $hasSavedRecapChoice = array_key_exists('cena_indexes', $choice) || array_key_exists('cena', $choice);
                $selectedIndexes = isset($choice['cena_indexes']) && is_array($choice['cena_indexes'])
                    ? array_map('intval', $choice['cena_indexes'])
                    : (isset($choice['cena']) && $choice['cena'] !== '' ? [(int) $choice['cena']] : []);
                foreach ($headers as $index => $headerLabel) {
                    $label = $this->scalarHeaderLabel($headerLabel);
                    $display = $label !== '' ? $label : 'Kolona '.((int) $index + 1);
                    $checked = $hasSavedRecapChoice
                        ? in_array((int) $index, $selectedIndexes, true)
                        : $this->headerLooksLikePrice($display);
                    $recapHeaders[] = [
                        'index' => (int) $index,
                        'label' => $display,
                        'checked' => $checked,
                    ];
                }
                $recapSheets[] = [
                    'key' => (string) $key,
                    'file' => (string) ($grid['file'] ?? ''),
                    'sheet' => $sheetName,
                    'headers' => $recapHeaders,
                ];

                continue;
            }

            foreach ($headers as $headerLabel) {
                $label = $this->scalarHeaderLabel($headerLabel);
                if ($label === '') {
                    continue;
                }
                $norm = $this->normalizeHeaderLabel($label);
                if ($norm === '' || isset($unique[$norm])) {
                    continue;
                }
                $isPrice = $this->headerLooksLikePrice($label);
                $unique[$norm] = [
                    'label' => $label,
                    'is_price' => $isPrice,
                    'checked' => $hasSavedChoice ? isset($checkedNorms[$norm]) : $isPrice,
                ];
            }
        }

        $uniqueHeaders = array_values($unique);
        usort($uniqueHeaders, static function (array $a, array $b): int {
            if ($a['is_price'] !== $b['is_price']) {
                return $a['is_price'] ? -1 : 1;
            }

            return strcmp((string) $a['label'], (string) $b['label']);
        });

        return [
            'unique_headers' => $uniqueHeaders,
            'recap_sheets' => $recapSheets,
        ];
    }

    private function isRecapColumnSheet(OfferComparison $comparison, string $file, string $sheet): bool
    {
        return \App\Support\PredmerSheetClassifier::isRecapOrNonPositionSheet($sheet)
            || ExcelSheetCopy::isRecapSheet($comparison, $file, $sheet);
    }

    private function headerSlug(mixed $value): string
    {
        $text = $this->scalarHeaderLabel($value);
        if ($text === '') {
            return '';
        }

        return \Illuminate\Support\Str::slug(mb_strtolower($text), '_');
    }

    private function scalarHeaderLabel(mixed $value): string
    {
        if (is_string($value) || is_numeric($value)) {
            return trim(preg_replace('/\s+/u', ' ', str_replace(["\r", "\n"], ' ', (string) $value)) ?? '');
        }
        if (is_array($value)) {
            $parts = [];
            array_walk_recursive($value, function ($item) use (&$parts) {
                if (is_string($item) || is_numeric($item)) {
                    $text = trim(preg_replace('/\s+/u', ' ', str_replace(["\r", "\n"], ' ', (string) $item)) ?? '');
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                }
            });

            return trim(implode(' ', $parts));
        }
        if (is_object($value) && method_exists($value, '__toString')) {
            return trim(preg_replace('/\s+/u', ' ', str_replace(["\r", "\n"], ' ', (string) $value)) ?? '');
        }

        return '';
    }

    private function normalizeHeaderLabel(string $label): string
    {
        $name = mb_strtolower(trim($label));
        if ($name === '') {
            return '';
        }

        return \Illuminate\Support\Str::slug($name, '_');
    }

    private function headerLooksLikePrice(string $label): bool
    {
        $name = mb_strtolower(trim($label));
        $slug = $this->normalizeHeaderLabel($label);
        if ($slug === '') {
            return false;
        }
        if ($this->headerLooksLikeQuantity($label)) {
            return false;
        }
        $looksLikePrice = str_contains($slug, 'cena')
            || str_contains($slug, 'price')
            || str_contains($slug, 'jc')
            || str_contains($name, 'jediničn')
            || str_contains($name, 'jedinicn')
            || str_contains($slug, 'jedinicn');
        if ($looksLikePrice) {
            return true;
        }
        // Jedinica mere nije cena („jedinica” sadrži „jedinic”).
        if (
            $slug === 'jm'
            || str_contains($slug, 'jedinica')
            || str_contains($name, 'j.m')
            || $name === 'j.m.'
        ) {
            return false;
        }

        return false;
    }

    private function headerLooksLikeQuantity(string $label): bool
    {
        $name = mb_strtolower(trim($label));
        $slug = $this->normalizeHeaderLabel($label);

        return str_contains($slug, 'kolicina')
            || $slug === 'kol'
            || str_contains($name, 'količ')
            || str_contains($name, 'kolic');
    }

    /**
     * @param  array<string, mixed>  $choice
     */
    private function chosenColumnIndex(array $choice, string $field, ?int $fallback): ?int
    {
        if (array_key_exists($field, $choice)) {
            return $choice[$field] === null || $choice[$field] === '' ? null : (int) $choice[$field];
        }

        return $fallback;
    }

    /**
     * @param  list<mixed>  $headers
     */
    private function guessHeaderIndex(array $headers, string $kind): ?int
    {
        foreach ($headers as $index => $label) {
            $name = mb_strtolower(trim((string) $label));
            $slug = \Illuminate\Support\Str::slug($name, '_');
            $headerKind = \App\Support\PredmerHeaderColumns::kind($this->scalarHeaderLabel($label));
            $match = match ($kind) {
                'opis' => $headerKind === 'opis',
                'kolicina' => str_contains($slug, 'kolicina') || $slug === 'kol' || str_contains($name, 'količ'),
                'cena' => $headerKind === 'cena',
                'cena_rad' => $headerKind === 'cena_rad',
                'cena_materijal' => $headerKind === 'cena_materijal',
                'ukupno' => str_contains($name, 'ukupno') || in_array($slug, ['vrednost', 'iznos'], true),
                'jm' => $headerKind === 'jm',
                default => false,
            };
            if ($match) {
                return (int) $index;
            }
        }

        return null;
    }

    /**
     * @param  list<mixed>  $headers
     */
    private function headerIndexByLabel(array $headers, string $label): ?int
    {
        $wanted = $this->normalizeHeaderLabel($this->scalarHeaderLabel($label));
        if ($wanted === '') {
            return null;
        }
        foreach ($headers as $index => $header) {
            if ($this->normalizeHeaderLabel($this->scalarHeaderLabel($header)) === $wanted) {
                return (int) $index;
            }
        }

        return null;
    }

    /**
     * @return array{total: float, by_file: array<string, float>}
     */
    private function selectedValueBreakdown(array $composed, OfferComparison $comparison): array
    {
        $lineFiles = [];
        foreach ($comparison->lines as $line) {
            $file = trim((string) ($line->source_file ?? ''));
            $lineFiles[(int) $line->id] = $file !== '' ? $file : '__other__';
        }
        $total = 0.0;
        $byFile = [];
        foreach ($composed['lines'] ?? [] as $cl) {
            if (empty($cl['source_bid_id']) || ($cl['ukupno'] ?? null) === null) {
                continue;
            }
            $amount = (float) $cl['ukupno'];
            $total += $amount;
            $key = $lineFiles[(int) ($cl['line_id'] ?? 0)] ?? '__other__';
            $byFile[$key] = round(($byFile[$key] ?? 0) + $amount, 2);
        }

        return [
            'total' => round($total, 2),
            'by_file' => $byFile,
        ];
    }

    /**
     * Notes for the grid: current text only. Full history is loaded on eye-icon click.
     *
     * @return array<string, array<string, array{user_id?: int, name?: string, text?: string, at?: string, has_history?: bool}>>
     */
    private function cellNotes(OfferComparison $comparison): array
    {
        $raw = $comparison->meta['cell_notes'] ?? [];
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $matchKey => $cells) {
            if (! is_array($cells)) {
                continue;
            }
            foreach ($cells as $cellKey => $note) {
                if (! is_array($note)) {
                    continue;
                }
                $text = trim((string) ($note['text'] ?? ''));
                $hasHistory = array_key_exists('has_history', $note)
                    ? (bool) $note['has_history']
                    : (CellNoteHistory::hasStoredHistory($note) || $text !== '');
                unset($note['history']);
                $note['has_history'] = $hasHistory;
                if ($text === '' && ! $hasHistory) {
                    continue;
                }
                $out[(string) $matchKey][(string) $cellKey] = $note;
            }
        }

        return $out;
    }

    /**
     * In-memory only (syncOriginal). Keeps cell text; drops history arrays from the request payload.
     */
    private function stripCellNoteHistoriesInMeta(OfferComparison $comparison): void
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $notes = is_array($meta['cell_notes'] ?? null) ? $meta['cell_notes'] : [];
        if ($notes === []) {
            return;
        }
        foreach ($notes as $matchKey => $cells) {
            if (! is_array($cells)) {
                continue;
            }
            foreach ($cells as $cellKey => $note) {
                if (! is_array($note)) {
                    continue;
                }
                $text = trim((string) ($note['text'] ?? ''));
                $hasHistory = CellNoteHistory::hasStoredHistory($note) || $text !== '';
                unset($note['history']);
                $note['has_history'] = $hasHistory;
                $notes[$matchKey][$cellKey] = $note;
            }
        }
        $meta['cell_notes'] = $notes;
        $comparison->meta = $meta;
        $comparison->syncOriginalAttribute('meta');
    }

    private function sheetComments(OfferComparison $comparison): array
    {
        $raw = $comparison->meta['sheet_comments'] ?? [];

        return is_array($raw) ? $raw : [];
    }

    private function predmerFileExists(OfferComparison $comparison, string $file): bool
    {
        $file = trim($file);
        if ($file === '') {
            return false;
        }
        $groups = $comparison->meta['available_sheets_by_file']['predmer'] ?? null;
        if (is_array($groups)) {
            foreach ($groups as $group) {
                if (trim((string) ($group['file_name'] ?? '')) === $file) {
                    return true;
                }
            }
        }
        $names = $comparison->meta['predmer_file_names'] ?? null;
        if (is_array($names) && in_array($file, array_map('strval', $names), true)) {
            return true;
        }

        return $comparison->lines()->where('source_file', $file)->exists();
    }

    private function predmerSheetExists(OfferComparison $comparison, string $file, string $sheet): bool
    {
        $groups = $comparison->meta['available_sheets_by_file']['predmer'] ?? null;
        if (! is_array($groups) || $groups === []) {
            $available = $comparison->meta['available_sheets']['predmer'] ?? [];
            if (! is_array($available)) {
                return false;
            }
            foreach ($available as $candidate) {
                if (ExcelSheetCopy::sameSheet('', (string) $candidate, '', $sheet)) {
                    return true;
                }
            }

            return false;
        }
        foreach ($groups as $group) {
            $name = trim((string) ($group['file_name'] ?? ''));
            if ($name !== $file) {
                continue;
            }
            $sheets = is_array($group['sheets'] ?? null) ? $group['sheets'] : [];
            foreach ($sheets as $candidate) {
                if (ExcelSheetCopy::sameSheet($name, (string) $candidate, $file, $sheet)) {
                    return true;
                }
            }

            return false;
        }

        $available = $comparison->meta['available_sheets']['predmer'] ?? [];
        if (! is_array($available)) {
            return false;
        }
        foreach ($available as $candidate) {
            if (ExcelSheetCopy::sameSheet('', (string) $candidate, '', $sheet)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{file?: string, sheet?: string}  $row
     */
    private function sheetStaysInObradaGrid(OfferComparison $comparison, array $row): bool
    {
        if (($row['sheet'] ?? '') === '' && ($row['file'] ?? '') === '') {
            return false;
        }

        return ! $comparison->excludedFromPredmerGrid(
            (string) ($row['file'] ?? ''),
            (string) ($row['sheet'] ?? '')
        );
    }

    /**
     * @return array<string, list<string>>
     */
    private function sheetWorkerLabels(OfferComparison $comparison): array
    {
        $ids = [];
        foreach ($comparison->sheetStatuses as $st) {
            foreach ($this->statusWorkerIds($st) as $id) {
                $ids[] = $id;
            }
        }
        $names = $ids === []
            ? collect()
            : \App\Models\User::query()->whereIn('id', array_values(array_unique($ids)))->pluck('name', 'id');
        $labels = [];
        foreach ($comparison->sheetStatuses as $st) {
            $people = [];
            foreach ($this->statusWorkerIds($st) as $id) {
                if (isset($names[$id])) {
                    $people[] = (string) $names[$id];
                }
            }
            $labels[OfferComparisonSheetStatus::lookupKey((string) $st->source_key, (string) $st->sheet_name)] = $people;
        }

        return $labels;
    }

    /**
     * @return list<int>
     */
    private function statusWorkerIds(OfferComparisonSheetStatus $st): array
    {
        $ids = [];
        if (Schema::hasColumn('offer_comparison_sheet_statuses', 'worker_ids') && is_array($st->worker_ids)) {
            $ids = array_map('intval', $st->worker_ids);
        }
        if ($st->worked_by) {
            $ids[] = (int) $st->worked_by;
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Komentari direktora i tenderskog tima po dokumentu ponude.
     *
     * @return array<int, list<array{who: string, user: string, status: string, badge: string, text: string}>>
     */
    private function bidTeamComments(OfferComparison $comparison): array
    {
        $bids = $comparison->bids;
        $listaIds = $bids->pluck('lista_ponuda_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $driveIds = $bids->pluck('drive_file_id')->map(fn ($id) => trim((string) $id))->filter()->unique()->values();

        $docs = collect();
        if (Schema::hasTable('ponuda_dokuments') && Schema::hasTable('ponuda_dokument_pregleds')
            && ($listaIds->isNotEmpty() || $driveIds->isNotEmpty())) {
            $docs = PonudaDokument::query()
                ->with(['pregledi.user:id,name'])
                ->where(function ($q) use ($listaIds, $driveIds) {
                    if ($listaIds->isNotEmpty()) {
                        $q->whereIn('lista_ponuda_id', $listaIds->all());
                    }
                    if ($driveIds->isNotEmpty()) {
                        $method = $listaIds->isNotEmpty() ? 'orWhere' : 'where';
                        $q->{$method}(function ($inner) use ($driveIds) {
                            $inner->whereIn('google_file_id', $driveIds->all())
                                ->orWhereIn('path', $driveIds->all());
                        });
                    }
                })
                ->get();
        }

        $listaWith = [];
        if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment_user_id')) {
            $listaWith[] = 'revidovanjeCommentUser:id,name';
        }
        if (Schema::hasColumn('lista_ponudas', 'odustali_user_id')) {
            $listaWith[] = 'odustaliUser:id,name';
        }
        $listas = $listaIds->isEmpty()
            ? collect()
            : ListaPonuda::query()->with($listaWith)->whereIn('id', $listaIds->all())->get()->keyBy('id');

        $hasRev = Schema::hasColumn('lista_ponudas', 'revidovanje_comment');
        $hasOdustali = Schema::hasColumn('lista_ponudas', 'odustali_komentar');
        $hasOdbijena = Schema::hasColumn('lista_ponudas', 'razlog_odbijanja');

        $out = [];
        foreach ($bids as $bid) {
            $comments = [];
            $lista = $bid->lista_ponuda_id ? $listas->get((int) $bid->lista_ponuda_id) : null;
            if ($lista && $hasRev && filled($lista->revidovanje_comment)) {
                $author = Schema::hasColumn('lista_ponudas', 'revidovanje_comment_user_id')
                    ? $lista->revidovanjeCommentUser
                    : null;
                $comments[] = $this->teamCommentRow($author, 'Revizija', 'bg-warning text-dark', (string) $lista->revidovanje_comment);
            }
            if ($lista && $hasOdustali && filled($lista->odustali_komentar)) {
                $author = Schema::hasColumn('lista_ponudas', 'odustali_user_id')
                    ? $lista->odustaliUser
                    : null;
                $comments[] = $this->teamCommentRow($author, 'Odustali', 'bg-danger', (string) $lista->odustali_komentar);
            }
            if ($lista && $hasOdbijena && filled($lista->razlog_odbijanja)) {
                $comments[] = $this->teamCommentRow(null, 'Odbijena', 'bg-danger', (string) $lista->razlog_odbijanja);
            }

            $drive = trim((string) $bid->drive_file_id);
            $fileDocs = $docs->filter(function ($doc) use ($drive) {
                return $drive !== '' && (
                    trim((string) $doc->google_file_id) === $drive
                    || trim((string) $doc->path) === $drive
                );
            })->values();
            $useDocs = $fileDocs->isNotEmpty()
                ? $fileDocs
                : $docs->filter(fn ($doc) => $bid->lista_ponuda_id && (int) $doc->lista_ponuda_id === (int) $bid->lista_ponuda_id)->values();

            foreach ($useDocs as $doc) {
                foreach ($doc->pregledi as $pregled) {
                    if (! filled($pregled->napomena)) {
                        continue;
                    }
                    $comments[] = $this->teamCommentRow(
                        $pregled->user,
                        $pregled->statusLabel(),
                        $pregled->statusBadgeClass(),
                        (string) $pregled->napomena
                    );
                }
            }

            $out[(int) $bid->id] = $comments;
        }

        return $out;
    }

    /**
     * @return array{who: string, user: string, status: string, badge: string, text: string}
     */
    private function teamCommentRow(?\App\Models\User $user, string $status, string $badge, string $text): array
    {
        return [
            'who' => $user
                ? (PonudaOdobravanjeAccess::isDirector($user) ? 'Direktor' : 'Tenderski tim')
                : '',
            'user' => (string) ($user?->name ?: ''),
            'status' => $status,
            'badge' => $badge,
            'text' => $text,
        ];
    }

    /**
     * Komentari poslednje završene AI analize dokumentacije, po ponudi i za ceo projekat.
     *
     * @param  list<string>  $predmerFileNames
     * @return array{analiza_id: ?int, status: string, project: list<array<string, mixed>>, by_bid: array<int, list<array<string, mixed>>>, by_file: array<string, list<array<string, mixed>>>, analyzed_files: array<string, true>}
     */
    private function aiDocumentationComments(OfferComparison $comparison, array $predmerFileNames = []): array
    {
        $empty = ['analiza_id' => null, 'status' => 'missing', 'project' => [], 'by_bid' => [], 'by_file' => [], 'analyzed_files' => []];
        if (! $comparison->tender_id || ! Schema::hasTable('tender_dokumentacija_analizas')) {
            return $empty;
        }

        $latestAny = TenderDokumentacijaAnaliza::query()
            ->where('tender_id', $comparison->tender_id)
            ->latest('id')
            ->first();
        $analiza = TenderDokumentacijaAnaliza::query()
            ->where('tender_id', $comparison->tender_id)
            ->where('status', TenderDokumentacijaAnaliza::STATUS_DONE)
            ->with('findings')
            ->latest('id')
            ->first();
        if (! $analiza) {
            $status = 'missing';
            if ($latestAny && in_array($latestAny->status, [
                TenderDokumentacijaAnaliza::STATUS_QUEUED,
                TenderDokumentacijaAnaliza::STATUS_PROCESSING,
            ], true)) {
                $status = 'processing';
            } elseif ($latestAny && $latestAny->status === TenderDokumentacijaAnaliza::STATUS_ERROR) {
                $status = 'error';
            }
            $empty['status'] = $status;

            return $empty;
        }

        $byGroup = [];
        foreach ($analiza->findings as $finding) {
            $group = (string) ($finding->work_group ?: 'ostalo');
            $byGroup[$group][] = [
                'severity' => (string) $finding->severity,
                'title' => (string) $finding->title,
                'reason' => (string) ($finding->reason ?? ''),
                'suggestion' => (string) ($finding->suggestion ?? ''),
                'work_group' => $group,
            ];
        }

        $groupByFile = [];
        foreach ($analiza->selected_sources ?? [] as $src) {
            if (! is_array($src)) {
                continue;
            }
            $name = basename((string) ($src['name'] ?? $src['path'] ?? ''));
            $group = trim((string) ($src['work_group'] ?? ''));
            if ($name !== '' && $group !== '') {
                $groupByFile[$this->normalizeDocName($name)] = $group;
            }
        }

        $mapper = app(TenderWorkGroupMapper::class);
        $byBid = [];
        foreach ($comparison->bids as $bid) {
            $fileName = (string) ($bid->file_name ?: '');
            $group = $groupByFile[$this->normalizeDocName($fileName)] ?? null;
            if ($group === null) {
                $lista = $bid->listaPonuda;
                $grupaBits = [];
                if ($lista) {
                    $grupaBits[] = (string) ($lista->grupaRadova?->sifra ?? '');
                    $grupaBits[] = (string) ($lista->grupaRadova?->naziv ?? '');
                    foreach ($lista->grupeRadova ?? [] as $g) {
                        $grupaBits[] = (string) ($g->sifra ?? '');
                        $grupaBits[] = (string) ($g->naziv ?? '');
                    }
                }
                $resolved = $mapper->resolve(trim($fileName.' '.implode(' ', $grupaBits)));
                $group = $resolved['code'] ?? null;
            }
            if ($group === null || $group === 'projekat') {
                $byBid[(int) $bid->id] = [];
                continue;
            }
            $byBid[(int) $bid->id] = $byGroup[$group]
                ?? $byGroup[strtolower($group)]
                ?? $byGroup[strtoupper($group)]
                ?? [];
        }

        $analyzedFiles = [];
        foreach (array_keys($groupByFile) as $normName) {
            $analyzedFiles[$normName] = true;
        }

        $byFile = [];
        foreach ($predmerFileNames as $original) {
            $norm = $this->normalizeDocName((string) $original);
            if ($norm === '' || ! isset($analyzedFiles[$norm])) {
                continue;
            }
            $group = $groupByFile[$norm] ?? null;
            if ($group === null || $group === 'projekat') {
                $byFile[$norm] = [];
                continue;
            }
            $byFile[$norm] = $byGroup[$group]
                ?? $byGroup[strtolower($group)]
                ?? $byGroup[strtoupper($group)]
                ?? [];
        }

        return [
            'analiza_id' => (int) $analiza->id,
            'status' => 'done',
            'project' => $byGroup['projekat'] ?? [],
            'by_bid' => $byBid,
            'by_file' => $byFile,
            'analyzed_files' => $analyzedFiles,
        ];
    }

    private function normalizeDocName(string $name): string
    {
        $base = basename(trim($name));
        $base = preg_replace('/\.[^.]+$/', '', $base) ?? $base;

        return mb_strtolower($base);
    }

    private function listaDocsNotYetInComparison(OfferComparison $comparison)
    {
        $docs = $this->collectListaDocuments(
            $comparison->tender_id ? (int) $comparison->tender_id : null,
            $comparison->project_id ? (int) $comparison->project_id : null,
            null,
            false
        );
        $usedDrive = $comparison->bids
            ->pluck('drive_file_id')
            ->map(fn ($id) => trim((string) $id))
            ->filter()
            ->flip()
            ->all();

        // Samo po Drive fajlu — novi dokument na istoj stavci liste upita i dalje ulazi u izbor.
        return $docs->reject(function ($d) use ($usedDrive) {
            $fid = trim((string) ($d['drive_file_id'] ?? ''));

            return $fid !== '' && isset($usedDrive[$fid]);
        })->values();
    }

    private function ensureTables(): void
    {
        if (! Schema::hasTable('offer_comparisons')) {
            abort(503, 'Tabela offer_comparisons nije kreirana — pokreni migracije (php artisan migrate).');
        }
    }

    private function ensureBidTipColumns(): void
    {
        if (! Schema::hasColumn('offer_comparison_bids', 'tip_angazovanja')
            || ! Schema::hasColumn('offer_comparison_bids', 'meta')) {
            abort(503, 'Kolone tip_angazovanja/meta nisu kreirane — pokreni migracije (php artisan migrate).');
        }
    }

    private function ensureDraftTable(): void
    {
        if (! Schema::hasTable('offer_comparison_izlazna_drafts')) {
            abort(503, 'Tabela offer_comparison_izlazna_drafts nije kreirana — pokreni migracije.');
        }
    }

    private function ensureSheetStatusTable(): void
    {
        if (! Schema::hasTable('offer_comparison_sheet_statuses')) {
            abort(503, 'Tabela offer_comparison_sheet_statuses nije kreirana — pokreni migracije.');
        }
    }

    private function ensureSheetsColumn(): void
    {
        if (! Schema::hasColumn('offer_comparison_bids', 'selected_sheets')) {
            abort(503, 'Kolona selected_sheets nije kreirana — pokreni migracije.');
        }
    }

    /**
     * @param  mixed  $raw
     * @return list<string>|null
     */
    private function normalizeSheetList($raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }
        $sheets = array_values(array_unique(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            $raw
        ), static fn ($s) => $s !== '')));

        return $sheets === [] ? null : $sheets;
    }

    /**
     * @param  mixed  $rows
     * @param  list<string>  $selectedSheets
     * @return array<string, string>
     */
    private function normalizeBidSheetPairs($rows, array $selectedSheets): array
    {
        if (! is_array($rows)) {
            return [];
        }
        $pairs = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sheet = trim((string) ($row['sheet'] ?? ''));
            $predmer = trim((string) ($row['predmer'] ?? ''));
            if ($sheet === '' || $predmer === '' || mb_strlen($sheet) > 191 || mb_strlen($predmer) > 191) {
                continue;
            }
            if (! in_array($sheet, $selectedSheets, true)) {
                continue;
            }
            $pairs[$sheet] = $predmer;
        }

        return $pairs;
    }

    private function storePredmerIzmenaNote(Request $request, OfferComparison $comparison)
    {
        $this->authorizeTechnicalOnlyComparison($request, $comparison);
        abort_if($comparison->izlaznaPublished(), 403, 'Objavljena izlazna ponuda se ne menja.');

        $data = $request->validate([
            'match_key' => 'required|string|max:191',
            'cell_key' => ['required', 'string', 'regex:/^(g:\d{1,4}|p:[a-z]{2,12})$/'],
            'text' => 'nullable|string|max:2000',
        ]);

        $matchKey = trim($data['match_key']);
        $cellKey = $data['cell_key'];
        $text = trim((string) ($data['text'] ?? ''));
        if (preg_match('/^line:(\d+)$/', $matchKey, $lineKeyMatch)) {
            $line = $comparison->lines()->whereKey((int) ($lineKeyMatch[1] ?? 0))->first();
            if ($line) {
                $matchKey = (string) $line->match_key;
            }
        } else {
            $line = $comparison->lines()->where('match_key', $matchKey)->first();
        }
        abort_unless($line, 422, 'Pozicija nije deo ovog poređenja.');
        abort_unless(
            $this->documentationUserMayNoteCell($comparison, $line, $cellKey),
            403,
            'Izmena je dozvoljena samo na predmeru, bez kolona cene.'
        );

        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $notes = is_array($meta['cell_notes'] ?? null) ? $meta['cell_notes'] : [];
        $rowNotes = is_array($notes[$matchKey] ?? null) ? $notes[$matchKey] : [];
        $existingNote = is_array($rowNotes[$cellKey] ?? null) ? $rowNotes[$cellKey] : null;
        $savedNote = CellNoteHistory::apply(
            $existingNote,
            $text,
            (int) Auth::id(),
            (string) (Auth::user()?->name ?: 'Korisnik'),
            now()->format('d.m.Y H:i')
        );
        if ($savedNote === null) {
            unset($rowNotes[$cellKey]);
        } else {
            $rowNotes[$cellKey] = $savedNote;
        }
        if ($rowNotes === []) {
            unset($notes[$matchKey]);
        } else {
            $notes[$matchKey] = $rowNotes;
        }
        $meta['cell_notes'] = $notes;
        $comparison->update(['meta' => $meta]);
        $this->logPrep($comparison, $text === '' ? 'celija_obrisana' : 'celija_izmena', $text, [
            'file' => $line->source_file,
            'sheet' => $line->source_sheet,
            'sifra' => $line->sifra,
            'mesto' => $this->cellPlaceLabel($cellKey),
            'predmer_only' => true,
        ]);

        $saved = $rowNotes[$cellKey] ?? null;

        return response()->json([
            'text' => is_array($saved) ? (string) ($saved['text'] ?? '') : '',
            'name' => is_array($saved) ? (string) ($saved['name'] ?? '') : '',
            'at' => is_array($saved) ? (string) ($saved['at'] ?? '') : '',
            'has_history' => CellNoteHistory::entries(is_array($saved) ? $saved : null) !== [],
            'formula_cells' => [],
            'calc_phases' => ['predmer' => false, 'excel_formulas' => false],
            'formula_pending' => false,
            'keep_original' => true,
        ]);
    }

    private function documentationUserMayNoteCell(OfferComparison $comparison, OfferComparisonLine $line, string $cellKey): bool
    {
        if (! preg_match('/^(g:\d+|p:[a-z]{2,12})$/', $cellKey) || in_array($cellKey, ['p:cena', 'p:ukupno'], true)) {
            return false;
        }
        if (! preg_match('/^g:(\d+)$/', $cellKey, $match)) {
            return true;
        }

        $index = (int) $match[1];
        foreach (['cena', 'cena_rad', 'cena_materijal', 'ukupno'] as $role) {
            $column = $this->predmerColumnIndex($comparison, $line, $role);
            if ($column !== null && $column === $index) {
                return false;
            }
        }
        $grid = $this->excelGridForLine($comparison, $line);
        $headers = is_array($grid) && is_array($grid['headers'] ?? null) ? array_values($grid['headers']) : [];
        $label = $this->scalarHeaderLabel($headers[$index] ?? '');
        $kind = \App\Support\PredmerHeaderColumns::kind($label);

        return ! in_array($kind, ['cena', 'cena_rad', 'cena_materijal', 'ukupno'], true)
            && ($label === '' || ! $this->headerLooksLikePrice($label));
    }

    private function showTechnicalOnly(Request $request, OfferComparison $comparison)
    {
        $tender = $this->authorizeTechnicalOnlyComparison($request, $comparison);
        $sheetOptions = $this->technicalSheetOptions($comparison);
        $selectedKey = trim((string) $request->query('sheet', ''));
        $selected = null;
        foreach ($sheetOptions as $option) {
            if ($option['key'] === $selectedKey) {
                $selected = $option;
                break;
            }
        }
        $selected ??= $sheetOptions[0] ?? null;
        $grid = $selected
            ? $this->technicalPredmerGrid($comparison, $selected['file'], $selected['sheet'])
            : null;

        return view('offer-comparison.technical-show', [
            'comparison' => $comparison,
            'tender' => $tender,
            'sheetOptions' => $sheetOptions,
            'selectedSheet' => $selected['key'] ?? '',
            'predmerGrid' => $grid,
        ]);
    }

    /**
     * @return list<array{key: string, file: string, sheet: string, label: string}>
     */
    private function technicalSheetOptions(OfferComparison $comparison): array
    {
        $options = [];
        if (Schema::hasTable('offer_comparison_sheet_blobs')) {
            $blobs = OfferComparisonSheetBlob::query()
                ->where('offer_comparison_id', $comparison->id)
                ->orderBy('source_file')
                ->orderBy('source_sheet')
                ->get(['source_file', 'source_sheet']);
            foreach ($blobs as $blob) {
                $file = trim((string) $blob->source_file);
                $sheet = trim((string) $blob->source_sheet);
                if ($file === '' && $sheet === '') {
                    continue;
                }
                $key = OfferComparisonSheetBlob::packKey($file, $sheet);
                $options[$key] = [
                    'key' => $key,
                    'file' => $file,
                    'sheet' => $sheet,
                    'label' => trim(($file !== '' ? $file.' · ' : '').($sheet !== '' ? $sheet : 'Sheet')),
                ];
            }
        }

        if ($options !== []) {
            return array_values($options);
        }

        $rows = $comparison->lines()
            ->reorder()
            ->select('source_file', 'source_sheet')
            ->distinct()
            ->orderBy('source_file')
            ->orderBy('source_sheet')
            ->get();
        foreach ($rows as $row) {
            $file = trim((string) ($row->source_file ?? ''));
            $sheet = trim((string) ($row->source_sheet ?? ''));
            if ($file === '' && $sheet === '') {
                continue;
            }
            $key = OfferComparisonSheetBlob::packKey($file, $sheet);
            $options[$key] = [
                'key' => $key,
                'file' => $file,
                'sheet' => $sheet,
                'label' => trim(($file !== '' ? $file.' · ' : '').($sheet !== '' ? $sheet : 'Sheet')),
            ];
        }

        return array_values($options);
    }

    /**
     * Originalni grid predmera. Kolone cene i ukupno ostaju u rasporedu, ali su prazne.
     *
     * @return array{cols: list<array{w: int}>, rows: list<array{h: int, cells: list<array<string, mixed>>}>}|null
     */
    private function technicalPredmerGrid(OfferComparison $comparison, string $file, string $sheet): ?array
    {
        $payload = [];
        if (Schema::hasTable('offer_comparison_sheet_blobs')) {
            $blob = OfferComparisonSheetBlob::query()
                ->where('offer_comparison_id', $comparison->id)
                ->where('source_file', $file)
                ->where('source_sheet', $sheet)
                ->first();
            $payload = is_array($blob?->payload) ? $blob->payload : [];
        }

        $excelGrid = is_array($payload['excel_grid'] ?? null) ? $payload['excel_grid'] : [];
        $headers = array_values(is_array($excelGrid['headers'] ?? null) ? $excelGrid['headers'] : []);
        $priceIndexes = $this->technicalPriceColumnIndexes($comparison, $file, $sheet, $excelGrid, $headers);
        $headerLabels = [];
        foreach ($headers as $index => $header) {
            $headerLabels[(int) $index] = mb_strtolower($this->scalarHeaderLabel($header));
        }

        $sheetGrid = is_array($payload['sheet_grid'] ?? null) ? $payload['sheet_grid'] : null;
        if (is_array($sheetGrid) && is_array($sheetGrid['rows'] ?? null) && $sheetGrid['rows'] !== []) {
            return $this->blankTechnicalPriceColumns($sheetGrid, $priceIndexes, $headerLabels);
        }

        $fromRows = $this->technicalGridFromStoredRows(
            is_array($payload['grid_rows'] ?? null) ? $payload['grid_rows'] : [],
            $headers,
            $priceIndexes,
            $headerLabels
        );
        if ($fromRows !== null) {
            return $fromRows;
        }

        $lines = $comparison->lines()
            ->reorder()
            ->where('source_file', $file)
            ->where('source_sheet', $sheet)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['redni_broj', 'sifra', 'opis', 'jm', 'predmer_kolicina']);
        if ($lines->isEmpty()) {
            return null;
        }

        $rows = [[
            'h' => 0,
            'cells' => [
                ['t' => 'R.br.'],
                ['t' => 'Šifra'],
                ['t' => 'Opis'],
                ['t' => 'JM'],
                ['t' => 'Količina'],
            ],
        ]];
        foreach ($lines as $line) {
            $rows[] = [
                'h' => 0,
                'cells' => [
                    ['t' => (string) ($line->redni_broj ?? '')],
                    ['t' => (string) ($line->sifra ?? '')],
                    ['t' => (string) ($line->opis ?? '')],
                    ['t' => (string) ($line->jm ?? '')],
                    ['t' => (string) ($line->predmer_kolicina ?? '')],
                ],
            ];
        }

        return [
            'cols' => [['w' => 70], ['w' => 90], ['w' => 360], ['w' => 70], ['w' => 90]],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $excelGrid
     * @param  list<mixed>  $headers
     * @return array<int, true>
     */
    private function technicalPriceColumnIndexes(
        OfferComparison $comparison,
        string $file,
        string $sheet,
        array $excelGrid,
        array $headers
    ): array {
        $indexes = [];
        foreach (['cena_index', 'ukupno_index'] as $key) {
            if (isset($excelGrid[$key]) && $excelGrid[$key] !== '' && $excelGrid[$key] !== null) {
                $indexes[(int) $excelGrid[$key]] = true;
            }
        }

        $saved = is_array($comparison->meta['value_columns'] ?? null) ? $comparison->meta['value_columns'] : [];
        $choice = is_array($saved[$file.'||'.$sheet] ?? null) ? $saved[$file.'||'.$sheet] : [];
        foreach (['cena', 'cena_rad', 'cena_materijal', 'ukupno'] as $field) {
            if (isset($choice[$field]) && $choice[$field] !== '' && $choice[$field] !== null) {
                $indexes[(int) $choice[$field]] = true;
            }
        }
        foreach (is_array($choice['cena_indexes'] ?? null) ? $choice['cena_indexes'] : [] as $index) {
            $indexes[(int) $index] = true;
        }

        foreach ($headers as $index => $header) {
            $label = $this->scalarHeaderLabel($header);
            $kind = \App\Support\PredmerHeaderColumns::kind($label);
            if (in_array($kind, ['cena', 'cena_rad', 'cena_materijal', 'ukupno'], true) || $this->headerLooksLikePrice($label)) {
                $indexes[(int) $index] = true;
            }
        }

        return $indexes;
    }

    /**
     * @param  array<string, mixed>  $sheetGrid
     * @param  array<int, true>  $priceIndexes
     * @param  array<int, string>  $headerLabels
     * @return array{cols: list<array{w: int}>, rows: list<array{h: int, cells: list<array<string, mixed>>}>}
     */
    private function blankTechnicalPriceColumns(array $sheetGrid, array $priceIndexes, array $headerLabels): array
    {
        $rows = [];
        foreach (is_array($sheetGrid['rows'] ?? null) ? $sheetGrid['rows'] : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $cells = [];
            foreach (is_array($row['cells'] ?? null) ? $row['cells'] : [] as $cell) {
                if (! is_array($cell)) {
                    continue;
                }
                unset($cell['formula']);
                $index = isset($cell['i']) ? (int) $cell['i'] : null;
                if ($index !== null && isset($priceIndexes[$index]) && empty($cell['skip'])) {
                    $text = mb_strtolower(trim((string) ($cell['t'] ?? '')));
                    $header = $headerLabels[$index] ?? '';
                    if ($header === '' || $text !== $header) {
                        $cell['t'] = '';
                    }
                }
                $cells[] = $cell;
            }
            $rows[] = [
                'h' => (int) ($row['h'] ?? 0),
                'cells' => $cells,
            ];
        }

        $cols = [];
        foreach (is_array($sheetGrid['cols'] ?? null) ? $sheetGrid['cols'] : [] as $col) {
            $cols[] = ['w' => max(28, (int) (is_array($col) ? ($col['w'] ?? 72) : 72))];
        }

        return ['cols' => $cols, 'rows' => $rows];
    }

    /**
     * @param  array<string, mixed>  $gridRows
     * @param  list<mixed>  $headers
     * @param  array<int, true>  $priceIndexes
     * @param  array<int, string>  $headerLabels
     * @return array{cols: list<array{w: int}>, rows: list<array{h: int, cells: list<array<string, mixed>>}>}|null
     */
    private function technicalGridFromStoredRows(array $gridRows, array $headers, array $priceIndexes, array $headerLabels): ?array
    {
        if ($headers === [] && $gridRows === []) {
            return null;
        }

        $width = count($headers);
        foreach ($gridRows as $row) {
            if (is_array($row) && is_array($row['cells'] ?? null)) {
                $width = max($width, count($row['cells']));
            }
        }
        if ($width < 1) {
            return null;
        }

        $headerCells = [];
        for ($index = 0; $index < $width; $index++) {
            $label = $this->scalarHeaderLabel($headers[$index] ?? '');
            if (isset($priceIndexes[$index])) {
                $label = $headerLabels[$index] ?? $label;
            }
            $headerCells[] = ['i' => $index, 't' => $label];
        }

        $rows = [['h' => 0, 'cells' => $headerCells]];
        foreach ($gridRows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $values = array_values(is_array($row['cells'] ?? null) ? $row['cells'] : []);
            $cells = [];
            for ($index = 0; $index < $width; $index++) {
                $text = $this->scalarHeaderLabel($values[$index] ?? '');
                if (isset($priceIndexes[$index])) {
                    $text = '';
                }
                $cells[] = ['i' => $index, 't' => $text];
            }
            $rows[] = ['h' => (int) ($row['height_px'] ?? 0), 'cells' => $cells];
        }

        return [
            'cols' => array_fill(0, $width, ['w' => 96]),
            'rows' => $rows,
        ];
    }

    private function storeTechnicalLineChange(Request $request, OfferComparison $comparison)
    {
        $this->authorizeTechnicalOnlyComparison($request, $comparison);
        abort(403, 'Predmer je samo za pregled i kopiranje. Komentare ostavljate na dokumentima.');
    }

    private function teamMemberSeesOffers(Request $request, OfferComparison $comparison): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }
        $tender = $comparison->relationLoaded('tender') ? $comparison->tender : $comparison->tender()->first();

        return $tender instanceof Tender
            && TenderTeamAccess::userInTenderTeam($user, $tender);
    }

    private function authorizeTechnicalOnlyComparison(Request $request, OfferComparison $comparison): Tender
    {
        $comparison->loadMissing(['tender.project']);
        $tender = $comparison->tender;

        abort_unless(
            $tender && TenderTeamAccess::canUseTechnicalOfferAnalysis($request->user(), $tender),
            403,
            'Nemate pristup tehničkoj analizi ovog tendera.'
        );

        return $tender;
    }

    private function ensureSelectedBidColumn(): void
    {
        if (! Schema::hasColumn('offer_comparison_lines', 'selected_bid_id')) {
            abort(503, 'Kolona selected_bid_id nije kreirana — pokreni migracije (php artisan migrate).');
        }
    }

    private function assertLineBelongs(OfferComparison $comparison, OfferComparisonLine $line): void
    {
        if ((int) $line->offer_comparison_id !== (int) $comparison->id) {
            abort(404);
        }
    }

    private function excelAsUploadedFile(string $path, string $filename): UploadedFile
    {
        return new UploadedFile(
            $path,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    private function exportFilename(OfferComparison $comparison, string $kind): string
    {
        $base = $comparison->tender?->name
            ?: ($comparison->title ?: ('analiza-'.$comparison->id));
        $safe = preg_replace('/[^\pL\pN\-_.]+/u', '-', (string) $base) ?: 'analiza';
        $safe = trim($safe, '-');

        return $kind.'-'.$safe.'-'.$comparison->id.'.xlsx';
    }
}
