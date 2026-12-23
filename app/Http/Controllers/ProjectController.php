<?php

namespace App\Http\Controllers;

use Google_Client;
use Google\Service\Drive as GoogleServiceDrive;
use App\Models\CommunicationPlan;
use App\Models\Konto;
use App\Models\IfcModel;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\FolderRole;
use App\Models\StructureFolder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\DB;
use Google\Exception;
use Google\Service\Drive\DriveFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Models\ProjectLicnaKarta;
use App\Models\ProjectMesecnoPracenje;
use App\Models\Tender;
use App\Services\Project\MesecnoPracenjeTeamSummaryBuilder;
use App\Services\Project\PodizvodjacKontaktDirectoryService;
use App\Support\FolderConfigAccessResolver;
use App\Support\ProjectFolderCache;
use App\Support\CommunicationMatrixAccess;
use App\Support\PodizvodjacKontaktDirectoryAccess;
use App\Support\ProjectListAccess;
use App\Support\TechnicalDirectorRoles;
use App\Support\TenderSektori;
use App\Support\TenderTeamAccess;
use App\Support\TenderTep0Access;
use App\Support\ProjectLicnaKartaGradjevinskaDozvola;
use App\Support\ProjectLicnaKartaUgovornaDokumentacija;
use App\Support\UserRoleAccess;
use App\Models\KontaktOsoba;
use App\Models\PoslovniPartner;
use App\Models\PlanUgovaranja;
use App\Models\DinamikaIzvodjenja;
use App\Services\Communication\PartnerMailContact;
use App\Services\Partners\PoslovniPartnerActivityLogger;
use App\Models\SituacijaUlazna;
use App\Models\SituacijaIzlazna;
use App\Models\UgovorPodizvodjac;
use App\Models\PlanUgovaranjaFile;
use App\Services\Finance\GanttCashflowPsitService;
use App\Exports\AzuriranjeUgovaranjaAllProjectsExport;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class ProjectController extends Controller
{
    private $googleClients = [];

    private const MESECNO_PRACENJE_ROLES = [
        'Pravnik',
        'Direktor',
        'admin',
        'superadmin',
        ...UserRoleAccess::RESEARCH_DIRECTOR_ROLES,
        'Rukovodilac službe tehnicke pripreme',
        'Rukovodilac radova na gradilištu AG',
        'Rukovodilac radova na gradilistu AG',
    ];

    public static $folders = [
        'Snag liste',
        '000 Administracija',
        '100 Komunikacija',
        '200 Projektovanje',
        '300 Izvođenje',
        '400 Izmene',
        '500 Planiranje',
        '600 BZnR',
        '800 Opšta dokumentacija',
        '700 Izveštavanje',
        '900 Tehnički prijem',
        'Foto dokumentacija',
    ];

    public static $roleFolderMap = [
        'Snag liste' => 'tehnicki',
        '800 Opšta dokumentacija' => 'rukovodilac',
        '800 Opšta dokumentacija' => 'izvrsni',
        '800 Opšta dokumentacija' => 'tehnicki',
        '900 Tehnički prijem' => 'izvrsni',
        '200 Projektovanje' => 'projektant',
        '500 Planiranje' => 'koordinator',
        '300 Izvođenje' => 'tehnicki',
        '300 Izvođenje' => 'rukovodilac',
        '100 Komunikacija' => 'saradnik',
        'Foto dokumentacija' => 'tehnicki',
        '000 Administracija' => 'admin',
        '700 Izveštavanje' => 'koordinator',
        '600 BZnR' => 'rukovodilac',
        '400 Izmene' => 'tehnicki',
    ];

    /**
     * Centralna provera pristupa projektu.
     * Admin/superadmin/Direktor i Istrazivanje i razvoj uvek imaju pristup;
     * Rukovodilac projektnog biroa takodje.
     * Ostali (npr. Referent tehnicke pripreme, PM, itd.) moraju biti u
     * matrici komunikacije (CommunicationPlan) za taj projekat.
     */
    private function canAccessProject(Project $project, $user): bool
    {
        if (!$user) return false;
        if (TechnicalDirectorRoles::seesAllTendersAndProjects($user)) {
            return true;
        }
        $rolesWithFullAccess = array_values(array_unique(array_merge(
            ProjectListAccess::allProjectsRoleNames(),
        )));
        if ($user->hasAnyRole($rolesWithFullAccess)) {
            return true;
        }

        if (CommunicationMatrixAccess::canAccessProjectMatrix($user, $project)) {
            return true;
        }

        return $project->communicationPlan()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                  ->orWhere('email', $user->email);
            })
            ->exists();
    }

    public function ifcPreview(Request $request, Project $project)
    {
        // Viewing is allowed for anyone on the communication matrix for this project, plus admin/superadmin.
        $u = auth()->user();
        $isAdmin = $u && $u->hasAnyRole(['admin', 'superadmin']);
        $onMatrix = $u && $project->communicationPlan()
            ->where(function ($q) use ($u) {
                $q->where('user_id', $u->id)
                  ->orWhere('email', $u->email);
            })
            ->exists();
        abort_unless($isAdmin || $onMatrix, 403);

        // Federated preview: load ALL uploaded models for the project (ARCH/HVAC/EL/Plumbing...) into one scene.
        // Optional: load a single model with ?model={id} (or a subset with ?models=1,2,3).
        // Order: active first, then newest versions.
        $candidates = IfcModel::where('project_id', $project->id)
            ->orderByDesc('is_active')
            ->orderByDesc('version')
            ->get();

        $selectedIds = [];
        $single = $request->query('model');
        $multi = $request->query('models');
        if ($single !== null && $single !== '') {
            $selectedIds = [(int) $single];
        } elseif (is_string($multi) && trim($multi) !== '') {
            $selectedIds = array_values(array_filter(array_map(
                fn ($v) => (int) trim((string) $v),
                preg_split('/\s*,\s*/', $multi, -1, PREG_SPLIT_NO_EMPTY) ?: []
            )));
        } elseif (is_array($multi)) {
            $selectedIds = array_values(array_filter(array_map(fn ($v) => (int) $v, $multi)));
        }

        $models = [];
        foreach ($candidates as $cand) {
            try {
                if (!empty($selectedIds) && !in_array((int) $cand->id, $selectedIds, true)) {
                    continue;
                }
                if (!\Storage::disk($cand->storage_disk)->exists($cand->path)) {
                    continue;
                }
                $ext = strtolower(pathinfo((string) $cand->path, PATHINFO_EXTENSION));
                if ($ext !== 'ifc') {
                    continue;
                }
                $url = \Storage::disk($cand->storage_disk)->url($cand->path);
                // Ensure same-origin fetch in browser: avoid absolute URLs that may include "www." and trigger CORS.
                if (is_string($url) && preg_match('#^https?://#i', $url)) {
                    $parts = parse_url($url);
                    $path = $parts['path'] ?? $url;
                    $query = isset($parts['query']) ? ('?' . $parts['query']) : '';
                    $url = $path . $query;
                }
                $models[] = [
                    'id' => $cand->id,
                    'version' => $cand->version,
                    'original_name' => $cand->original_name,
                    'is_active' => (bool) $cand->is_active,
                    'ext' => $ext,
                    'url' => $url,
                ];
            } catch (\Throwable $e) {
                // ignore and try next
            }
        }

        if (count($models) === 0) {
            // Fallback to legacy path: storage/ifc/{project_id}.ifc
            $ifcFileName = $project->id . ".ifc";
            return view('3Dmodel.ifcPreview', compact('ifcFileName'));
        }

        $ifcUrls = array_values(array_map(fn ($m) => $m['url'], $models));
        return view('3Dmodel.ifcPreview', [
            'ifcUrls' => $ifcUrls,
            'ifcModels' => $models,
        ]);
    }

    private function getGoogleClient(Project $project)
    {
        $key = $project->id;

        if (!isset($this->googleClients[$key])) {
            $client = new Google_Client();
            $client->setClientId($project->google_client_id);
            $client->setClientSecret($project->google_client_secret);
            $client->fetchAccessTokenWithRefreshToken($project->google_refresh_token);

            $this->googleClients[$key] = $client;
        }

        return $this->googleClients[$key];
    }
    public function communicationPlan(Project $project)
    {
        abort_unless(
            $this->canAccessProject($project, auth()->user())
                || PodizvodjacKontaktDirectoryAccess::isAgSiteLead(auth()->user()),
            403,
            'Nemate pristup matrici komunikacije za ovaj projekat.'
        );

        $positions = DB::table('position_on_projects')->get();
        $roles = Role::all();
        $communicationPlan = CommunicationPlan::where('project_id', $project->id)
            ->orderBy('inactive')
            ->orderBy('company_name')
            ->orderBy('name')
            ->get();

        return view('projects.communication.plan', compact('project', 'positions', 'roles', 'communicationPlan'));
    }

    public function podizvodjacKontakti(Project $project, PodizvodjacKontaktDirectoryService $directory)
    {
        abort_unless(
            $this->canAccessProject($project, auth()->user())
                || PodizvodjacKontaktDirectoryAccess::canView(auth()->user(), $project),
            403,
            'Nemate pristup imeniku kontakata podizvođača za ovaj projekat.'
        );

        return view('projects.communication.podizvodjac-kontakti', [
            'project' => $project,
            'partners' => $directory->forProject($project),
            'canManageContacts' => PodizvodjacKontaktDirectoryAccess::canManage(auth()->user()),
            'canAddContacts' => PodizvodjacKontaktDirectoryAccess::canAdd(auth()->user(), $project),
        ]);
    }

    public function storePodizvodjacKontakt(
        Request $request,
        Project $project,
        PoslovniPartner $partner,
        PodizvodjacKontaktDirectoryService $directory
    ) {
        $this->authorizePodizvodjacKontaktWrite($project, $partner, $directory, false);

        $kontakt = $partner->kontakti()->create($this->validatedPodizvodjacKontakt($request));
        app(PoslovniPartnerActivityLogger::class)->logKontaktCreated($partner, $kontakt);
        $directory->attach($project, $partner, [(int) $kontakt->id]);

        return redirect()
            ->route('projects.podizvodjac-kontakti', $project)
            ->with('success', 'Kontakt osoba je dodata.');
    }

    public function updatePodizvodjacKontakt(
        Request $request,
        Project $project,
        PoslovniPartner $partner,
        KontaktOsoba $kontakt,
        PodizvodjacKontaktDirectoryService $directory
    ) {
        $this->authorizePodizvodjacKontaktWrite($project, $partner, $directory, true);

        $logger = app(PoslovniPartnerActivityLogger::class);
        $before = $logger->kontaktSnapshot($kontakt);
        $kontakt->update($this->validatedPodizvodjacKontakt($request));
        $kontakt->refresh();
        app(PartnerMailContact::class)->refreshFromKontakt($kontakt);
        $logger->logKontaktUpdated($partner, $kontakt, $before, $logger->kontaktSnapshot($kontakt));

        return redirect()
            ->route('projects.podizvodjac-kontakti', $project)
            ->with('success', 'Kontakt osoba je ažurirana.');
    }

    public function searchPodizvodjacFirme(
        Request $request,
        Project $project,
        PodizvodjacKontaktDirectoryService $directory
    ) {
        $this->authorizePodizvodjacImenik($project);

        return response()->json([
            'firme' => $directory->searchFirms((string) $request->query('q', '')),
        ]);
    }

    public function attachPodizvodjacImenik(
        Request $request,
        Project $project,
        PodizvodjacKontaktDirectoryService $directory
    ) {
        $this->authorizePodizvodjacImenik($project);
        abort_unless(
            Schema::hasTable('project_podizvodjac_imenici'),
            503,
            'Imenik još nije uključen. Na serveru pokrenite migraciju.'
        );

        if (trim((string) $request->input('ime', '')) !== '') {
            $this->validatedPodizvodjacKontakt($request);
        }

        $mode = (string) $request->input('mode', 'postojeca');
        if ($mode === 'nova') {
            $partner = $this->resolveNewPodizvodjacFirma($request, $project);
            $reused = (bool) $partner->getAttribute('imenik_postojeca');
        } else {
            $data = $request->validate([
                'partner_id' => 'required|integer|exists:poslovni_partners,id',
            ]);
            $partner = PoslovniPartner::query()->findOrFail((int) $data['partner_id']);
            abort_if($partner->tip === PoslovniPartner::TIP_OSTALO, 422, 'Ta firma nije u imeniku partnera.');
            $reused = false;
        }

        $picked = collect($request->input('kontakt_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();
        $owned = $partner->kontakti()->whereIn('id', $picked)->pluck('id')->map(fn ($id) => (int) $id);
        $ids = $owned->all();

        if (trim((string) $request->input('ime', '')) !== '') {
            $kontakt = $partner->kontakti()->create($this->validatedPodizvodjacKontakt($request));
            app(PoslovniPartnerActivityLogger::class)->logKontaktCreated($partner, $kontakt);
            $ids[] = (int) $kontakt->id;
        }

        $directory->attach($project, $partner, $ids);

        $message = $ids === []
            ? 'Firma je dodata na imenik projekta.'
            : 'Kontakti su dodati na imenik projekta.';
        if ($reused) {
            $message = 'Firma sa tim '.\App\Models\PoslovniPartner::poreznaOznaka($project->drzava).'-om ili nazivom već postoji. '.$message;
        }

        return redirect()
            ->route('projects.podizvodjac-kontakti', $project)
            ->with('success', $message);
    }

    private function authorizePodizvodjacImenik(Project $project): void
    {
        abort_unless(
            $this->canAccessProject($project, auth()->user())
                || PodizvodjacKontaktDirectoryAccess::canView(auth()->user(), $project),
            403,
            'Nemate pristup imeniku kontakata podizvođača za ovaj projekat.'
        );
        abort_unless(
            PodizvodjacKontaktDirectoryAccess::canAdd(auth()->user(), $project),
            403,
            'Nemate pravo da unosite kontakte podizvođača.'
        );
    }

    private function resolveNewPodizvodjacFirma(Request $request, Project $project): PoslovniPartner
    {
        $data = $request->validate([
            'naziv' => 'required|string|max:255',
            'pib' => 'required|string|max:255',
            'email_firme' => 'nullable|email|max:255',
        ]);
        $naziv = trim((string) $data['naziv']);
        $pib = trim((string) $data['pib']);
        $existing = PoslovniPartner::findByPorezniBroj($pib, $project->drzava);
        if (! $existing) {
            $drzavaKey = PoslovniPartner::drzavaKey($project->drzava);
            $existing = PoslovniPartner::query()->where('naziv', $naziv)->get()->first(
                fn (PoslovniPartner $partner): bool => PoslovniPartner::drzavaKey($partner->drzava) === $drzavaKey
            );
        }
        if ($existing) {
            $existing->setAttribute('imenik_postojeca', true);

            return $existing;
        }

        $partner = PoslovniPartner::query()->create([
            'naziv' => $naziv,
            'pib' => $pib,
            'drzava' => filled($project->drzava) ? $project->drzava : null,
            'email' => $data['email_firme'] ?? null,
            'tip' => PoslovniPartner::TIP_PODIZVODJAC,
            'user_id' => auth()->id(),
        ]);
        app(PoslovniPartnerActivityLogger::class)->logCreated($partner);

        return $partner;
    }

    private function authorizePodizvodjacKontaktWrite(
        Project $project,
        PoslovniPartner $partner,
        PodizvodjacKontaktDirectoryService $directory,
        bool $edit
    ): void {
        abort_unless(
            $this->canAccessProject($project, auth()->user())
                || PodizvodjacKontaktDirectoryAccess::canView(auth()->user(), $project),
            403,
            'Nemate pristup imeniku kontakata podizvođača za ovaj projekat.'
        );
        $allowed = $edit
            ? PodizvodjacKontaktDirectoryAccess::canManage(auth()->user())
            : PodizvodjacKontaktDirectoryAccess::canAdd(auth()->user(), $project);
        abort_unless($allowed, 403, 'Nemate pravo da unosite kontakte podizvođača.');
        abort_unless($directory->partnerBelongsToProject($project, (int) $partner->id), 404);
    }

    /**
     * @return array{ime: string, prezime: null, email: ?string, telefon: ?string, pozicija: ?string, inactive: bool}
     */
    private function validatedPodizvodjacKontakt(Request $request): array
    {
        $data = $request->validate([
            'ime' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'telefon' => 'nullable|string|max:50',
            'pozicija' => 'nullable|string|max:255',
            'inactive' => 'nullable|boolean',
        ]);

        return [
            'ime' => trim((string) ($data['ime'] ?? '')),
            'prezime' => null,
            'email' => $data['email'] ?? null,
            'telefon' => $data['telefon'] ?? null,
            'pozicija' => $data['pozicija'] ?? null,
            'inactive' => $request->boolean('inactive'),
        ];
    }

    public function finansije()
    {
        $projects = Project::all();
        $konto = Konto::all()
            ->groupBy('projekat')
            ->map(function ($group) {
                return $group->sum('saldo');
            });
        // dd($konto);
        return view('projects.finansijskiPresek', compact('projects'));
    }
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $projects = $this->buildProjectsIndexQuery($request, false)
            ->orderBy('name')
            ->get();

        $activeProjects = $projects
            ->filter(fn ($p) => ! $this->isProjectStatusZavrsen($p->status))
            ->values();
        $completedProjects = $projects
            ->filter(fn ($p) => $this->isProjectStatusZavrsen($p->status))
            ->values();

        $activeTab = $request->query('tab') === 'zavrseni' ? 'zavrseni' : 'aktivni';

        return view('projects.index', compact('activeProjects', 'completedProjects', 'activeTab'));
    }

    /**
     * Terminologija UI: Aktivan / Zavrsen.
     * Poređenje je case-insensitive (u bazi često stoji "Zavrsen" / "Aktivan").
     */
    private function isProjectStatusZavrsen(?string $status): bool
    {
        $s = mb_strtolower(trim((string) $status), 'UTF-8');
        if ($s === '') {
            return false;
        }

        $s = strtr($s, [
            'š' => 's', 'Š' => 's',
            'ć' => 'c', 'Ć' => 'c',
            'č' => 'c', 'Č' => 'c',
            'ž' => 'z', 'Ž' => 'z',
            'đ' => 'dj', 'Đ' => 'dj',
        ]);

        return in_array($s, ['zavrsen', 'zavrseno'], true);
    }

    private function normalizeProjectStatusForStorage(?string $status): string
    {
        return $this->isProjectStatusZavrsen($status) ? 'zavrsen' : 'aktivan';
    }

    public function exportAzuriranjeUgovaranjaAll(Request $request)
    {
        $user = auth()->user();
        if (! $user || ! $user->hasAnyRole(['Pravnik', 'admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Izvrsni direktor'])) {
            abort(403);
        }

        $includeFinancials = true;
        $exportRequest = clone $request;
        $exportRequest->merge(['status' => 'aktivan']);
        $projects = $this->buildProjectsIndexQuery($exportRequest)->orderBy('name')->get();

        $projectRows = [];
        $projectFinancialVisibility = [];

        foreach ($projects as $project) {
            $rows = $this->buildAzuriranjeUgovaranjaRowsForProject((int) $project->id, $includeFinancials);
            if (empty($rows)) {
                continue;
            }

            $projectRows[(int) $project->id] = $rows;
            $projectFinancialVisibility[(int) $project->id] = $includeFinancials;
        }

        $filename = 'azuriranje_ugovaranja_svi_projekti_' . date('Ymd_His') . '.xlsx';

        return Excel::download(
            new AzuriranjeUgovaranjaAllProjectsExport($projectRows, $projectFinancialVisibility),
            $filename
        );
    }

    private function buildProjectsIndexQuery(Request $request, bool $applyStatusFilter = true)
    {
        $user = auth()->user();

        $query = Project::query()->with('communicationPlan');

        if ($request->filled('projectId')) {
            $query->where('id', $request->projectId);
        }

        if (ProjectListAccess::mustFilterByCommunicationMatrix($user)) {
            $managedSector = CommunicationMatrixAccess::managedSector($user);
            $query->where(function ($q) use ($user, $managedSector) {
                $q->whereHas('communicationPlan', function ($cp) use ($user) {
                    $cp->where('user_id', $user->id)
                        ->orWhere('email', $user->email);
                });
                if ($managedSector !== null) {
                    $q->orWhereHas('tender', function ($tq) use ($managedSector) {
                        TenderSektori::scopeTenderMatchesUserSektor($tq, $managedSector);
                    });
                }
            });
        }

        if ($applyStatusFilter && $request->filled('status')) {
            $wanted = $this->normalizeProjectStatusForStorage($request->status);
            if ($wanted === 'zavrsen') {
                $query->where(function ($q) {
                    $q->whereRaw('LOWER(TRIM(status)) IN (?, ?)', ['zavrsen', 'zavrseno'])
                        ->orWhereRaw('LOWER(TRIM(status)) IN (?, ?)', ['završen', 'završeno']);
                });
            } else {
                $query->where(function ($q) {
                    $q->whereNull('status')
                        ->orWhere('status', '')
                        ->orWhereRaw('LOWER(TRIM(status)) NOT IN (?, ?, ?, ?)', [
                            'zavrsen', 'zavrseno', 'završen', 'završeno',
                        ]);
                });
            }
        }

        return $query;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function buildAzuriranjeUgovaranjaRowsForProject(int $projectId, bool $includeFinancials): array
    {
        $planIds = PlanUgovaranja::where('project_id', $projectId)->pluck('id')->all();

        $ugovori = UgovorPodizvodjac::whereIn('plan_ugovaranja_id', $planIds)
            ->with([
                'partner',
                'aneksi',
                'planUgovaranja.grupaRadova',
                'planUgovaranja.vrstaRadova',
                'planUgovaranja.pozicijaRadova',
                'planUgovaranja.poslovniPartner',
            ])
            ->orderByDesc('created_at')
            ->get();

        $nalogIds = \App\Models\Nalog::query()
            ->where(function ($q) use ($projectId) {
                $q->where('projekat', $projectId)
                    ->orWhere('project_id', $projectId);
            })
            ->pluck('id');
        $troskoviGradilista = (float) \App\Models\RacunNaloga::query()
            ->whereIn('nalog_id', $nalogIds)
            ->sum('iznos');

        $rows = [];
        foreach ($ugovori as $ugovor) {
            $context = $this->buildAzuriranjeUgovaranjaContext($ugovor, $troskoviGradilista);
            $rows[] = $this->buildAzuriranjeUgovaranjaRow(
                'Ugovor',
                $context,
                $this->resolveUgovorDocumentName($ugovor),
                $this->formatAzuriranjeUgovaranjaDate($ugovor->created_at),
                $includeFinancials
            );

            foreach ($ugovor->aneksi ?? [] as $aneks) {
                $rows[] = $this->buildAzuriranjeUgovaranjaRow(
                    'Aneks',
                    $context,
                    (string) ($aneks->original_name ?? 'Aneks'),
                    $this->formatAzuriranjeUgovaranjaDate($aneks->created_at),
                    $includeFinancials
                );
            }
        }

        return $rows;
    }

    /**
     * @return array{kategorija: string, partner: string, uslovi: string, napomene: string, prilozi: string, sredstva_obezbedjenja: string, troskovi_gradilista: float, vrednost: float, valuta: string}
     */
    private function buildAzuriranjeUgovaranjaContext(UgovorPodizvodjac $ugovor, float $troskoviGradilista): array
    {
        $plan = $ugovor->planUgovaranja;

        $grupa = trim((string) (optional($plan?->grupaRadova)->sifra ?? '') . ' ' . (string) (optional($plan?->grupaRadova)->naziv ?? ''));
        $vrsta = trim((string) (optional($plan?->vrstaRadova)->sifra ?? '') . ' ' . (string) (optional($plan?->vrstaRadova)->naziv ?? ''));
        $pozicija = trim((string) (optional($plan?->pozicijaRadova)->sifra ?? '') . ' ' . (string) (optional($plan?->pozicijaRadova)->naziv ?? ''));
        $kategorija = implode(' / ', array_filter([$grupa, $vrsta, $pozicija]));
        if ($kategorija === '') {
            $kategorija = (string) ($plan?->opis ?? '');
        }

        $partner = trim((string) (
            optional($ugovor->partner)->naziv
            ?? optional($plan?->poslovniPartner)->naziv
            ?? ($plan?->kooperant ?? '')
        ));

        $prilozi = [];
        if ((bool) $ugovor->bznr) {
            $prilozi[] = 'BZnR';
        }
        if ((bool) $ugovor->otpad) {
            $prilozi[] = 'Otpad';
        }

        $sredstvaObezbedjenja = [];
        if ((bool) $ugovor->bankarska_garancija) {
            $sredstvaObezbedjenja[] = 'Bankarska garancija';
        }
        if ((bool) $ugovor->menica) {
            $sredstvaObezbedjenja[] = 'Menica';
        }
        if ((bool) $ugovor->dobro_izvrsenje_posla) {
            $sredstvaObezbedjenja[] = 'Dobro izvršenje posla';
        }
        if ((bool) $ugovor->garancija_garantni_rok) {
            $sredstvaObezbedjenja[] = 'Garancija garantni rok';
        }
        if ((bool) $ugovor->depozit) {
            $sredstvaObezbedjenja[] = 'Depozit';
        }
        $garProc = $ugovor->garancijaProcenat();
        if ($garProc > 0 && !empty($sredstvaObezbedjenja)) {
            $last = array_pop($sredstvaObezbedjenja);
            $sredstvaObezbedjenja[] = $last . ' ' . rtrim(rtrim(number_format($garProc, 2, '.', ''), '0'), '.') . '%';
        }

        $usloviPlacanja = $ugovor->avansPrikaz();

        return [
            'kategorija' => $kategorija,
            'partner' => $partner,
            'uslovi' => $usloviPlacanja,
            'napomene' => (string) ($ugovor->napomene ?? ''),
            'prilozi' => implode(', ', $prilozi),
            'sredstva_obezbedjenja' => implode(', ', $sredstvaObezbedjenja),
            'troskovi_gradilista' => $troskoviGradilista,
            'vrednost' => (float) ($ugovor->vrednost ?? 0),
            'valuta' => (string) ($ugovor->valuta ?? ''),
        ];
    }

    /**
     * @param array{kategorija: string, partner: string, uslovi: string, napomene: string, prilozi: string, sredstva_obezbedjenja: string, troskovi_gradilista: float, vrednost: float, valuta: string} $context
     * @return array<int, mixed>
     */
    private function buildAzuriranjeUgovaranjaRow(
        string $tip,
        array $context,
        string $documentName,
        string $documentDate,
        bool $includeFinancials
    ): array {
        $row = [
            $tip,
            $context['kategorija'],
            $context['partner'],
            $documentName,
            $documentDate,
            $context['uslovi'],
            $context['napomene'],
            $context['prilozi'],
            $context['sredstva_obezbedjenja'],
        ];

        if ($includeFinancials) {
            $row[] = $context['troskovi_gradilista'] > 0 ? $context['troskovi_gradilista'] : '';
            $row[] = $context['vrednost'] > 0 ? $context['vrednost'] : '';
            $row[] = $context['valuta'];
        }

        return $row;
    }

    private function resolveUgovorDocumentName(UgovorPodizvodjac $ugovor): string
    {
        if (!empty($ugovor->google_file_id)) {
            $planFile = PlanUgovaranjaFile::where('plan_ugovaranja_id', $ugovor->plan_ugovaranja_id)
                ->where('type', 'ugovor')
                ->when($ugovor->created_at, function ($q) use ($ugovor) {
                    $q->where('created_at', '<=', $ugovor->created_at);
                })
                ->orderByDesc('created_at')
                ->first();

            if ($planFile && !empty($planFile->filename)) {
                return basename((string) $planFile->filename);
            }

            return 'Ugovor (Drive)';
        }

        $planFile = PlanUgovaranjaFile::where('plan_ugovaranja_id', $ugovor->plan_ugovaranja_id)
            ->where('type', 'ugovor')
            ->orderByDesc('created_at')
            ->first();

        if ($planFile && !empty($planFile->filename)) {
            return basename((string) $planFile->filename);
        }

        return 'Ugovor';
    }

    private function formatAzuriranjeUgovaranjaDate(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        try {
            return \Illuminate\Support\Carbon::parse($value)->format('d.m.Y');
        } catch (\Throwable $e) {
            return '';
        }
    }


    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('projects.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        // dd($request);
        $u = auth()->user();
        $canCreateProjectRoles = [
            'admin',
            'superadmin',
            'Direktor',
            'direktor',
            'Izvršni direktor',
            'Izvrsni direktor',
            'Tehnicki direktor',
            'Tehnički direktor',
            'Operativni',
            'Rukovodilac projektnog biroa',
            'Rukovodilac sektora projektovanja',
            'Rukovodilac službe tehnicke pripreme',
        ];
        $canCreateViaTenderTeam = false;
        if ($request->filled('tender_id')) {
            $tender = Tender::find((int) $request->input('tender_id'));
            $canCreateViaTenderTeam = $tender && TenderTeamAccess::hasTeamFullAccess($u, $tender);
        }

        if (! $u || (! $u->hasAnyRole($canCreateProjectRoles) && ! $canCreateViaTenderTeam)) {
            abort(403, 'Nemate dozvolu da dodate novi projekat.');
        }

        if (! $request->filled('tender_id')) {
            $request->validate([
                'zavodni_broj' => 'required|string|max:100',
                'naziv' => 'required|string|max:255',
                'investitor' => 'nullable|string|max:255',
                'projektant' => 'nullable|string|max:255',
                'drzava' => 'nullable|string|max:255',
                'grad' => 'nullable|string|max:255',
                'adresa' => 'nullable|string|max:500',
            ]);
            $request->merge([
                'name' => trim($request->zavodni_broj.' '.$request->naziv),
                'tender_id' => null,
            ]);
        } elseif ($request->filled('zavodni_broj')) {
            $request->merge([
                'name' => trim($request->zavodni_broj.' '.$request->tender_name),
            ]);
        }

        if (! $request->filled('status')) {
            $request->merge(['status' => 'aktivan']);
        }

        if ($this->checkIfExists($request->name)) {
            return back()
                ->withErrors(['name' => 'Projekat sa ovim imenom već postoji.'])
                ->withInput();
        }

        $pr = Project::create($request->all());

        if ($pr->tender_id) {
            $tender = Tender::find($pr->tender_id);
            if ($tender) {
                \App\Services\ProjectLicnaKartaTep0Sync::syncTep0ToProject($pr, auth()->id());
                app(\App\Services\Communication\PartnerMailContact::class)
                    ->attachTenderContactsToProject($tender, $pr);
            }
        }

        return redirect()
            ->route('projects.index')
            ->with('success', $pr->tender_id
                ? 'Project created successfully.'
                : 'Projekat je dodat na listu.');
    }

    public function checkIfExists($projectName)
    {;
        $exists = Project::where('name', $projectName)->exists();

        if ($exists) {
            return response()->json(['exists' => $exists]);
        }
    }
    // public function show(Project $project)
    // {
    //     if (!Auth::check()) {
    //         abort(403, "Nemate pristup ovom projektu.");
    //     }

    //     if (!$project->google_refresh_token) {
    //         return redirect()->route('google.project.authorize', $project->id)
    //             ->with('info', 'Admin mora autorizovati Google nalog za ovaj projekat.');
    //     }

    //     // Kreiraj Google Client sa tokenom projekta
    //     $client = new Google_Client();
    //     $client->setClientId($project->google_client_id);
    //     $client->setClientSecret($project->google_client_secret);
    //     $client->setAccessType('offline');
    //     $client->setScopes([GoogleServiceDrive::DRIVE]);

    //     $client->fetchAccessTokenWithRefreshToken($project->google_refresh_token);

    //     $driveService = new GoogleServiceDrive($client);

    //     // Sada možeš da pristupiš folderima i fajlovima projekta
    //     $files = $driveService->files->listFiles([
    //         'q' => "'" . $project->google_folder_id . "' in parents and trashed = false"
    //     ]);

    //     // Mapiranje fajlova u oblik pogodan za view
    //     $documentsOut = collect($files->getFiles())->map(function ($file) {
    //         return [
    //             'id' => $file->getId(),
    //             'name' => $file->getName(),
    //             'link' => "https://drive.google.com/file/d/{$file->getId()}/view?usp=sharing",
    //         ];
    //     });

    //     // View sa folderima i fajlovima
    //     return view('projects.folder', [
    //         'project' => $project,
    //         'path' => '',
    //         'folders' => [], // ako hoćeš možeš kasnije da dodaš podfoldere
    //         'documents' => $documentsOut,
    //     ]);
    // }
    // public function show(Project $project)
    // {
    //     if (!Auth::check()) {
    //         abort(403, "Nemate pristup ovom projektu.");
    //     }

    //     // Proveri da li postoji bar validan access token
    //     if (!$project->google_access_token) {
    //         return redirect()->route('google.project.authorize', $project->id)
    //             ->with('info', 'Poveži Google nalog da bi pristupio fajlovima.');
    //     }

    //     $client = new Google_Client();
    //     $client->setClientId($project->google_client_id);
    //     $client->setClientSecret($project->google_client_secret);
    //     $client->setAccessToken([
    //         'access_token' => $project->google_access_token,
    //         'expires_in' => now()->diffInSeconds($project->google_token_expires_at),
    //         'refresh_token' => $project->google_refresh_token, // može biti null
    //     ]);

    //     $service = new GoogleServiceDrive($client);

    //     $rootFolderId = $project->google_folder_id;
    //     $folders = [];
    //     $documents = [];

    //     try {
    //         // Funkcija za rekurzivno učitavanje foldera
    //         $loadFolder = function ($folderId) use (&$loadFolder, $service, &$folders, &$documents) {
    //             $params = [
    //                 'q' => "'$folderId' in parents and trashed=false",
    //                 'fields' => 'files(id, name, mimeType)'
    //             ];

    //             $results = $service->files->listFiles($params);

    //             foreach ($results->getFiles() as $file) {
    //                 if ($file->mimeType === 'application/vnd.google-apps.folder') {
    //                     // Folder
    //                     $folders[] = [
    //                         'id' => $file->id,
    //                         'name' => $file->name,
    //                         'path' => $file->name,
    //                     ];
    //                     // rekurzivno uđi u podfolder
    //                     $loadFolder($file->id);
    //                 } else {
    //                     // Fajl
    //                     $documents[] = [
    //                         'id' => $file->id,
    //                         'name' => $file->name,
    //                         'link' => "https://drive.google.com/file/d/{$file->id}/view?usp=sharing",
    //                     ];
    //                 }
    //             }
    //         };

    //         $loadFolder($rootFolderId);
    //     } catch (\Throwable $e) {
    //         Log::error("Greška pri učitavanju Google Drive fajlova za project {$project->id}: " . $e->getMessage());
    //     }

    //     return view('projects.folder', [
    //         'project' => $project,
    //         'folders' => $folders,
    //         'documents' => $documents,
    //         'path' => '',
    //     ]);
    // }

    /**
     * Display the specified resource.
     */
    // public function show(Project $project)
    // {
    //     $disk = (new \App\Http\Adapter\ProjectStorage())->getDiskForProject($project);
    //     $diskDirectories = $disk->directories();
    //     // dd($disk);
    //     // $all = $disk->listContents('/', true);
    //     // dd($all);
    //     $dbFolders = ProjectFolder::where('project_id', $project->id)
    //         ->with(['roles', 'alarms'])->get();

    //     $rootFolders = collect($diskDirectories)->map(function ($name) use ($dbFolders) {
    //         $folder = $dbFolders->first(function ($dbFolder) use ($name) {
    //             return $dbFolder->structureFolder
    //                 && $dbFolder->structureFolder->name === $name;
    //         });

    //         return [
    //             'name'   => $name,
    //             'id'     => $folder ? $folder->id : null,
    //             'path'   => $folder ? $folder->structureFolder->path : null,
    //             'roles'  => $folder ? $folder->roles : collect(),
    //             'alarms' => $folder ? $folder->alarms : collect(),
    //         ];
    //     });

    //     if (empty($rootFolders)) {
    //         $rootFolders = [];
    //         // return view('projects.folder', compact('project'));
    //         return view('projects.folder', [
    //         'project' => $project,
    //         'path' => '',
    //         'folders' => $rootFolders,
    //         'documents' => '',
    //     ]);
    //     } else {
    //         $rootFolders->sortBy('name');
    //         // sort($rootFolders);
    //         return view('projects.folder', compact('project', 'rootFolders'));
    //     }
    // }

    public function overview(Project $project)
    {
        if (!Auth::check()) {
            abort(403, "Nemate pristup ovom projektu.");
        }

        $user = auth()->user();
        $hasTender = (bool) $project->tender_id;
        $hasDinamika = \App\Models\DinamikaIzvodjenja::where('project_id', $project->id)->exists();

        $canGenerateDinamika = \App\Support\UserRoleAccess::canPreparePredmer($user)
            || \App\Support\PredmerCommercialAccess::canSeePrices($user)
            || \App\Support\PredmerCommercialAccess::canSeePreparePrices($user);

        $canGeneratePlanNabavka = $hasDinamika && $user?->hasAnyRole(array_merge([
            'admin',
            'superadmin',
            'Koordinator projekta',
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Menadžer gradilišne dokumentacije',
            'Menadzer gradilisne dokumentacije',
            'Rukovodilac službe nabavke',
            'Rukovodilac sluzbe nabavke',
            'Referent službe nabavke',
            'Referent sluzbe nabavke',
        ]));

        $dinamikaGenerateContext = $hasDinamika
            ? \App\Models\DinamikaIzvodjenja::planNabavkaGenerateContext((int) $project->id)
            : ['versions' => [], 'poslednja_potvrdjena' => null];

        $canAccessLicnaKarta = $user?->hasAnyRole($this->licnaKartaAllowedRoleNames());
        $canManageProjectAdministration = UserRoleAccess::canManageProjectAdministration($user);
        $canDefineIzvodjenjeDocs = \App\Support\TenderIzvodjenjeDocs::canDefine($user);
        $hideOutgoingPrices = \App\Support\PredmerCommercialAccess::seesApprovedOfferWithoutOutgoingPrices($user);
        $canSeePricedFinal = \App\Support\PredmerCommercialAccess::canSeePrices($user) && ! $hideOutgoingPrices;
        $approvedOutgoing = ['verzija' => null];
        $tenderIzvodjenjeDokumenta = collect();
        $tenderModel = $hasTender
            ? ($project->relationLoaded('tender') ? $project->tender : $project->tender()->first())
            : null;
        if ($tenderModel) {
            $approvedOutgoing = \App\Support\TenderIzvodjenjeDocs::approvedZipPackage($tenderModel);
            unset($approvedOutgoing['relative']);
        }
        if ($hasTender && Schema::hasTable('tender_izvodjenje_dokumenta')) {
            $finalPrefix = $tenderModel ? \App\Support\TenderIzvodjenjeDocs::finalOfferPrefix($tenderModel) : null;
            $tenderIzvodjenjeDokumenta = \App\Models\TenderIzvodjenjeDokument::query()
                ->where('tender_id', $project->tender_id)
                ->where(function ($query) {
                    $query->where('za_izvodjenje', true)->orWhere('je_predmer', true);
                })
                ->orderBy('name')
                ->get()
                ->reject(fn ($doc) => \App\Support\TenderIzvodjenjeDocs::isInsideFinalOffer($doc->path, $finalPrefix))
                ->values();
        }

        return view('projects.overview', compact(
            'project',
            'hasTender',
            'hasDinamika',
            'canGenerateDinamika',
            'canGeneratePlanNabavka',
            'dinamikaGenerateContext',
            'canAccessLicnaKarta',
            'canManageProjectAdministration',
            'canDefineIzvodjenjeDocs',
            'tenderIzvodjenjeDokumenta',
            'hideOutgoingPrices',
            'canSeePricedFinal',
            'approvedOutgoing',
        ));
    }

    public function licnaKarta(Project $project)
    {
        if (!Auth::check()) {
            abort(403, "Nemate pristup ovom projektu.");
        }
        if (!auth()->user()?->hasAnyRole($this->licnaKartaAllowedRoleNames())) {
            abort(403, "Nemate dozvolu za ličnu kartu projekta.");
        }

        $project->load('tender.tep0UpdatedBy');
        $ugovor = $project->ugovorInvestitora()->first();
        $licnaKarta = \App\Services\ProjectLicnaKartaTep0Sync::syncTep0ToProject($project);
        $tep0FromTender = (bool) ($project->tender_id && $project->tender);
        $canViewTep0 = TenderTep0Access::canView(auth()->user());

        $lokacijaDefault = $licnaKarta?->op_lokacija
            ?? collect([$project->adresa, $project->grad, $project->drzava])->filter()->implode(', ');

        $investitorDefault = $project->investitor ?: ($ugovor?->poslovniPartner?->naziv ?? '');

        $ugovornaDokumentacija = ProjectLicnaKartaUgovornaDokumentacija::resolve($project, $ugovor, $licnaKarta);
        $gradjevinskaDozvolaDrive = ProjectLicnaKartaGradjevinskaDozvola::resolve($project);

        return view('projects.licna-karta', compact(
            'project',
            'ugovor',
            'licnaKarta',
            'tep0FromTender',
            'canViewTep0',
            'lokacijaDefault',
            'investitorDefault',
            'ugovornaDokumentacija',
            'gradjevinskaDozvolaDrive',
        ));
    }

    public function saveLicnaKarta(Request $request, Project $project)
    {
        if (!Auth::check()) {
            abort(403, "Nemate pristup ovom projektu.");
        }
        if (!auth()->user()?->hasAnyRole($this->licnaKartaAllowedRoleNames())) {
            abort(403, "Nemate dozvolu za ličnu kartu projekta.");
        }

        $rules = [
            'op_naziv_projekta' => 'nullable|string|max:20000',
            'op_lokacija' => 'nullable|string|max:20000',
            'op_investitor_narucilac' => 'nullable|string|max:20000',
            'op_izvodjac_radova' => 'nullable|string|max:20000',
            'op_projektant' => 'nullable|string|max:20000',
            'ud_ugovor_broj' => 'nullable|string|max:500',
            'ud_datum_potpisivanja' => 'nullable|date',
            'ud_predmet_ugovora' => 'nullable|string|max:20000',
            'ud_tip_ugovora' => 'nullable|string|max:500',
            'ud_ukupna_vrednost' => 'nullable|string|max:2000',
            'ud_avans' => 'nullable|string|max:500',
            'ud_rok' => 'nullable|string|max:2000',
            'ud_garantni_period' => 'nullable|string|max:2000',
            'ud_ugovorne_kazne' => 'nullable|string|max:20000',
            'ud_garancija_za_avans' => 'nullable|string|max:2000',
            'ud_garancije' => 'nullable|array',
            'ud_garancije.*.tip' => 'nullable|string|max:200',
            'ud_garancije.*.instrument' => 'nullable|string|max:200',
            'ud_garancije.*.vrednost' => 'nullable|string|max:200',
            'ud_garancije.*.datum_od' => 'nullable|date',
            'ud_garancije.*.datum_do' => 'nullable|date',
            'ud_garancije.*.napomena' => 'nullable|string|max:2000',
            'pd_stadijum_i_datumi' => 'nullable|string|max:20000',
            'pd_status_pzi' => 'nullable|string|max:20000',
            'pd_razrada_projekta' => 'nullable|string|max:20000',
            'odobrenja_gradjevinska_dozvola' => 'nullable|string|max:20000',
            'kor_dinamika_i_rokovi' => 'nullable|string|max:20000',
            'kor_rizici_i_korektivne' => 'nullable|string|max:20000',
            'kor_plan_realizacija_i_troskova' => 'nullable|string|max:20000',
            'kor_cash_flow' => 'nullable|string|max:20000',
            'kor_medjurokovi' => 'nullable|string|max:20000',
            'elem_korekcija_tehnologije' => 'nullable|string|max:20000',
            'elem_izmena_materijalizacije' => 'nullable|string|max:20000',
            'stanje_bzo' => 'nullable|string|max:20000',
            'stanje_kontrola_kvaliteta' => 'nullable|string|max:20000',
            'stanje_dinamika_planirano_izvrseno' => 'nullable|string|max:20000',
        ];
        if (TenderTep0Access::canView(auth()->user())) {
            foreach (TenderTep0Access::TEP0_FIELDS as $field) {
                $rules[$field] = $field === 'tep0_marza_percent'
                    ? 'nullable|integer|min:0|max:1000'
                    : 'nullable|string|max:20000';
            }
        }
        $validated = $request->validate($rules);

        $validated['ud_garancije'] = ProjectLicnaKartaUgovornaDokumentacija::filterGarancijeForSave(
            $validated['ud_garancije'] ?? []
        );

        $project->update([
            'name' => $validated['op_naziv_projekta'] ?? '',
            'investitor' => $validated['op_investitor_narucilac'] ?? '',
            'izvodjac_radova' => $validated['op_izvodjac_radova'] ?? '',
            'projektant' => $validated['op_projektant'] ?? '',
        ]);

        $licnaKartaData = collect($validated)->except([
            'op_naziv_projekta',
            'op_investitor_narucilac',
            'op_izvodjac_radova',
            'op_projektant',
        ])->all();

        ProjectLicnaKarta::updateOrCreate(
            ['project_id' => $project->id],
            array_merge($licnaKartaData, ['updated_by' => auth()->id()])
        );

        return redirect()
            ->route('projects.licna-karta', $project)
            ->with('success', 'Lična karta projekta je sačuvana.');
    }

    /**
     * Uloge sa pristupom ličnoj karti projekta (pregled i izmena).
     *
     * @return list<string>
     */
    private function licnaKartaAllowedRoleNames(): array
    {
        return [
            'admin',
            'superadmin',
            'Direktor',
            'Izvršni direktor',
            'Izvrsni direktor',
            'Pravnik',
        ];
    }

    public function mesecnoPracenje(Project $project)
    {
        if (!Auth::check()) {
            abort(403, "Nemate pristup ovom projektu.");
        }
        if (!auth()->user()?->hasAnyRole(self::MESECNO_PRACENJE_ROLES)) {
            abort(403, "Nemate dozvolu za mesečno praćenje projekta.");
        }

        $year = (int) request()->query('year', (int) now()->format('Y'));
        $month = (int) request()->query('month', (int) now()->format('n'));
        $month = max(1, min(12, $month));

        $entry = ProjectMesecnoPracenje::where('project_id', $project->id)
            ->where('year', $year)
            ->where('month', $month)
            ->first();

        $entries = ProjectMesecnoPracenje::where('project_id', $project->id)
            ->orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->get(['id', 'year', 'month', 'updated_at', 'updated_by']);

        $ganttAutofill = $this->buildMesecnoPracenjeAutofillFromGantt($project, $year, $month);

        $teamSummary = app(MesecnoPracenjeTeamSummaryBuilder::class)->build($project, $year, $month);

        return view('projects.mesecno-pracenje', compact(
            'project',
            'entry',
            'entries',
            'year',
            'month',
            'ganttAutofill',
            'teamSummary',
        ));
    }

    private function buildMesecnoPracenjeAutofillFromGantt(Project $project, int $year, int $month): array
    {
        $monthStart = \Carbon\Carbon::create($year, $month, 1)->startOfMonth()->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();

        $planItems = PlanUgovaranja::query()
            ->where('project_id', $project->id)
            ->whereNotNull('pocetak_ir')
            ->whereNotNull('kraj_ir')
            ->get(['id', 'grupa_radova_id', 'pocetak_ir', 'kraj_ir', 'vrednost_radova', 'status']);

        $totalPlanDays = 0;
        foreach ($planItems as $it) {
            try {
                $p0 = \Carbon\Carbon::parse($it->pocetak_ir)->startOfDay();
                $p1 = \Carbon\Carbon::parse($it->kraj_ir)->startOfDay();
                if ($p1->lt($p0)) continue;
                $totalPlanDays += $p0->diffInDays($p1) + 1;
            } catch (\Throwable $e) {
                continue;
            }
        }

        $planDaysInMonth = 0;
        $realDaysInMonth = 0;
        $puValuePlanMonth = 0.0;

        foreach ($planItems as $it) {
            try {
                $p0 = \Carbon\Carbon::parse($it->pocetak_ir)->startOfDay();
                $p1 = \Carbon\Carbon::parse($it->kraj_ir)->startOfDay();
                if ($p1->lt($p0)) continue;
                $itemPlanDays = $p0->diffInDays($p1) + 1;

                $ov0 = $p0->max($monthStart);
                $ov1 = $p1->min($monthEnd);
                $planOverlap = $ov1->lt($ov0) ? 0 : ($ov0->diffInDays($ov1) + 1);
                $planDaysInMonth += $planOverlap;

                $planValue = (float) ($it->vrednost_radova ?? 0);
                if ($planValue > 0 && $itemPlanDays > 0 && $planOverlap > 0) {
                    $puValuePlanMonth += $planValue * ($planOverlap / $itemPlanDays);
                }

                // real range per item: prefer confirmed real dates; else if Zavrseno -> plan; else plan to min(today, plan end)
                $r0 = null; $r1 = null;
                $rv = DinamikaIzvodjenja::where('plan_ugovaranja_id', $it->id)
                    ->where('status_verzije', 'confirmed')
                    ->whereNotNull('realni_pocetak')
                    ->whereNotNull('realni_kraj')
                    ->orderBy('verzija_br', 'desc')
                    ->first(['realni_pocetak', 'realni_kraj']);
                if ($rv) {
                    $r0 = \Carbon\Carbon::parse($rv->realni_pocetak)->startOfDay();
                    $r1 = \Carbon\Carbon::parse($rv->realni_kraj)->startOfDay();
                } else {
                    $st = mb_strtolower(trim((string) ($it->status ?? '')));
                    if ($st === 'zavrseno') {
                        $r0 = $p0->copy();
                        $r1 = $p1->copy();
                    } else {
                        $now = now()->startOfDay();
                        $r0 = $p0->copy();
                        $r1 = $p1->copy()->min($now);
                    }
                }

                if ($r0 && $r1 && !$r1->lt($r0)) {
                    $rov0 = $r0->max($monthStart);
                    $rov1 = $r1->min($monthEnd);
                    $realOverlap = $rov1->lt($rov0) ? 0 : ($rov0->diffInDays($rov1) + 1);
                    $realDaysInMonth += $realOverlap;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        $planPercent = $totalPlanDays > 0 ? round(($planDaysInMonth / $totalPlanDays) * 100, 1) : 0.0;
        $realPercent = $totalPlanDays > 0 ? round(($realDaysInMonth / $totalPlanDays) * 100, 1) : 0.0;

        // Naplaceno / Isplaceno / Avans (isto kao u Ganttu)
        $naplaceno = 0.0;
        $isplaceno = 0.0;
        $avans = 0.0;

        $bucketMonthKey = sprintf('%04d-%02d', $year, $month);
        try {
            $naplaceno = app(GanttCashflowPsitService::class)->naplacenoForMonth($project, $year, $month);
        } catch (\Throwable $e) {}

        try {
            $ulazne = SituacijaUlazna::where('project_id', $project->id)->get(['datum', 'datum_izdavanja', 'datum_naplate', 'vrednost']);
            foreach ($ulazne as $r) {
                $d = $r->datum_naplate ?? $r->datum_izdavanja ?? $r->datum;
                if (!$d) continue;
                $k = \Carbon\Carbon::parse($d)->format('Y-m');
                if ($k === $bucketMonthKey) $isplaceno += (float) ($r->vrednost ?? 0);
            }
        } catch (\Throwable $e) {}

        try {
            $avansPack = app(\App\Services\Finance\GanttPlanAvansService::class)
                ->forProject($project, $planItems->pluck('id'));
            $avans = (float) (($avansPack['by_month'][$bucketMonthKey] ?? 0) ?: 0);
        } catch (\Throwable $e) {}

        // Kritične pozicije: grupe koje imaju label stop/kriticna (prefer confirmed)
        $kriticne = [];
        try {
            $grouped = $planItems->groupBy('grupa_radova_id');
            foreach ($grouped as $grupaId => $itemsInGroup) {
                if (!$grupaId) continue;
                $ids = $itemsInGroup->pluck('id')->all();
                $ls = DinamikaIzvodjenja::whereIn('plan_ugovaranja_id', $ids)
                    ->whereNotNull('label')
                    ->orderByRaw("CASE WHEN status_verzije = 'confirmed' THEN 0 ELSE 1 END")
                    ->orderBy('verzija_br', 'desc')
                    ->first(['label']);
                if ($ls && in_array($ls->label, ['kriticna', 'stop'], true)) {
                    $kriticne[] = "Grupa #{$grupaId}: " . strtoupper((string) $ls->label);
                }
            }
        } catch (\Throwable $e) {}

        return [
            'plan_percent' => $planPercent,
            'real_percent' => $realPercent,
            'pu_value_plan' => round($puValuePlanMonth, 2),
            'naplaceno' => round($naplaceno, 2),
            'isplaceno' => round($isplaceno, 2),
            'avans' => round($avans, 2),
            'kriticne_pozicije' => $kriticne,
        ];
    }

    public function saveMesecnoPracenje(Request $request, Project $project)
    {
        if (!Auth::check()) {
            abort(403, "Nemate pristup ovom projektu.");
        }
        if (!auth()->user()?->hasAnyRole(self::MESECNO_PRACENJE_ROLES)) {
            abort(403, "Nemate dozvolu za mesečno praćenje projekta.");
        }

        $validated = $request->validate([
            'year' => 'required|integer|min:2000|max:2100',
            'month' => 'required|integer|min:1|max:12',
            'tim_struktura' => 'nullable|string|max:20000',
            'datum_pocetka_radova' => 'nullable|date',
            'medjurokovi' => 'nullable|string|max:20000',
            'kasnjenje_dana' => 'nullable|integer',
            'kriticne_pozicije' => 'nullable|string|max:20000',
            'plan_realizacija_i_troskova' => 'nullable|string|max:20000',
            'cash_flow_planirana' => 'nullable|string|max:20000',
            'cash_flow_ostvarena' => 'nullable|string|max:20000',
            'b_dinamika_korekcija_tehnologije' => 'nullable|string|max:20000',
            'b_dinamika_izmena_materijalizacije' => 'nullable|string|max:20000',
            'b_dinamika_broj_izvrsilaca_pozicija' => 'nullable|string|max:20000',
            'b_dinamika_broj_izvrsilaca' => 'nullable|integer',
            'c_poslovni_korekcija_tehnologije' => 'nullable|string|max:20000',
            'c_poslovni_izmena_materijalizacije' => 'nullable|string|max:20000',
            'c_poslovni_prevremeno_ugovaranje' => 'nullable|string|max:20000',
            'period_od' => 'nullable|date',
            'period_do' => 'nullable|date',
            'd_bzo_pracenje' => 'nullable|string|max:20000',
            'd_kvalitet_vrsta_broj_smernice' => 'nullable|string|max:20000',
            'd_dinamika_status_kriticne' => 'nullable|string|max:20000',
            'e_note' => 'nullable|string|max:20000',
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];

        ProjectMesecnoPracenje::updateOrCreate(
            ['project_id' => $project->id, 'year' => $year, 'month' => $month],
            array_merge($validated, ['updated_by' => auth()->id()])
        );

        return redirect()
            ->route('projects.mesecno-pracenje', [$project, 'year' => $year, 'month' => $month])
            ->with('success', 'Mesečno praćenje je sačuvano.');
    }

    public function show(Project $project)
    {
        if (!Auth::check()) {
            abort(403, "Nemate pristup ovom projektu.");
        }
        if (!$project->google_refresh_token) {
            // Preusmeri korisnika na Google OAuth flow
            return redirect()->route('google.project.authorize', $project->id)
                ->with('info', 'Poveži Google nalog da bi pristupio fajlovima.');
        }

        // $storage = new \App\Http\Adapter\ProjectStorage();
        $disk = (new \App\Http\Adapter\ProjectStorage())->getDiskForProject($project);
        
        $dbFolders = $project->folders()->with(['roles', 'alarms', 'structureFolder'])->get();
        $currentPath = ''; // root
        $cacheKey = ProjectFolderCache::key($project->id);

        // dd($disk->directories());
        try {
            $data = Cache::remember($cacheKey, ProjectFolderCache::TTL_SECONDS, function () use ($disk, $dbFolders, $project, $currentPath) {

                $files = collect($disk->files($currentPath, false) ?: []);
                $directories = collect($disk->directories($currentPath, false) ?: []);
                
                $folderMap = $dbFolders->mapWithKeys(fn($f) => [$f->structureFolder->path ?? '' => $f]);

                $documents = $files->map(function ($f) use ($project, $currentPath) {
                    $fileName = basename($f);
                    $fileId = null;
                    $parentId = $currentPath ?: $project->google_folder_id;

                    if (!empty($parentId) && !empty($fileName)) {
                        try {
                            $fileId = $this->getFileIdByName($project, $fileName, $parentId);
                        } catch (\Throwable $e) {
                            Log::warning("Neuspeo getFileIdByName za {$fileName}: " . $e->getMessage());
                        }
                    }

                    return [
                        'id' => $fileId,
                        'name' => $fileName,
                        'path' => $f,
                        'link' => $fileId ? "https://drive.google.com/file/d/{$fileId}/view?usp=sharing" : null,
                    ];
                })->values()->toArray();

                $folders = $directories->map(function ($dir) use ($disk, $folderMap, $project) {
                    $name = basename($dir);
                    $folderPath = ltrim($name, '/');
                    $folder = $folderMap[$folderPath] ?? null;

                    $folderFiles = collect($disk->files($folderPath, false) ?: []);
                    $fileCount = $folderFiles->count();
                    $lastModifiedTs = $folderFiles->map(fn($f) => $disk->lastModified($f) ?? 0)->max();
                    $lastModified = $lastModifiedTs ? \Carbon\Carbon::createFromTimestamp($lastModifiedTs) : null;

                    $documentsForFolder = $folderFiles->map(function ($f) use ($project, $folderPath) {
                        $fileName = basename($f);
                        $fileId = null;
                        $parentId = $folderPath ?: $project->google_folder_id;

                        if (!empty($parentId) && !empty($fileName)) {
                            try {
                                $fileId = $this->getFileIdByName($project, $fileName, $parentId);
                            } catch (\Throwable $e) {
                                Log::warning("Neuspeo getFileIdByName za {$fileName}: " . $e->getMessage());
                            }
                        }

                        return [
                            'id' => $fileId,
                            'name' => $fileName,
                            'path' => $f,
                            'link' => $fileId ? "https://drive.google.com/file/d/{$fileId}/view?usp=sharing" : null,
                        ];
                    })->values()->toArray();

                    return [
                        'name' => $name,
                        'path' => $folderPath,
                        'id' => $folder?->id,
                        'roles' => $folder?->roles ?? collect(),
                        'alarms' => $folder?->alarms ?? collect(),
                        'file_count' => $fileCount,
                        'last_modified' => $lastModified,
                        'documents' => $documentsForFolder,
                    ];
                })
                ->values()->toArray();

                return [
                    'folders' => $folders,
                    'documents' => $documents,
                ];
            });
            $data = $this->filterFolderListingForUser($data, $project);
        } catch (\Throwable $e) {
            Log::error("Greška pri generisanju show() za project {$project->id}: " . $e->getMessage());
            $data = ['folders' => [], 'documents' => []];
        }

        $foldersOut = $data['folders'] ?? [];
        $documentsOut = $data['documents'] ?? [];

        if (request()->ajax()) {
            return response()->json([
                'folders' => $foldersOut,
                'documents' => $documentsOut,
            ]);
        }

        return view('projects.folder', [
            'project' => $project,
            'path' => '',
            'folders' => $foldersOut,
            'documents' => $documentsOut,
        ]);
    }

    public function rootFolders(Project $project)
    {
        $disk = (new \App\Http\Adapter\ProjectStorage())->getDiskForProject($project);
        $rootFolders = $disk->directories($project->google_folder_id ?: '');
        // dd($rootFolders);

        return view('projects.root', compact('project', 'rootFolders'));
    }

    public function folder(Project $project, $path = '')
    {

        if (!Auth::check()) {
            abort(403, "Nemate pristup ovom folderu.");
        }

        // Pristup folderu projekta: ako korisnik nema globalni pristup,
        // mora biti u matrici komunikacije (CommunicationPlan) za ovaj projekat.
        if (!$this->canAccessProject($project, Auth::user())) {
            abort(403, 'Nemate pristup folderima ovog projekta.');
        }

        $disk = (new \App\Http\Adapter\ProjectStorage())->getDiskForProject($project);
        $dbFolders = $project->folders()->with(['roles', 'alarms', 'structureFolder'])->get();

        $currentPath = trim($path, '/');

        if ($currentPath !== '' && !$this->canViewFolder(Auth::user(), $currentPath, $project)) {
            abort(403, 'Nemate pristup ovom folderu.');
        }

        // Ensure Google Drive mapping exists for this path (create if missing)
        try {
            $this->getOrCreateGoogleFolderId($project, $currentPath);
        } catch (Throwable $e) {
            Log::warning('Failed ensuring google folder id for path', ['project_id' => $project->id, 'path' => $currentPath, 'error' => $e->getMessage()]);
        }

        $cacheKey = ProjectFolderCache::key($project->id, $currentPath);

        try {
            $data = Cache::remember($cacheKey, ProjectFolderCache::TTL_SECONDS, function () use ($disk, $dbFolders, $project, $currentPath) {

                // Dohvati samo jedan nivo (ne rekurzivno) — ID-jevi iz Drive metadata (radi i za 3./4. nivo).
                $contents = collect($disk->listContents($currentPath ?: '', false) ?? []);
                $files = $contents->filter(fn ($item) => $item->type() === 'file');
                $directories = $contents->filter(fn ($item) => $item->type() === 'dir');

                // Mapiraj baze foldera po path-u radi bržeg lookup-a
                $folderMap = $dbFolders->mapWithKeys(fn($f) => [$f->structureFolder->path ?? '' => $f]);

                // Dokumenti (fajlovi) u trenutnom folderu
                $documents = $files->map(function ($f) {
                    $fileName = basename($f->path());
                    $fileId = $f->extraMetadata()['id'] ?? null;

                    return [
                        'id' => $fileId,
                        'name' => $fileName,
                        'path' => $f->path(),
                        'link' => $fileId ? "https://drive.google.com/file/d/{$fileId}/view?usp=sharing" : null,
                    ];
                })->values()->toArray();

                // Folderi samo trenutnog nivoa
                $folders = $directories->map(function ($dir) use ($disk, $folderMap, $currentPath, $project) {
                    $name = basename($dir->path());
                    $folderPath = ltrim(($currentPath ? $currentPath . '/' : '') . $name, '/');

                    $folder = $folderMap[$folderPath] ?? null;

                    $childContents = collect($disk->listContents($folderPath, false) ?? []);
                    $folderFiles = $childContents->filter(fn ($item) => $item->type() === 'file');
                    $fileCount = $folderFiles->count();

                    $lastModifiedTs = $folderFiles->map(function ($f) use ($disk) {
                        try {
                            return $disk->lastModified($f->path()) ?? 0;
                        } catch (\Throwable) {
                            return 0;
                        }
                    })->max();
                    $lastModified = $lastModifiedTs ? \Carbon\Carbon::createFromTimestamp($lastModifiedTs) : null;

                    $documentsForFolder = $folderFiles->map(function ($f) {
                        $fileName = basename($f->path());
                        $fileId = $f->extraMetadata()['id'] ?? null;

                        return [
                            'id' => $fileId,
                            'name' => $fileName,
                            'path' => $f->path(),
                            'link' => $fileId ? "https://drive.google.com/file/d/{$fileId}/view?usp=sharing" : null,
                        ];
                    })->values()->toArray();

                    return [
                        'name' => $name,
                        'path' => $folderPath,
                        'id' => $folder?->id,
                        'roles' => $folder?->roles ?? collect(),
                        'alarms' => $folder?->alarms ?? collect(),
                        'file_count' => $fileCount,
                        'last_modified' => $lastModified,
                        'documents' => $documentsForFolder,
                        'google_folder_id' => $folder?->google_folder_id
                            ?? ($dir->extraMetadata()['id'] ?? ''),
                    ];
                })
                ->values()->toArray();
                return [
                    'folders' => $folders,
                    'documents' => $documents,
                ];
            });
            $data = $this->filterFolderListingForUser($data, $project);
        } catch (\Throwable $e) {
            // Ako je cache closure bacio grešku, loguj i postavi fallback strukturu
            Log::error("Greška pri generisanju folder view za project {$project->id}, path '{$currentPath}': " . $e->getMessage());
            $data = [
                'folders' => [],
                'documents' => [],
            ];
        }

        // Uvek osiguraj da su prisutni ključevi
        $foldersOut = $data['folders'] ?? [];
        $documentsOut = $data['documents'] ?? [];
        // dd($foldersOut);
        // Ako je AJAX zahtev — vrati JSON samo taj nivo
        if (request()->ajax()) {
            return response()->json([
                'folders' => $foldersOut,
                'documents' => $documentsOut,
            ]);
        }

        // Inače — renderuj Blade template
        return view('projects.folder', [
            'project' => $project,
            'path' => $currentPath,
            'data' => $data,
            'folders' => $foldersOut,
            'documents' => $documentsOut,
            'canManageDocumentation' => $this->userCanAccessFolder(Auth::user(), $currentPath, $project),
            'canCreateDocumentation' => $this->userCanCreateFolder(Auth::user(), $currentPath, $project),
        ]);
    }

    public function download(Project $project, $path)
    {
        $disk = (new \App\Http\Adapter\ProjectStorage())->getDiskForProject($project);

        if (!$disk->exists($path)) {
            abort(404, 'File not found.');
        }

        // preuzimanje fajla
        $stream = $disk->readStream($path);
        return Response::stream(function () use ($stream) {
            fpassthru($stream);
        }, 200, [
            "Content-Type" => $disk->mimeType($path),
            "Content-Length" => $disk->size($path),
            "Content-disposition" => "attachment; filename=\"" . basename($path) . "\"",
        ]);
    }

    private function getFolderTree($disk, $path = '')
    {
        $folders = $disk->directories($path);
        $files = $disk->files($path);

        $result = [
            'path' => $path,
            'folders' => [],
            'files' => $files,
        ];

        foreach ($folders as $folder) {
            $result['folders'][] = $this->getFolderTree($disk, $folder);
        }

        return $result;
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Project $project)
    {
        return view('projects.edit', compact('project'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Project $project)
    {
        abort_unless(UserRoleAccess::canManageProjectAdministration(auth()->user()), 403);

        $data = $request->all();
        if (array_key_exists('status', $data)) {
            $data['status'] = $this->normalizeProjectStatusForStorage($data['status'] ?? null);
        }
        try {
            $project->update($data);
        } catch (\Error $th) {
            dd($th->getMessage());
        }


        return redirect()->route('projects.index')
            ->with('success', 'Project updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Project $project)
    {
        //
    }

    public function userCanAccessFolder($user, string $folderPath, ?Project $project = null): bool
    {
        return $this->canAccessFolder($user, $folderPath, $project);
    }

    /** Kreiranje foldera tamo gde korisnik sme da uđe. Finansijski folderi ostaju zatvoreni. */
    public function userCanCreateFolder($user, string $folderPath, ?Project $project = null): bool
    {
        return $project instanceof Project
            && $this->canViewFolder($user, $folderPath, $project);
    }

    /** Član matrice vidi dokumentaciju. Finansijski folderi ostaju na ulozi koja ih već ima. */
    private function canViewFolder($user, string $folderPath, ?Project $project = null): bool
    {
        if ($this->canAccessFolder($user, $folderPath, $project)) {
            return true;
        }

        return $project instanceof Project
            && CommunicationMatrixAccess::isOnProjectMatrix($user, $project)
            && ! $this->isFinancialDocumentationPath($folderPath);
    }

    /** Filtriranje po korisniku mora biti van keša (keš je po projektu, ne po ulozi). */
    private function filterFolderListingForUser(array $data, Project $project): array
    {
        $user = Auth::user();
        $data['folders'] = collect($data['folders'] ?? [])
            ->filter(fn ($folder) => $this->canViewFolder($user, $folder['path'] ?? $folder['name'], $project))
            ->map(function ($folder) use ($user, $project) {
                $path = $folder['path'] ?? $folder['name'] ?? '';
                $folder['can_manage'] = $this->canAccessFolder($user, $path, $project);

                return $folder;
            })
            ->values()
            ->toArray();

        return $data;
    }

    /**
     * Provjera pristupa folderu (puna putanja iz /panel/folders i diska projekta).
     *
     * 1. folder_roles (globalno) — putanja iz panela + nasleđivanje od roditelja
     * 2. config/access-rules.php — rezerva ako nema zapisa u bazi
     * 3. nasleđivanje od roditelja — novi 3./4. nivo bez upisa u config ostaje otvoren
     *    istim ulogama koje vide roditelja
     */
    private function canAccessFolder($user, string $folderPath, Project $project = null): bool
    {
        if (!$user) {
            return false;
        }

        $folderPath = trim(str_replace('\\', '/', $folderPath), '/');
        if ($folderPath === '') {
            return true;
        }

        if (FolderConfigAccessResolver::userHasFullDocumentationAccess($user)) {
            return true;
        }

        $userRoleIds = $user->roles()->pluck('roles.id')->toArray();
        $userRoleNames = $user->roles()->pluck('name')->toArray();
        $pathKeys = $this->folderPathLookupKeys($folderPath);

        if ($this->folderRoleGrantedInDatabase($pathKeys, $userRoleIds, $userRoleNames)) {
            return true;
        }

        if ($this->financialFolderClosedForOpremaCoordinator($user, $folderPath, $userRoleNames)) {
            return false;
        }

        if ($this->folderAllowedByAccessRules($folderPath, $user)) {
            return true;
        }

        // Podfolder (3.+ nivo): ako vidiš roditelja, vidiš i ovaj folder — bez upisa u config/panel.
        // Računi i situacije ne prelaze sa „4.0 Izvođenje” na koordinatora opremanja.
        if ($this->financialFolderClosedForOpremaCoordinator($user, $folderPath, $userRoleNames)) {
            return false;
        }
        if (str_contains($folderPath, '/')) {
            $parent = trim(dirname($folderPath), '/\\');
            if ($parent !== '' && $parent !== '.' && $parent !== $folderPath) {
                return $this->canAccessFolder($user, $parent, $project);
            }
        }

        return false;
    }

    /** Putanje za uparivanje sa folder_roles (panel čuva punu putanju). */
    private function folderPathLookupKeys(string $folderPath): array
    {
        $folderPath = trim($folderPath, '/');
        $keys = [$folderPath, basename($folderPath)];
        $prefix = '';
        foreach (explode('/', $folderPath) as $segment) {
            $prefix = $prefix === '' ? $segment : $prefix . '/' . $segment;
            $keys[] = $prefix;
        }

        return array_values(array_unique($keys));
    }

    private function folderRoleGrantedInDatabase(array $pathKeys, array $userRoleIds, array $userRoleNames): bool
    {
        if ($userRoleIds !== []) {
            $hasRole = FolderRole::query()
                ->whereIn('path', $pathKeys)
                ->whereIn('role_id', $userRoleIds)
                ->exists();
            if ($hasRole) {
                return true;
            }
        }

        $folderRoleGroups = FolderRole::query()
            ->whereIn('path', $pathKeys)
            ->whereNotNull('role_group')
            ->pluck('role_group')
            ->unique();

        $accessRules = config('access-rules.access_rules', []);

        foreach ($folderRoleGroups as $roleGroup) {
            if (!isset($accessRules[$roleGroup])) {
                continue;
            }
            if ($this->userMatchesRuleRoles($accessRules[$roleGroup]['roles'], $userRoleNames)) {
                return true;
            }
        }

        return false;
    }

    private function userMatchesRuleRoles(array $requiredRoles, array $userRoleNames): bool
    {
        foreach ($requiredRoles as $requiredRole) {
            if (str_ends_with($requiredRole, '*')) {
                $rolePrefix = substr($requiredRole, 0, -1);
                foreach ($userRoleNames as $userRole) {
                    if (str_starts_with($userRole, $rolePrefix)) {
                        return true;
                    }
                }
            } elseif (in_array($requiredRole, $userRoleNames, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Koordinator opremanja vidi 4.0 Izvođenje. Računi, situacije i finansije ostaju
     * ulozi koja ih ima svojim pravilom ili upisom na folder.
     *
     * @param  list<string>  $userRoleNames
     */
    private function financialFolderClosedForOpremaCoordinator($user, string $folderPath, array $userRoleNames): bool
    {
        if (! $this->isFinancialDocumentationPath($folderPath) || ! $this->userHasOpremaCoordinatorRole($userRoleNames)) {
            return false;
        }

        foreach (config('access-rules.access_rules', []) as $rule) {
            $roles = is_array($rule['roles'] ?? null) ? $rule['roles'] : [];
            if (! $this->userMatchesRuleRoles($this->rolesExceptOpremaCoordinator($roles), $userRoleNames)) {
                continue;
            }
            foreach ($rule['folders'] ?? [] as $allowed) {
                if (FolderConfigAccessResolver::folderMatchesAllowed($folderPath, (string) $allowed)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @param  list<string>  $userRoleNames */
    private function userHasOpremaCoordinatorRole(array $userRoleNames): bool
    {
        $wanted = [
            'koordinator radova na gradilistu opremanje',
        ];
        foreach ($userRoleNames as $name) {
            $name = mb_strtolower(trim((string) $name));
            $name = strtr($name, ['š' => 's', 'č' => 'c', 'ć' => 'c', 'ž' => 'z', 'đ' => 'dj']);
            if (in_array($name, $wanted, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $roles
     * @return list<string>
     */
    private function rolesExceptOpremaCoordinator(array $roles): array
    {
        return array_values(array_filter($roles, function ($role) {
            return ! $this->userHasOpremaCoordinatorRole([(string) $role]);
        }));
    }

    private function isFinancialDocumentationPath(string $folderPath): bool
    {
        $folderPath = trim(str_replace('\\', '/', $folderPath), '/');
        if ($folderPath === '') {
            return false;
        }
        foreach (explode('/', $folderPath) as $segment) {
            $name = mb_strtolower($segment);
            $name = strtr($name, ['š' => 's', 'č' => 'c', 'ć' => 'c', 'ž' => 'z', 'đ' => 'dj']);
            if (str_contains($name, 'racun') || str_contains($name, 'situacij') || str_contains($name, 'finans')) {
                return true;
            }
        }

        return false;
    }

    private function folderAllowedByAccessRules(string $folderPath, $user): bool
    {
        $folderPath = trim($folderPath, '/');

        foreach (config('access-rules.access_rules', []) as $rule) {
            if (!$this->userMatchesRuleRoles($rule['roles'], $user->roles()->pluck('name')->toArray())) {
                continue;
            }

            foreach ($rule['folders'] as $allowed) {
                if (FolderConfigAccessResolver::folderMatchesAllowed($folderPath, (string) $allowed)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function getFileIdByName(Project $project, $fileName, $parentFolderName = null)
    {
        $parentFolderId = ProjectFolder::where('project_id', $project->id)
            ->where('folder_name', $parentFolderName)
            ->value('google_folder_id');

        if ($parentFolderId !== '') {

            // dd($parentFolderId);
        }
        try {
            $client = $this->getGoogleClient($project);
            $client->setClientId($project->google_client_id);
            $client->setClientSecret($project->google_client_secret);
            $client->fetchAccessTokenWithRefreshToken($project->google_refresh_token);

            $service = new GoogleServiceDrive($client);

            $query = "name = '{$fileName}' and trashed = false";
            if ($parentFolderId) {
                $query .= " and '{$parentFolderId}' in parents";
            }

            $files = $service->files->listFiles([
                'q' => $query,
                'fields' => 'files(id, name)'
            ]);

            if (count($files->getFiles()) > 0) {
                return $files->getFiles()[0]->id; // vrati ID prvog fajla koji se poklapa
            }

            return null; // fajl nije pronađen

        } catch (Exception $e) {
            $errorMessage = $e->getMessage();

            //Ako je fajl obrisan, pomeren ili ne postoji
            if (str_contains($errorMessage, 'File not found')) {
                Log::warning("Google Drive fajl nije pronađen: {$fileName}");
                return null;
            }

            // Ostale greške (npr. permissions, token expired)
            Log::error("Greška Google API: " . $errorMessage);
            return null;
        } catch (\Exception $e) {
            // Bilo koja druga (lokalna) greška
            Log::error("Neočekivana greška: " . $e->getMessage());
            return null;
        }
    }

    private function getAllFilesRecursively($disk, $project, $path = '')
    {
        $allFiles = collect();

        // Prvo dodaj fajlove iz trenutnog foldera
        $files = $disk->files($path);
        foreach ($files as $filePath) {
            $folderId = $path ?: $project->google_folder_id;
            $fileId = $this->getFileIdByName($project, basename($filePath), $folderId);

            $allFiles->push([
                'name' => basename($filePath),
                'path' => $filePath,
                'link' => $fileId ? ('https://drive.google.com/file/d/' . $fileId . '/view?usp=sharing') : null,
            ]);
        }

        // Zatim rekurzivno dodaj fajlove iz svih podfoldera
        $directories = $disk->directories($path);
        foreach ($directories as $dir) {
            $subPath = ltrim(($path ? $path . '/' : '') . basename($dir), '/');
            $subFiles = $this->getAllFilesRecursively($disk, $project, $subPath);
            $allFiles = $allFiles->merge($subFiles);
        }

        return $allFiles;
    }
     protected function getOrCreateGoogleFolderId(Project $project, string $path, bool $create = true): ?string
    {
        $path = trim($path, '/');

        if ($path === '') {
            return $project->google_folder_id ?? null;
        }

        $structure = StructureFolder::where('path', $path)->first();

        if ($structure) {
            $projectFolder = ProjectFolder::where('project_id', $project->id)
                ->where('structure_folder_id', $structure->id)
                ->first();

            $googleId = $projectFolder->google_folder_id ?? null;
            if ($googleId) {
                return $googleId;
            }
        }

        try {
            $googleAuth = app()->make(GoogleAuthController::class);
            $drive = $googleAuth->getDriveServiceForProject($project);
            if (! $drive) {
                Log::warning('Drive service not available for project', ['project_id' => $project->id]);
                return null;
            }

            $segments = array_filter(explode('/', $path), fn($s) => strlen(trim($s)) > 0);
            $parentId = $project->google_folder_id ?? 'root';

            foreach ($segments as $seg) {
                $q = sprintf(
                    "name = '%s' and mimeType = 'application/vnd.google-apps.folder' and '%s' in parents and trashed = false",
                    addslashes($seg),
                    $parentId
                );

                $resp = $drive->files->listFiles(['q' => $q, 'fields' => 'files(id,name)']);
                $files = $resp->getFiles();
                $file = $files[0] ?? null;

                if ($file) {
                    $parentId = $file->getId();
                } elseif ($create) {
                    $meta = new DriveFile();
                    $meta->setName($seg);
                    $meta->setMimeType('application/vnd.google-apps.folder');
                    $meta->setParents([$parentId]);
                    $created = $drive->files->create($meta, ['fields' => 'id']);
                    $parentId = $created->id;
                } else {
                    return null;
                }
            }

            $googleId = $parentId;

            // Mapiraj u bazu samo ako postoji structure zapis (novi ad-hoc folderi i dalje rade preko Drive ID-a).
            if ($structure) {
                ProjectFolder::updateOrCreate(
                    ['project_id' => $project->id, 'structure_folder_id' => $structure->id],
                    ['google_folder_id' => $googleId, 'folder_name' => $structure->name]
                );
            }

            Log::debug('Mapped google folder id', ['project_id' => $project->id, 'path' => $path, 'google_id' => $googleId]);

            return $googleId;
        } catch (Exception $e) {
            Log::warning('getOrCreateGoogleFolderId failed', ['error' => $e->getMessage(), 'project_id' => $project->id, 'path' => $path]);
            return null;
        }
    }
}
