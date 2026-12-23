<?php

namespace App\Http\Controllers\Dinamika;

use App\Exports\DinamikaIzvodjenjaExport;
use App\Exports\DinamikaTemplateExport;
use App\Http\Controllers\Controller;
use App\Models\DinamikaIzvodjenja;
use App\Models\DinamikaStavkaChange;
use App\Services\Dinamika\DinamikaStavkaChangeLogger;
use App\Services\Dinamika\DinamikaZavisnostLinker;
use App\Services\Dinamika\DinamikaDelayImpactService;
use App\Services\Dinamika\DinamikaPlanLinkFromPreviousVersion;
use App\Services\Dinamika\DinamikaRealizacijaKasnjenjeNotifier;
use App\Models\Kategorije\GrupaRadova;
use App\Models\User;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\Project;
use App\Models\Tender;
use App\Support\DinamikaCascadeShiftNotice;
use App\Support\LocalizedNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class DinamikaIzvodjenjaController extends Controller
{
    private function changeLogger(): DinamikaStavkaChangeLogger
    {
        return app(DinamikaStavkaChangeLogger::class);
    }

    private function hasWbsKodColumn(): bool
    {
        static $hasColumn = null;
        if ($hasColumn === null) {
            $hasColumn = Schema::hasColumn('dinamika_izvodjenjas', 'wbs_kod');
        }

        return $hasColumn;
    }

    private function rebuildZavisnosti(int $projectId, int $verzija): void
    {
        if ($projectId <= 0 || $verzija <= 0) {
            return;
        }
        if (! Schema::hasTable('dinamika_zavisnosti')) {
            return;
        }
        try {
            app(DinamikaZavisnostLinker::class)->rebuildForVersion($projectId, $verzija);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function assertUniqueMspId(int $projectId, int $verzija, mixed $mspId, ?int $exceptId = null): void
    {
        if (! Schema::hasColumn('dinamika_izvodjenjas', 'msp_id')) {
            return;
        }
        if ($mspId === null || $mspId === '') {
            return;
        }
        $mspId = (int) $mspId;
        if ($mspId <= 0) {
            return;
        }
        $q = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->where('msp_id', $mspId);
        if ($exceptId) {
            $q->where('id', '!=', $exceptId);
        }
        if ($q->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'msp_id' => 'Ovaj MS Project ID (kolona id) već postoji u ovoj verziji dinamike.',
            ]);
        }
    }

    private function mspIdTaken(int $projectId, int $verzija, int $mspId, ?int $exceptId = null): bool
    {
        if ($mspId <= 0 || ! Schema::hasColumn('dinamika_izvodjenjas', 'msp_id')) {
            return false;
        }

        $q = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->where('msp_id', $mspId);
        if ($exceptId) {
            $q->where('id', '!=', $exceptId);
        }

        return $q->exists();
    }

    /**
     * @param  list<string>  $fields
     */
    private function normalizeLocalizedNumericInputs(Request $request, array $fields): void
    {
        $merge = [];
        foreach ($fields as $field) {
            if (! $request->filled($field)) {
                continue;
            }
            $parsed = LocalizedNumber::parse($request->input($field));
            if ($parsed !== null) {
                $merge[$field] = $parsed;
            }
        }
        if ($merge !== []) {
            $request->merge($merge);
        }
    }

    /**
     * Check if user can edit dinamika (admin or koordinator projekta)
     */
    private function canEdit()
    {
        return auth()->user()->hasAnyRole([
            'admin',
            'superadmin',
            'Koordinator projekta',
            'Plan i analiza',
            'Plan i anlaiza',
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Menadžer gradilišne dokumentacije',
            'Menadzer gradilisne dokumentacije',
        ]);
    }

    /**
     * Kategorije i WBS kod u tabeli vide samo admin i Plan i analiza.
     */
    private function canSeeWbs(): bool
    {
        return auth()->user()->hasAnyRole([
            'admin',
            'superadmin',
            'Plan i analiza',
            'Plan i anlaiza',
        ]);
    }

    /**
     * Kolona Akcije: editori (uključujući Koordinatora) + referent za ponudu investitoru.
     */
    /**
     * Spatie throws when any named role is missing. Keep only roles that exist.
     *
     * @param  list<string>  $names
     */
    private function usersWithExistingRoles(array $names)
    {
        $existing = \Spatie\Permission\Models\Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $names)
            ->pluck('name')
            ->all();

        if ($existing === []) {
            return collect();
        }

        return User::role($existing)->get();
    }

    private function canSeeActions(): bool
    {
        return $this->canEdit()
            || auth()->user()->hasAnyRole([
                'Koordinator projekta',
                'Project Manager',
                'Referent tehnicke pripreme',
                'Referent tehničke pripreme',
            ]);
    }

    /**
     * Pošalji obaveštenje Referentu tehničke pripreme da na stavci dinamike
     * postoji "Dopunska ponuda" za koju treba poslati ponudu Investitoru.
     */
    private function notifyReferentDopunskaPonuda(DinamikaIzvodjenja $stavka): void
    {
        try {
            $project = $stavka->project ?: \App\Models\Project::find($stavka->project_id);
            if (!$project) {
                return;
            }

            $recipients = User::role([
                'Referent tehnicke pripreme',
                'Referent tehničke pripreme',
            ])->get();

            if ($recipients->isEmpty()) {
                return;
            }

            $recipients = \App\Support\NotificationSubscriptions::filterUsers(
                $recipients,
                \App\Notifications\DinamikaDopunskaPonudaNotification::class
            );

            $kreirao = auth()->user()->name ?? null;
            foreach ($recipients as $user) {
                try {
                    $user->notify(new \App\Notifications\DinamikaDopunskaPonudaNotification($project, $stavka, $kreirao));
                } catch (\Throwable $e) {
                    \Log::warning('Greška pri slanju notifikacije o dopunskoj ponudi: ' . $e->getMessage(), [
                        'dinamika_id' => $stavka->id,
                        'user_id' => $user->id,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('Greška pri pripremi notifikacije o dopunskoj ponudi: ' . $e->getMessage(), [
                'dinamika_id' => $stavka->id,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $delayImpact
     */
    private function notifyRealizacijaKasnjenje(DinamikaIzvodjenja $stavka, array $delayImpact = []): void
    {
        try {
            app(DinamikaRealizacijaKasnjenjeNotifier::class)->notifyStavka(
                $stavka,
                $delayImpact['latest_end'] ?? null,
                $delayImpact
            );
        } catch (\Throwable $e) {
            \Log::warning('Greška pri obaveštenju o kašnjenju realizacije dinamike: '.$e->getMessage(), [
                'dinamika_id' => $stavka->id,
            ]);
        }
    }

    private function laterDate(mixed $a, mixed $b): ?string
    {
        $da = null;
        $db = null;
        try {
            if ($a !== null && $a !== '') {
                $da = \Carbon\Carbon::parse($a)->startOfDay();
            }
        } catch (\Throwable) {
        }
        try {
            if ($b !== null && $b !== '') {
                $db = \Carbon\Carbon::parse($b)->startOfDay();
            }
        } catch (\Throwable) {
        }
        if ($da && $db) {
            return ($da->gte($db) ? $da : $db)->toDateString();
        }

        return $da?->toDateString() ?? $db?->toDateString();
    }

    /**
     * Check if user can view dinamika (rukovodioci and above)
     */
    private function canView()
    {
        return auth()->user()->hasAnyRole([
            'admin', 'superadmin',
            'Koordinator projekta', 'Project Manager',
            'direktor', 'izvrsni direktor', 'tehnicki direktor',
            'Rukovodilac službe tehnicke pripreme',
            'Rukovodilac službe nabavke',
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Menadžer gradilišne dokumentacije',
            'Menadzer gradilisne dokumentacije',
            'Plan i analiza',
            'Plan i anlaiza',
        ]);
    }

    private function canSetPin()
    {
        return auth()->user()->hasAnyRole(['admin', 'superadmin', 'Koordinator projekta', 'Project Manager']);
    }

    /**
     * Display manage view for dinamika for a given project and version
     */
    public function manage(Request $request, $projectId)
    {
        $project = Project::findOrFail($projectId);

        $canEdit = $this->canEdit();
        $canView = $this->canView();
        $canSeeWbs = $this->canSeeWbs();
        $canSeeKategorije = $canSeeWbs;
        $canSeeActions = $this->canSeeActions();
        $canSetPin = $this->canSetPin();

        // Available versions for this project
        $versions = DinamikaIzvodjenja::where('project_id', $projectId)
            ->orderBy('verzija_br', 'desc')
            ->pluck('verzija_br')
            ->unique()
            ->values()
            ->all();

        $latestVersion = !empty($versions) ? max($versions) : 0;

        // requested version via query param or default to latest
        $verzija = (int) $request->query('verzija', $latestVersion ?: 0);

        $highlightDinamikaId = (int) $request->query('dinamika_id', 0);
        if ($highlightDinamikaId > 0) {
            $hiRow = DinamikaIzvodjenja::where('project_id', $projectId)
                ->where('id', $highlightDinamikaId)
                ->first();
            if ($hiRow && (int) $hiRow->verzija_br !== $verzija) {
                $extra = array_filter([
                    'grupa_radova_id' => $request->query('grupa_radova_id'),
                    'vrsta_radova_id' => $request->query('vrsta_radova_id'),
                    'plan_od' => $request->query('plan_od'),
                    'plan_do' => $request->query('plan_do'),
                    'pretraga' => $request->query('pretraga'),
                    'sort_wbs' => $request->query('sort_wbs'),
                ], fn ($v) => $v !== null && $v !== '');

                return redirect()->route('dinamika.manage', array_merge([
                    'project' => $projectId,
                    'verzija' => (int) $hiRow->verzija_br,
                    'dinamika_id' => $highlightDinamikaId,
                ], $extra));
            }
        }

        // Filters (optional)
        $filterGrupa = $request->query('grupa_radova_id');
        $filterVrsta = $request->query('vrsta_radova_id');
        $filterPlanOd = $request->query('plan_od'); // YYYY-MM-DD
        $filterPlanDo = $request->query('plan_do'); // YYYY-MM-DD
        $filterPretraga = trim((string) $request->query('pretraga', ''));
        $sortWbs = strtolower((string) $request->query('sort_wbs', ''));
        if (!in_array($sortWbs, ['asc', 'desc'], true) || !$this->hasWbsKodColumn()) {
            $sortWbs = '';
        }
        $hasWbsKodColumn = $this->hasWbsKodColumn();

        // If user requested to create the first version via ?verzija=1&create=true
        if ($verzija === 1 && $request->query('create') == 'true') {
            $exists = DinamikaIzvodjenja::where('project_id', $projectId)
                ->where('verzija_br', 1)
                ->exists();
            if (! $exists) {
                // create a lightweight placeholder item to establish version 1 as draft
                $placeholder = DinamikaIzvodjenja::create([
                    'project_id' => $projectId,
                    'user_id' => auth()->id(),
                    'updated_by' => auth()->id(),
                    'sifra_ugovaranja' => null,
                    'opis_radova' => '(privremena stavka – slobodno obrišite)',
                    'verzija_br' => 1,
                    'status_verzije' => 'draft',
                ]);
                $this->changeLogger()->logCreated($placeholder, 'created', auth()->id());
                // refresh versions and latestVersion after creation
                $versions = DinamikaIzvodjenja::where('project_id', $projectId)
                    ->orderBy('verzija_br', 'desc')
                    ->pluck('verzija_br')
                    ->unique()
                    ->values()
                    ->all();
                $latestVersion = !empty($versions) ? max($versions) : 0;
            }
        }

        $dinamikaStavke = collect();
        $versionInfo = null;
        $isDraft = false;

        // Load lookup collections for the form
        $grupe = GrupaRadova::orderBy('sifra')->get();
        $vrste = VrstaRadova::orderBy('sifra')->get();
        $pozicije = PozicijaRadova::orderBy('sifra')->get();
        $podpozicije = PodpozicijaRadova::orderBy('naziv')->get();
        try {
            $planFiles = collect(Storage::disk('public')->files("dinamika-planovi/{$projectId}"))
                ->map(function ($path) {
                    return [
                        'name' => basename($path),
                        'url' => Storage::disk('public')->url($path),
                    ];
                })
                ->values();
        } catch (\Throwable $e) {
            $planFiles = collect();
        }

        if ($verzija > 0) {
            $with = ['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova', 'potvrdioUser', 'user', 'updatedBy', 'planUgovaranja.poslovniPartner', 'odobrenaListaPonuda'];
            if (Schema::hasTable('dinamika_zavisnosti')) {
                $with[] = 'predecessorLinks.fromDinamika';
                $with[] = 'successorLinks.toDinamika';
            }
            $dinamikaQuery = DinamikaIzvodjenja::where('project_id', $projectId)
                ->where('verzija_br', $verzija)
                ->with($with);

            if (!empty($filterGrupa)) {
                $dinamikaQuery->where('grupa_radova_id', $filterGrupa);
            }
            if (!empty($filterVrsta)) {
                $dinamikaQuery->where('vrsta_radova_id', $filterVrsta);
            }

            // Planned date range filter (expected behavior: within selected interval):
            // - plan_od: start date on/after plan_od
            // - plan_do: end date on/before plan_do
            if (!empty($filterPlanOd)) {
                $dinamikaQuery->where(function ($q) use ($filterPlanOd) {
                    $q->whereNull('pocetak_ir')->orWhereDate('pocetak_ir', '>=', $filterPlanOd);
                });
            }
            if (!empty($filterPlanDo)) {
                $dinamikaQuery->where(function ($q) use ($filterPlanDo) {
                    $q->whereNull('kraj_ir')->orWhereDate('kraj_ir', '<=', $filterPlanDo);
                });
            }

            if ($filterPretraga !== '') {
                $like = '%'.addcslashes($filterPretraga, '%_\\').'%';
                $dinamikaQuery->where(function ($q) use ($like, $hasWbsKodColumn) {
                    $q->where('opis_radova', 'like', $like);
                    if ($hasWbsKodColumn) {
                        $q->orWhere('wbs_kod', 'like', $like);
                    }
                    $q->orWhereHas('grupaRadova', function ($gq) use ($like) {
                            $gq->where('sifra', 'like', $like)->orWhere('naziv', 'like', $like);
                        })
                        ->orWhereHas('vrstaRadova', function ($vq) use ($like) {
                            $vq->where('sifra', 'like', $like)->orWhere('naziv', 'like', $like);
                        })
                        ->orWhereHas('pozicijaRadova', function ($pq) use ($like) {
                            $pq->where('sifra', 'like', $like)->orWhere('naziv', 'like', $like);
                        })
                        ->orWhereHas('podpozicijaRadova', function ($ppq) use ($like) {
                            $ppq->where('sifra', 'like', $like)->orWhere('naziv', 'like', $like);
                        });
                });
            }

            if ($sortWbs !== '' && $hasWbsKodColumn) {
                $dinamikaQuery
                    ->orderByRaw("CASE WHEN wbs_kod IS NULL OR TRIM(wbs_kod) = '' THEN 1 ELSE 0 END")
                    ->orderBy('wbs_kod', $sortWbs);
            }

            $dinamikaStavke = $dinamikaQuery
                ->orderBy('pocetak_ir')
                ->get();

            $versionInfo = DinamikaIzvodjenja::where('project_id', $projectId)
                ->where('verzija_br', $verzija)
                ->select('import_date', 'import_file_name', 'import_file_google_id')
                ->first();

            $isDraft = DinamikaIzvodjenja::where('project_id', $projectId)
                ->where('verzija_br', $verzija)
                ->where('status_verzije', 'draft')
                ->exists();
        }

        return view('dinamika.panel.manage', compact(
            'project', 'versions', 'verzija', 'latestVersion', 'versionInfo', 'dinamikaStavke', 'canEdit', 'canSeeWbs', 'canSeeKategorije', 'canSeeActions', 'isDraft',
            'grupe', 'vrste', 'pozicije', 'podpozicije', 'planFiles', 'canSetPin',
            'filterGrupa', 'filterVrsta', 'filterPlanOd', 'filterPlanDo', 'filterPretraga', 'highlightDinamikaId', 'sortWbs', 'hasWbsKodColumn'
        ));
    }

    /**
     * Index - redirect to projects list (placeholder)
     */
    public function index(Request $request)
    {
        // There is no global dinamika dashboard; redirect users to projects list
        return redirect()->route('projects.index');
    }

    /**
     * Uif (!$this->canEdit()) {

     * Update an existing dinamika item
     */
    public function update(Request $request, $projectId, $dinamikaId)
    {
        if (!$this->canEdit()) {
            abort(403, 'Nemate dozvolu za izmenu stavki dinamike.');
        }

        $dinamika = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('id', $dinamikaId)
            ->firstOrFail();

        if ($dinamika->isConfirmed()) {
            return back()->with('error', 'Ne možete menjati stavke potvrđene verzije. Kreirajte novu verziju za izmene.');
        }

        // Normalize localized numeric inputs before validation
        $this->normalizeLocalizedNumericInputs($request, [
            'planirana_vrednost_radova',
            'kolicina',
        ]);

        $request->validate(array_merge([
            'sifra_ugovaranja' => 'nullable|string|max:255',
            'grupa_radova_id' => 'required|exists:grupa_radovas,id',
            'vrsta_radova_id' => 'nullable|exists:vrsta_radovas,id',
            'pozicija_radova_id' => 'nullable|exists:pozicija_radovas,id',
            'podpozicija_radova_id' => 'nullable|exists:podpozicija_radovas,id',
            'opis_radova' => 'nullable|string',
            'napomene' => 'nullable|string',
            'dokument_izmene' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:1048576',
            'lokacija_na_objektu_opis' => 'nullable|string',
            'lokacija_na_objektu_slika' => 'nullable|string|max:1024',
            'lokacija_plan_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:20480',
            'lokacija_pin_x' => 'nullable|numeric',
            'lokacija_pin_y' => 'nullable|numeric',
            'pocetak_ir' => 'nullable|date',
            'kraj_ir' => 'nullable|date',
            'trajanje' => 'nullable|string|max:255',
            'msp_id' => 'nullable|integer|min:1',
            'prethodnici' => 'nullable|string',
            'naslednici' => 'nullable|string',
            'realni_pocetak' => 'nullable|date',
            'realni_kraj' => 'nullable|date',
            'status_aktivnosti' => 'nullable|string|max:255',
            'label' => 'nullable|string|in:kriticna,stop|max:20',
            'akvizacioni_trosak' => 'nullable|boolean',
            'planirana_vrednost_radova' => 'nullable|numeric',
            'jedinica_mere' => 'nullable|string|max:50',
            'kolicina' => 'nullable|numeric',
            'dopunska_ponuda' => 'nullable|boolean',
        ], $this->hasWbsKodColumn() ? ['wbs_kod' => 'nullable|string|max:100'] : []));

        $this->assertUniqueMspId((int) $projectId, (int) $dinamika->verzija_br, $request->msp_id, (int) $dinamika->id);

        // NOVO PRAVILO: dinamika se ne uparuje automatski na PlanUgovaranja.
        // Uparivanje se radi ručno kroz "Plan podugovaranja po fazama".
        $planUgovaranjaId = $dinamika->plan_ugovaranja_id;
        $odobrenaListaPonudaId = $dinamika->odobrena_lista_ponuda_id;

        $lokacijaSlika = $request->filled('lokacija_na_objektu_slika')
            ? $request->lokacija_na_objektu_slika
            : $dinamika->lokacija_na_objektu_slika;
        if ($request->hasFile('lokacija_plan_file')) {
            $path = $request->file('lokacija_plan_file')->store("dinamika-planovi/{$projectId}", 'public');
            $lokacijaSlika = Storage::disk('public')->url($path);
        }

        $dokumentIzmenePath = $dinamika->dokument_izmene_path;
        if ($request->hasFile('dokument_izmene')) {
            $path = $request->file('dokument_izmene')->store("dinamika-izmene/{$projectId}/{$dinamikaId}", 'public');
            $dokumentIzmenePath = Storage::disk('public')->url($path);
        }

        $prevDopunska = (bool) $dinamika->dopunska_ponuda;
        $newDopunska = $request->boolean('dopunska_ponuda');

        $beforeAttributes = $this->changeLogger()->captureAttributes($dinamika);

        if (! $request->filled('realni_kraj') && $request->filled('realni_pocetak')) {
            $inferredKraj = $this->changeLogger()->inferRealEndFromDuration(
                $request->realni_pocetak,
                $request->realni_kraj,
                [
                    'pocetak_ir' => $request->pocetak_ir ?: ($beforeAttributes['pocetak_ir'] ?? null),
                    'kraj_ir' => $request->kraj_ir ?: ($beforeAttributes['kraj_ir'] ?? null),
                    'trajanje' => $request->trajanje ?: ($beforeAttributes['trajanje'] ?? null),
                ]
            );
            if ($inferredKraj) {
                $request->merge(['realni_kraj' => $inferredKraj]);
            }
        }

        // Dopunska: realni_pocetak sidro → pomeri planirane datume za Δ dana
        $dopunskaShift = $this->changeLogger()->applyDopunskaRealStartShift(
            $newDopunska,
            $beforeAttributes,
            [
                'realni_pocetak' => $request->realni_pocetak,
                'pocetak_ir' => $request->pocetak_ir,
                'kraj_ir' => $request->kraj_ir,
                'realni_kraj' => $request->realni_kraj,
            ]
        );
        $effectivePocetakIr = $dopunskaShift['pocetak_ir'] ?? $request->pocetak_ir;
        $effectiveKrajIr = $dopunskaShift['kraj_ir'] ?? $request->kraj_ir;
        $effectiveRealniKraj = $dopunskaShift['realni_kraj'] ?? $request->realni_kraj;

        $impactStart = $this->laterDate($request->realni_pocetak, $effectivePocetakIr);
        $impactEnd = $this->laterDate($effectiveRealniKraj, $effectiveKrajIr);
        $delayImpact = ['affected' => [], 'latest_end' => null];
        try {
            $delayImpact = app(DinamikaDelayImpactService::class)->preview(
                $dinamika,
                $impactStart,
                $impactEnd
            );
        } catch (\Throwable $e) {
            \Log::warning('Dinamika: preview uticaja kašnjenja nije uspeo', [
                'dinamika_id' => $dinamika->id,
                'error' => $e->getMessage(),
            ]);
        }

        $dateShiftAttrs = $this->changeLogger()->applyDateShiftTracking(
            $dinamika,
            $beforeAttributes,
            [
                'pocetak_ir' => $effectivePocetakIr,
                'kraj_ir' => $effectiveKrajIr,
                'realni_pocetak' => $request->realni_pocetak,
                'realni_kraj' => $effectiveRealniKraj,
            ],
            $request->napomene
        );
        if (!Schema::hasColumn('dinamika_izvodjenjas', 'pomereno_pocetak_ir')) {
            unset(
                $dateShiftAttrs['pomereno_pocetak_ir'],
                $dateShiftAttrs['pomereno_kraj_ir'],
                $dateShiftAttrs['pomereno_realni_pocetak'],
                $dateShiftAttrs['pomereno_realni_kraj']
            );
        }

        $dinamika->update(array_merge([
            'sifra_ugovaranja' => $request->sifra_ugovaranja,
            'plan_ugovaranja_id' => $planUgovaranjaId,
            'grupa_radova_id' => $request->grupa_radova_id,
            'vrsta_radova_id' => $request->vrsta_radova_id,
            'pozicija_radova_id' => $request->pozicija_radova_id,
            'podpozicija_radova_id' => $request->podpozicija_radova_id,
            'opis_radova' => $request->opis_radova,
            'napomene' => $dateShiftAttrs['napomene'] ?? $request->napomene,
            'dokument_izmene_path' => $dokumentIzmenePath,
            'lokacija_na_objektu_opis' => $request->exists('lokacija_na_objektu_opis')
                ? $request->lokacija_na_objektu_opis
                : $dinamika->lokacija_na_objektu_opis,
            'lokacija_na_objektu_slika' => $lokacijaSlika,
            'lokacija_pin_x' => $request->exists('lokacija_pin_x')
                ? $request->lokacija_pin_x
                : $dinamika->lokacija_pin_x,
            'lokacija_pin_y' => $request->exists('lokacija_pin_y')
                ? $request->lokacija_pin_y
                : $dinamika->lokacija_pin_y,
            'pocetak_ir' => $effectivePocetakIr,
            'kraj_ir' => $effectiveKrajIr,
            'trajanje' => $request->trajanje,
            ...(Schema::hasColumn('dinamika_izvodjenjas', 'msp_id') ? ['msp_id' => $request->filled('msp_id') ? (int) $request->msp_id : null] : []),
            'prethodnici' => $request->prethodnici,
            'naslednici' => $request->naslednici,
            'realni_pocetak' => $request->realni_pocetak,
            'realni_kraj' => $effectiveRealniKraj,
            'status_aktivnosti' => $request->status_aktivnosti,
            'label' => $request->label,
            ...(Schema::hasColumn('dinamika_izvodjenjas', 'akvizacioni_trosak')
                ? ['akvizacioni_trosak' => $request->boolean('akvizacioni_trosak')]
                : []),
            'planirana_vrednost_radova' => $request->planirana_vrednost_radova,
            'jedinica_mere' => $request->jedinica_mere,
            'kolicina' => $request->kolicina,
            'dopunska_ponuda' => $newDopunska,
            'updated_by' => auth()->id(),
            'odobrena_lista_ponuda_id' => $odobrenaListaPonudaId,
            'is_changed' => true,
        ], $dateShiftAttrs));

        $dinamika->refresh();
        $this->changeLogger()->logUpdated($dinamika, $beforeAttributes, auth()->id());

        // Obavesti Referenta tehničke pripreme kad se "Dopunska ponuda" tek označi (false → true)
        if (!$prevDopunska && $newDopunska) {
            $this->notifyReferentDopunskaPonuda($dinamika);
        }

        $this->rebuildZavisnosti((int) $projectId, (int) $dinamika->verzija_br);

        if (! empty($delayImpact['affected'])) {
            try {
                app(DinamikaDelayImpactService::class)->applyAffectedPlanDates(
                    $delayImpact['affected'],
                    auth()->id()
                );
            } catch (\Throwable $e) {
                \Log::warning('Dinamika: pomeranje naslednih aktivnosti nije uspelo', [
                    'dinamika_id' => $dinamika->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->notifyRealizacijaKasnjenje($dinamika, $delayImpact);

        $cascadeIzmene = [];
        if ((int) ($delayImpact['start_delay_days'] ?? 0) > 0) {
            $cascadeIzmene = DinamikaCascadeShiftNotice::withGanttUrls(
                DinamikaCascadeShiftNotice::izmene([
                    'id' => $dinamika->id,
                    'sifra' => $dinamika->sifra,
                    'opis' => $dinamika->opis_radova,
                    'plan_ugovaranja_id' => $dinamika->plan_ugovaranja_id,
                    'realni_pocetak' => $dinamika->realni_pocetak,
                    'realni_kraj' => $dinamika->realni_kraj,
                ], $delayImpact),
                (int) $projectId
            );
        }

        return redirect()
            ->route('dinamika.manage', ['project' => $projectId, 'verzija' => $dinamika->verzija_br])
            ->with('success', 'Stavka dinamike uspešno ažurirana!')
            ->with('dinamika_cascade', $cascadeIzmene);
    }

    /**
     * Preview which successors would be delayed if realization dates are late.
     */
    public function delayImpact(Request $request, $projectId, $dinamikaId)
    {
        if (! $this->canEdit()) {
            abort(403, 'Nemate dozvolu za pregled uticaja kašnjenja.');
        }

        $dinamika = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('id', $dinamikaId)
            ->firstOrFail();

        $realStart = $request->input('realni_pocetak');
        $realEnd = $request->input('realni_kraj');
        if (! filled($realEnd) && filled($realStart)) {
            $realEnd = $this->changeLogger()->inferRealEndFromDuration(
                $realStart,
                $realEnd,
                [
                    'pocetak_ir' => $dinamika->pocetak_ir,
                    'kraj_ir' => $dinamika->kraj_ir,
                    'trajanje' => $dinamika->trajanje,
                ]
            );
        }

        $impact = app(DinamikaDelayImpactService::class)->preview(
            $dinamika,
            $realStart,
            $realEnd
        );

        return response()->json(['ok' => true] + $impact);
    }

    /**
     * Store a new dinamika item
     */
    public function store(Request $request, $projectId)
    {
        if (!$this->canEdit()) {
            abort(403, 'Nemate dozvolu za dodavanje stavki dinamike.');
        }

        // Normalize localized numeric inputs before validation
        $this->normalizeLocalizedNumericInputs($request, [
            'planirana_vrednost_radova',
            'kolicina',
        ]);

        if (! $request->filled('opis_radova') && $request->filled('kategorija_q')) {
            $request->merge([
                'opis_radova' => trim((string) $request->input('kategorija_q')),
            ]);
        }

        $request->validate(array_merge([
            'sifra_ugovaranja' => 'nullable|string|max:255',
            'grupa_radova_id' => 'required|exists:grupa_radovas,id',
            'vrsta_radova_id' => 'nullable|exists:vrsta_radovas,id',
            'pozicija_radova_id' => 'nullable|exists:pozicija_radovas,id',
            'podpozicija_radova_id' => 'nullable|exists:podpozicija_radovas,id',
            'opis_radova' => 'required|string|min:1',
            'napomene' => 'nullable|string',
            'lokacija_na_objektu_opis' => 'nullable|string',
            'lokacija_na_objektu_slika' => 'nullable|string|max:1024',
            'lokacija_plan_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:20480',
            'lokacija_pin_x' => 'nullable|numeric',
            'lokacija_pin_y' => 'nullable|numeric',
            'pocetak_ir' => 'nullable|date',
            'kraj_ir' => 'nullable|date',
            'trajanje' => 'nullable|string|max:255',
            'msp_id' => 'nullable|integer|min:1',
            'prethodnici' => 'nullable|string',
            'naslednici' => 'nullable|string',
            'realni_pocetak' => 'nullable|date',
            'realni_kraj' => 'nullable|date',
            'status_aktivnosti' => 'nullable|string|max:255',
            'planirana_vrednost_radova' => 'nullable|numeric',
            'jedinica_mere' => 'nullable|string|max:50',
            'kolicina' => 'nullable|numeric',
            'dopunska_ponuda' => 'nullable|boolean',
            'verzija_br' => 'required|integer|min:1'
        ], $this->hasWbsKodColumn() ? ['wbs_kod' => 'nullable|string|max:100'] : []), [
            'opis_radova.required' => 'Upišite opis radova. Pretraga kategorija ne čuva stavku.',
            'grupa_radova_id.required' => 'Izaberite grupu radova.',
        ]);

        // A copied line already owns msp_id 1. A manual add must not fail because
        // the browser or the user reused that number; the linker assigns a free one.
        if ($request->filled('msp_id') && $this->mspIdTaken((int) $projectId, (int) $request->verzija_br, (int) $request->msp_id)) {
            $request->merge(['msp_id' => null]);
        }

        $versionConfirmed = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', (int) $request->verzija_br)
            ->where('status_verzije', 'confirmed')
            ->exists();
        if ($versionConfirmed) {
            return redirect()
                ->route('dinamika.manage', ['project' => $projectId, 'verzija' => (int) $request->verzija_br])
                ->with('error', 'Ne možete dodavati stavke potvrđene verzije. Kreirajte novu verziju, pa Dodaj stavku.');
        }

        // NOVO PRAVILO: dinamika se ne uparuje automatski na PlanUgovaranja.
        $planUgovaranjaId = null;
        $odobrenaListaPonudaId = null;

        $lokacijaSlika = $request->lokacija_na_objektu_slika;
        if ($request->hasFile('lokacija_plan_file')) {
            $path = $request->file('lokacija_plan_file')->store("dinamika-planovi/{$projectId}", 'public');
            $lokacijaSlika = Storage::disk('public')->url($path);
        }

        $isDopunska = $request->boolean('dopunska_ponuda');

        if (! $request->filled('realni_kraj') && $request->filled('realni_pocetak')) {
            $inferredKraj = $this->changeLogger()->inferRealEndFromDuration(
                $request->realni_pocetak,
                $request->realni_kraj,
                [
                    'pocetak_ir' => $request->pocetak_ir,
                    'kraj_ir' => $request->kraj_ir,
                    'trajanje' => $request->trajanje,
                ]
            );
            if ($inferredKraj) {
                $request->merge(['realni_kraj' => $inferredKraj]);
            }
        }

        // Kreiranje dopunske sa realnim početkom: pomeri planirane datume odmah
        // (beforeAttributes: plan iz request-a, realni_pocetak null → Δ = real − plan)
        $dopunskaShift = [];
        if ($isDopunska && $request->filled('realni_pocetak') && $request->filled('pocetak_ir')) {
            $dopunskaShift = $this->changeLogger()->applyDopunskaRealStartShift(
                true,
                [
                    'pocetak_ir' => $request->pocetak_ir,
                    'kraj_ir' => $request->kraj_ir,
                    'realni_pocetak' => null,
                    'realni_kraj' => $request->realni_kraj,
                ],
                [
                    'realni_pocetak' => $request->realni_pocetak,
                    'pocetak_ir' => $request->pocetak_ir,
                    'kraj_ir' => $request->kraj_ir,
                    'realni_kraj' => $request->realni_kraj,
                ]
            );
        }

        $din = DinamikaIzvodjenja::create(array_merge([
            'project_id' => $projectId,
            'user_id' => auth()->id(),
            'updated_by' => auth()->id(),
            'sifra_ugovaranja' => $request->sifra_ugovaranja,
            'plan_ugovaranja_id' => $planUgovaranjaId,
            'grupa_radova_id' => $request->grupa_radova_id,
            'vrsta_radova_id' => $request->vrsta_radova_id,
            'pozicija_radova_id' => $request->pozicija_radova_id,
            'podpozicija_radova_id' => $request->podpozicija_radova_id,
            'opis_radova' => $request->opis_radova,
            'napomene' => $request->napomene,
            'lokacija_na_objektu_opis' => $request->lokacija_na_objektu_opis,
            'lokacija_na_objektu_slika' => $lokacijaSlika,
            'lokacija_pin_x' => $request->lokacija_pin_x,
            'lokacija_pin_y' => $request->lokacija_pin_y,
            'pocetak_ir' => $dopunskaShift['pocetak_ir'] ?? $request->pocetak_ir,
            'kraj_ir' => $dopunskaShift['kraj_ir'] ?? $request->kraj_ir,
            'trajanje' => $request->trajanje,
            ...(Schema::hasColumn('dinamika_izvodjenjas', 'msp_id') ? ['msp_id' => $request->filled('msp_id') ? (int) $request->msp_id : null] : []),
            'prethodnici' => $request->prethodnici,
            'naslednici' => $request->naslednici,
            'realni_pocetak' => $request->realni_pocetak,
            'realni_kraj' => $dopunskaShift['realni_kraj'] ?? $request->realni_kraj,
            'status_aktivnosti' => $request->status_aktivnosti,
            'planirana_vrednost_radova' => $request->planirana_vrednost_radova,
            'jedinica_mere' => $request->jedinica_mere,
            'kolicina' => $request->kolicina,
            'dopunska_ponuda' => $isDopunska,
            'verzija_br' => $request->verzija_br,
            'status_verzije' => 'draft',
            'tip_verzije' => 'manual',
            'odobrena_lista_ponuda_id' => $odobrenaListaPonudaId,
            'is_changed' => true,
        ], ($this->hasWbsKodColumn() && $this->canSeeWbs()) ? ['wbs_kod' => $request->wbs_kod] : []));

        $this->changeLogger()->logCreated($din, 'created', auth()->id());

        if ($din->dopunska_ponuda) {
            $this->notifyReferentDopunskaPonuda($din);
        }

        $this->rebuildZavisnosti((int) $projectId, (int) $din->verzija_br);
        $this->notifyRealizacijaKasnjenje($din);

        return redirect()->route('dinamika.manage', ['project' => $projectId, 'verzija' => $din->verzija_br])
            ->with('success', 'Stavka dinamike je dodata.');
    }

    /**
     * Delete a dinamika item
     */
    public function destroy($projectId, $dinamikaId)
    {
        if (!$this->canEdit()) {
            abort(403, 'Nemate dozvolu za brisanje stavki dinamike.');
        }

        $dinamika = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('id', $dinamikaId)
            ->firstOrFail();

        if ($dinamika->isConfirmed()) {
            return back()->with('error', 'Ne možete brisati stavke potvrđene verzije. Kreirajte novu verziju za izmene.');
        }
        
        $verzija = $dinamika->verzija_br;
        $this->changeLogger()->log($dinamika, 'deleted', [], auth()->id());
        $dinamika->delete();

        $this->rebuildZavisnosti((int) $projectId, (int) $verzija);

        return redirect()
            ->route('dinamika.manage', ['project' => $projectId, 'verzija' => $verzija])
            ->with('success', 'Stavka dinamike uspešno obrisana!');
    }

    /**
     * Return a JSON diff between a stavka and its copied_from stavka (if any).
     */
    public function diff(Request $request, $projectId, $dinamikaId)
    {
        if (!$this->canView()) {
            abort(403, 'Nemate dozvolu za pregled razlika stavki dinamike.');
        }

        $current = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('id', $dinamikaId)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova'])
            ->firstOrFail();

        if (empty($current->copied_from_id)) {
            return response()->json([
                'ok' => false,
                'message' => 'Stavka nema copied_from_id (nije kopirana iz prethodne verzije).',
            ], 422);
        }

        $previous = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('id', $current->copied_from_id)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova'])
            ->first();

        if (!$previous) {
            return response()->json([
                'ok' => false,
                'message' => 'Prethodna stavka (copied_from_id) nije pronađena.',
            ], 404);
        }

        $fmtDate = function ($d) {
            if (empty($d)) return null;
            try { return \Carbon\Carbon::parse($d)->format('d.m.Y'); } catch (\Throwable $e) { return (string) $d; }
        };

        $fields = [
            'sifra_ugovaranja' => 'Šifra ugovaranja',
            'wbs_kod' => 'WBS kod',
            'grupa' => 'Grupa radova',
            'vrsta' => 'Vrsta radova',
            'pozicija' => 'Pozicija radova',
            'podpozicija' => 'Podpozicija',
            'opis_radova' => 'Opis radova',
            'napomene' => 'Napomene',
            'lokacija_na_objektu_opis' => 'Lokacija na objektu (opis)',
            'lokacija_na_objektu_slika' => 'Lokacija na objektu (slika/planski link)',
            'lokacija_pin_x' => 'Pin X',
            'lokacija_pin_y' => 'Pin Y',
            'pocetak_ir' => 'Početak IR',
            'kraj_ir' => 'Kraj IR',
            'trajanje' => 'Trajanje',
            'msp_id' => 'MS Project ID',
            'prethodnici' => 'Prethodne aktivnosti',
            'naslednici' => 'Nasledne aktivnosti',
            'realni_pocetak' => 'Realni početak',
            'realni_kraj' => 'Realni kraj',
            'status_aktivnosti' => 'Status aktivnosti',
            'label' => 'Label (kritična / STOP)',
            'jedinica_mere' => 'Jedinica mere',
            'kolicina' => 'Količina',
            'planirana_vrednost_radova' => 'Planirana vrednost',
        ];

        $extract = function (DinamikaIzvodjenja $x) use ($fmtDate) {
            return [
                'id' => $x->id,
                'verzija_br' => $x->verzija_br,
                'sifra_ugovaranja' => $x->sifra_ugovaranja,
                'wbs_kod' => $x->wbs_kod,
                'grupa' => $x->grupaRadova ? ($x->grupaRadova->sifra . ' - ' . $x->grupaRadova->naziv) : null,
                'vrsta' => $x->vrstaRadova ? ($x->vrstaRadova->sifra . ' - ' . $x->vrstaRadova->naziv) : null,
                'pozicija' => $x->pozicijaRadova ? ($x->pozicijaRadova->sifra . ' - ' . $x->pozicijaRadova->naziv) : null,
                'podpozicija' => $x->podpozicijaRadova ? $x->podpozicijaRadova->naziv : null,
                'opis_radova' => $x->opis_radova,
                'napomene' => $x->napomene,
                'lokacija_na_objektu_opis' => $x->lokacija_na_objektu_opis,
                'lokacija_na_objektu_slika' => $x->lokacija_na_objektu_slika,
                'lokacija_pin_x' => $x->lokacija_pin_x !== null ? (string) $x->lokacija_pin_x : null,
                'lokacija_pin_y' => $x->lokacija_pin_y !== null ? (string) $x->lokacija_pin_y : null,
                'pocetak_ir' => $fmtDate($x->pocetak_ir),
                'kraj_ir' => $fmtDate($x->kraj_ir),
                'trajanje' => $x->trajanje,
                'msp_id' => $x->msp_id,
                'prethodnici' => $x->prethodnici,
                'naslednici' => $x->naslednici,
                'realni_pocetak' => $fmtDate($x->realni_pocetak),
                'realni_kraj' => $fmtDate($x->realni_kraj),
                'status_aktivnosti' => $x->status_aktivnosti,
                'label' => DinamikaStavkaChangeLogger::labelDisplay($x->label),
                'jedinica_mere' => $x->jedinica_mere,
                'kolicina' => $x->kolicina !== null ? (string) $x->kolicina : null,
                'planirana_vrednost_radova' => $x->planirana_vrednost_radova !== null ? (string) $x->planirana_vrednost_radova : null,
            ];
        };

        $prevArr = $extract($previous);
        $curArr = $extract($current);

        $diffs = [];
        foreach (array_keys($fields) as $k) {
            $a = $prevArr[$k] ?? null;
            $b = $curArr[$k] ?? null;
            if ((string)($a ?? '') !== (string)($b ?? '')) {
                $diffs[] = [
                    'key' => $k,
                    'label' => $fields[$k],
                    'old' => $a,
                    'new' => $b,
                ];
            }
        }

        return response()->json([
            'ok' => true,
            'previous' => [
                'id' => $previous->id,
                'verzija_br' => $previous->verzija_br,
            ],
            'current' => [
                'id' => $current->id,
                'verzija_br' => $current->verzija_br,
            ],
            'diffs' => $diffs,
        ]);
    }

    /**
     * Prepoznaj stavke poslednje verzije u prethodnoj i prenesi veze sa planom podugovaranja.
     */
    public function relinkPlanFromPrevious(Request $request, $projectId)
    {
        if (! $this->canEdit()) {
            abort(403, 'Nemate dozvolu za povezivanje stavki dinamike sa planom.');
        }

        Project::findOrFail($projectId);
        $to = (int) $request->input('verzija', 0) ?: null;
        $from = (int) $request->input('from_verzija', 0) ?: null;
        $result = app(DinamikaPlanLinkFromPreviousVersion::class)->relink((int) $projectId, $to, $from);

        $msg = 'Povezivanje sa planom iz verzije '.$result['from']
            .' na verziju '.$result['to'].': prepoznato '.$result['matched']
            .', preneto '.$result['linked'].' veza'
            .', već bilo povezano '.$result['skipped']
            .', nije prepoznato '.$result['unmatched'].'.';

        $flash = $result['unmatched'] > 0 && $result['linked'] === 0 ? 'warning' : 'success';

        return redirect()->back()->with($flash, $msg);
    }

    /**
     * Create a new version based on existing one
     */
    public function createNewVersion(Request $request, $projectId)
    {
        if (!$this->canEdit()) {
            abort(403, 'Nemate dozvolu za kreiranje novih verzija dinamike.');
        }

        $currentVersion = $request->input('current_version');
        $updatePlanUgovaranja = $request->input('update_plan_ugovaranja', false);
        
        // Get latest version number
        $latestVersion = DinamikaIzvodjenja::where('project_id', $projectId)
            ->orderBy('verzija_br', 'desc')
            ->value('verzija_br') ?? 0;
        
        $newVersion = $latestVersion + 1;
        
        // Copy all items from current version to new version
        $stavke = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $currentVersion)
            ->get();
        $now = now();
        $userId = auth()->id();
        $rows = [];
        foreach ($stavke as $stavka) {
            $rows[] = array_merge([
                'project_id' => $stavka->project_id,
                'tender_id' => $stavka->tender_id ?: null,
                'user_id' => $userId,
                'updated_by' => $userId,
                'sifra_ugovaranja' => $stavka->sifra_ugovaranja,
                'plan_ugovaranja_id' => $stavka->plan_ugovaranja_id,
                'grupa_radova_id' => $stavka->grupa_radova_id,
                'vrsta_radova_id' => $stavka->vrsta_radova_id,
                'pozicija_radova_id' => $stavka->pozicija_radova_id,
                'podpozicija_radova_id' => $stavka->podpozicija_radova_id,
                'opis_radova' => $stavka->opis_radova,
                'napomene' => $stavka->napomene,
                'lokacija_na_objektu_opis' => $stavka->lokacija_na_objektu_opis,
                'lokacija_na_objektu_slika' => $stavka->lokacija_na_objektu_slika,
                'lokacija_pin_x' => $stavka->lokacija_pin_x,
                'lokacija_pin_y' => $stavka->lokacija_pin_y,
                'pocetak_ir' => $stavka->pocetak_ir,
                'kraj_ir' => $stavka->kraj_ir,
                'realni_pocetak' => $stavka->realni_pocetak,
                'realni_kraj' => $stavka->realni_kraj,
                'status_aktivnosti' => $stavka->status_aktivnosti,
                'planirana_vrednost_radova' => $stavka->planirana_vrednost_radova,
                'jedinica_mere' => $stavka->jedinica_mere,
                'kolicina' => $stavka->kolicina,
                'verzija_br' => $newVersion,
                'status_verzije' => 'draft',
                'tip_verzije' => 'manual',
                'copied_from_id' => $stavka->id,
                'is_changed' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ], array_merge(
                $this->hasWbsKodColumn() ? ['wbs_kod' => $stavka->wbs_kod] : [],
                Schema::hasColumn('dinamika_izvodjenjas', 'trajanje') ? ['trajanje' => $stavka->trajanje] : [],
                Schema::hasColumn('dinamika_izvodjenjas', 'prethodnici') ? ['prethodnici' => $stavka->prethodnici] : [],
                Schema::hasColumn('dinamika_izvodjenjas', 'naslednici') ? ['naslednici' => $stavka->naslednici] : [],
                Schema::hasColumn('dinamika_izvodjenjas', 'msp_id') ? ['msp_id' => $stavka->msp_id] : [],
                Schema::hasColumn('dinamika_izvodjenjas', 'akvizacioni_trosak') ? ['akvizacioni_trosak' => (bool) $stavka->akvizacioni_trosak] : [],
            ));
        }
        // Bulk insert for speed (avoid 1 insert per row)
        foreach (array_chunk($rows, 500) as $chunk) {
            DinamikaIzvodjenja::insert($chunk);
        }

        $this->rebuildZavisnosti((int) $projectId, (int) $newVersion);

        $logger = $this->changeLogger();
        DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $newVersion)
            ->get(['id', 'project_id', 'verzija_br', 'copied_from_id', 'pocetak_ir', 'kraj_ir', 'realni_pocetak', 'realni_kraj', 'planirana_vrednost_radova', 'kolicina', 'status_aktivnosti', 'label', 'grupa_radova_id', 'vrsta_radova_id', 'pozicija_radova_id', 'dopunska_ponuda'])
            ->each(function (DinamikaIzvodjenja $row) use ($logger, $userId, $currentVersion, $newVersion) {
                $logger->log($row, 'version_copied', [], $userId, [
                    'from_verzija' => (int) $currentVersion,
                    'to_verzija' => (int) $newVersion,
                    'copied_from_id' => $row->copied_from_id,
                ]);
            });

        // Update plan ugovaranja if requested
        // ZAKOMENTARISANO: Automatsko ažuriranje plana ugovaranja pri kreiranju nove verzije
        // if ($updatePlanUgovaranja) {
        //     $this->syncToPlanUgovaranja($projectId, $newVersion);
        // }

        return redirect()
            ->route('dinamika.manage', ['project' => $projectId, 'verzija' => $newVersion])
            ->with('success', "Nova verzija {$newVersion} kreirana kao DRAFT. Možete vršiti izmene i dodavati stavke. Kliknite 'Potvrdi verziju' kada završite.");
    }

    /**
     * Confirm a version (change status from draft to confirmed)
     */
    public function confirmVersion(Request $request, $projectId, $verzija)
    {
        if (!$this->canEdit()) {
            abort(403, 'Nemate dozvolu za potvrđivanje verzija dinamike.');
        }

        $updated = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->update([
                'status_verzije' => 'confirmed',
                'potvrdjena_verzija_at' => now(),
                'potvrdio_user_id' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

        // whether to update Plan Ugovaranja (optional flag from form)
        $updatePlanUgovaranja = $request->input('update_plan_ugovaranja', false);

        if ($updated > 0) {
            // NOTE: Plan Ugovaranja updates are performed only during Excel import.
            // Do NOT sync plans here to avoid unexpected changes from UI versioning.

            // Send notifications. A missing local role must not undo a confirmed version.
            \Log::info("Starting to send version confirmed notifications", ['project_id' => $projectId, 'verzija' => $verzija]);
            try {
                $this->sendVersionConfirmedNotifications($projectId, $verzija);
            } catch (\Throwable $e) {
                \Log::error('Version confirmed, notification failed', [
                    'project_id' => $projectId,
                    'verzija' => $verzija,
                    'error' => $e->getMessage(),
                ]);
            }

            return redirect()
                ->route('dinamika.manage', ['project' => $projectId, 'verzija' => $verzija])
                ->with('success', "Verzija {$verzija} je uspešno potvrđena i finalizovana!" . ($updatePlanUgovaranja ? ' Plan ugovaranja je ažuriran.' : ''));
        }

        return back()->with('error', 'Greška pri potvrđivanju verzije.');
    }

    /**
     * Send notifications when version is confirmed
     */
    private function sendVersionConfirmedNotifications($projectId, $verzija)
    {
        $project = \App\Models\Project::findOrFail($projectId);
        $dinamikaCount = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->count();
        $potvrdioUser = auth()->user();
        
        // Proveri da li je verzija iz importa
        $prvaStavka = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->first();
        
        $izImporta = !empty($prvaStavka->import_file_name);
        $importFileName = $prvaStavka->import_file_name ?? null;

        // Detektuj izmene između prethodne i trenutne verzije
        $izmene = [];
        $prethodnaVerzija = $verzija - 1;
        
        if ($prethodnaVerzija > 0) {
            $trenutneStavke = DinamikaIzvodjenja::where('project_id', $projectId)
                ->where('verzija_br', $verzija)
                ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
                ->get()
                ->keyBy('id');

            $prethodneStavke = DinamikaIzvodjenja::where('project_id', $projectId)
                ->where('verzija_br', $prethodnaVerzija)
                ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
                ->get()
                ->keyBy(function($stavka) {
                    return $stavka->opis_radova . '_' . ($stavka->grupa_radova_id ?? '') . '_' . ($stavka->vrsta_radova_id ?? '') . '_' . ($stavka->pozicija_radova_id ?? '');
                });

            foreach ($trenutneStavke as $stavka) {
                $key = $stavka->opis_radova . '_' . ($stavka->grupa_radova_id ?? '') . '_' . ($stavka->vrsta_radova_id ?? '') . '_' . ($stavka->pozicija_radova_id ?? '');
                $prethodna = $prethodneStavke->get($key);

                if (!$prethodna) {
                    // Nova stavka
                    $izmene[] = [
                        'tip' => 'nova',
                        'sifra_ugovaranja' => $stavka->sifra_ugovaranja ?? 'Stavka nije ugovarana.',
                        'sifra' => $stavka->sifra ?? 'N/A',
                        'opis' => $stavka->opis_radova,
                        'izmena' => 'Nova stavka dodata u dinamiku'
                    ];
                } else {
                    // Proveri izmene
                    $promene = [];
                    
                    if ($stavka->pocetak_ir != $prethodna->pocetak_ir) {
                        $promene[] = 'Planirani početak: ' . ($prethodna->pocetak_ir ? $prethodna->pocetak_ir->format('d.m.Y') : '-') . ' → ' . ($stavka->pocetak_ir ? $stavka->pocetak_ir->format('d.m.Y') : '-');
                    }
                    
                    if ($stavka->kraj_ir != $prethodna->kraj_ir) {
                        $promene[] = 'Planirani kraj: ' . ($prethodna->kraj_ir ? $prethodna->kraj_ir->format('d.m.Y') : '-') . ' → ' . ($stavka->kraj_ir ? $stavka->kraj_ir->format('d.m.Y') : '-');
                    }
                    
                    if ($stavka->potpisivanje_ugovora != $prethodna->potpisivanje_ugovora) {
                        $promene[] = 'Datum ugovaranja: ' . ($prethodna->potpisivanje_ugovora ? $prethodna->potpisivanje_ugovora->format('d.m.Y') : '-') . ' → ' . ($stavka->potpisivanje_ugovora ? $stavka->potpisivanje_ugovora->format('d.m.Y') : '-');
                    }
                    
                    if ($stavka->realni_pocetak != $prethodna->realni_pocetak) {
                        $promene[] = 'Realni početak: ' . ($prethodna->realni_pocetak ? $prethodna->realni_pocetak->format('d.m.Y') : '-') . ' → ' . ($stavka->realni_pocetak ? $stavka->realni_pocetak->format('d.m.Y') : '-');
                    }
                    
                    if ($stavka->realni_kraj != $prethodna->realni_kraj) {
                        $promene[] = 'Realni kraj: ' . ($prethodna->realni_kraj ? $prethodna->realni_kraj->format('d.m.Y') : '-') . ' → ' . ($stavka->realni_kraj ? $stavka->realni_kraj->format('d.m.Y') : '-');
                    }
                    
                    if ($stavka->status_aktivnosti != $prethodna->status_aktivnosti) {
                        $promene[] = 'Status: ' . ($prethodna->status_aktivnosti ?? '-') . ' → ' . ($stavka->status_aktivnosti ?? '-');
                    }

                    if (($stavka->label ?? '') !== ($prethodna->label ?? '')) {
                        $oldLbl = DinamikaStavkaChangeLogger::labelDisplay($prethodna->label) ?? '—';
                        $newLbl = DinamikaStavkaChangeLogger::labelDisplay($stavka->label) ?? '—';
                        $promene[] = 'Label: ' . $oldLbl . ' → ' . $newLbl;
                    }
                    
                    if ($stavka->napomene != $prethodna->napomene) {
                        $oldNapomena = $prethodna->napomene ? (strlen($prethodna->napomene) > 50 ? substr($prethodna->napomene, 0, 50) . '...' : $prethodna->napomene) : '-';
                        $newNapomena = $stavka->napomene ? (strlen($stavka->napomene) > 50 ? substr($stavka->napomene, 0, 50) . '...' : $stavka->napomene) : '-';
                        $promene[] = 'Napomena: ' . $oldNapomena . ' → ' . $newNapomena;
                    }
                    
                    if ($stavka->planirana_vrednost_radova != $prethodna->planirana_vrednost_radova) {
                        $promene[] = 'Planirana vrednost: ' . number_format($prethodna->planirana_vrednost_radova ?? 0, 2) . ' → ' . number_format($stavka->planirana_vrednost_radova ?? 0, 2);
                    }

                    if (!empty($promene)) { 
                        $izmene[] = [
                            'tip' => 'izmenjena',
                            'sifra' => $stavka->sifra,
                            'opis' => $stavka->opis_radova,
                            'izmena' => implode(', ', $promene)
                        ];
                    }
                }
            }
        } else {
            // Prva verzija - sve su nove stavke
            $stavke = DinamikaIzvodjenja::where('project_id', $projectId)
                ->where('verzija_br', $verzija)
                ->limit(10)
                ->get();
            
            foreach ($stavke as $stavka) {
                $izmene[] = [
                    'tip' => 'nova',
                    'sifra_ugovaranja' => $stavka->sifra_ugovaranja ?? 'Stavka nije ugovarana.',
                    'sifra' => $stavka->sifra ?? 'N/A',
                    'opis' => $stavka->opis_radova,
                    'izmena' => 'Nova stavka u prvoj verziji dinamike'
                ];
            }
        }

        $recipients = collect();

        // 1. Nađi koordinatora projekta iz matrice komunikacije
        $koordinator = \App\Models\CommunicationPlan::where('project_id', $projectId)
            ->where(function($query) {
                $query->where('position', 'like', '%Koordinator projekta%');
            })
            ->whereHas('user')
            ->with('user')
            ->first();

        if ($koordinator && $koordinator->user) {
            $recipients->push($koordinator->user);
            \Log::info("Notification: Adding Koordinator projekta", ['user' => $koordinator->user->name]);
        } else {
            \Log::warning("Notification: Koordinator projekta not found for project {$projectId}");
        }

        // 2. Nađi planera iz matrice komunikacije
        $planer = \App\Models\CommunicationPlan::where('project_id', $projectId)
            ->where(function($query) {
                $query->where('position', '=', 'Plan i analiza');
            })
            ->whereHas('user')
            ->with('user')
            ->first();

        if ($planer && $planer->user) {
            $recipients->push($planer->user);
        } else {
        }

        // 3. Admini i uloge koje postoje. Nedostajuća uloga ne sme da prekine potvrdu.
        $admins = $this->usersWithExistingRoles(['admin', 'superadmin', 'Plan i analiza', 'Koordinator projekta']);
        foreach ($admins as $admin) {
            $recipients->push($admin);
            \Log::info("Notification: Adding admin/superadmin", ['user' => $admin->name]);
        }

        // Remove duplicates
        $recipients = $recipients->unique('id');

        \Log::info("Notification: Total recipients", ['count' => $recipients->count(), 'izmene_count' => count($izmene)]);

        $recipients = \App\Support\NotificationSubscriptions::filterUsers(
            $recipients,
            \App\Notifications\DinamikaVersionConfirmed::class
        );

        // Send notification to each recipient
        foreach ($recipients as $user) {
            try {
                $user->notify(new \App\Notifications\DinamikaVersionConfirmed(
                    $project, 
                    $verzija, 
                    $dinamikaCount, 
                    $potvrdioUser,
                    $izmene,
                    $izImporta,
                    $importFileName
                ));
                \Log::info("Notification sent successfully", ['user' => $user->name]);
            } catch (\Exception $e) {
                \Log::error("Notification failed", ['user' => $user->name, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Sync dinamika data to plan ugovaranja
     */
    private function syncToPlanUgovaranja($projectId, $verzija)
    {
        $project = Project::findOrFail($projectId);
        $updatedCount = 0;
        $createdCount = 0;
        $skippedCount = 0; // creation skipped to avoid automatic plan genesis from UI-driven dinamika

        // Get all dinamika items and group by composite key: sifra_ugovaranja + token lokacije
        $allStavke = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->whereNotNull('sifra_ugovaranja')
            ->get()
            ->groupBy(function($item) {
                $sifra = $item->sifra_ugovaranja ?? '';
                // NOVO: token se primarno uzima iz lokacija_na_objektu_opis (umesto napomene do prvog zareza).
                $token = trim(strtolower((string) ($item->lokacija_na_objektu_opis ?? '')));
                if ($token === '') {
                    $nap = $item->napomene ?? '';
                    if (!empty($nap)) {
                        $parts = explode(',', $nap, 2);
                        $token = trim(strtolower($parts[0] ?? ''));
                    }
                }
                return $sifra . '||' . $token;
            });

        foreach ($allStavke as $compositeKey => $stavkeGroup) {
            // compositeKey is like "{sifra_ugovaranja}||{napomena_token}"
            [$sifraUgovaranja, $napToken] = array_pad(explode('||', $compositeKey, 2), 2, '');
            $firstStavka = $stavkeGroup->first();
            
            // Find or create PlanUgovaranja
            $plan = null;
            
            // Try to find by plan_ugovaranja_id if exists
            if ($firstStavka->plan_ugovaranja_id) {
                $plan = \App\Models\PlanUgovaranja::find($firstStavka->plan_ugovaranja_id);
            }
            
            // If not found, try to find by matching grupa/vrsta/pozicija
            if (!$plan) {
                $plan = \App\Models\PlanUgovaranja::where('project_id', $projectId)
                    ->where('grupa_radova_id', $firstStavka->grupa_radova_id)
                    ->where('vrsta_radova_id', $firstStavka->vrsta_radova_id)
                    ->where('pozicija_radova_id', $firstStavka->pozicija_radova_id)
                    ->first();
            }

            // If still not found, try to match by sifra_ugovaranja + lokacija token
            if (!$plan) {
                $lokacija = $napToken ?: trim(strtolower((string) ($firstStavka->lokacija_na_objektu_opis ?? '')));
                if ($lokacija === '') {
                    $lokacija = trim(strtolower(explode(',', $firstStavka->napomene ?? '')[0] ?? ''));
                }

                if (!empty($sifraUgovaranja)) {
                    $planQuery = \App\Models\PlanUgovaranja::where('project_id', $projectId)
                        ->where('sifra_ugovaranja', $sifraUgovaranja);

                    if (!empty($lokacija)) {
                        $like = "%{$lokacija}%";
                        $planQuery->where(function($q) use ($like) {
                            $q->whereRaw('LOWER(napomene) LIKE ?', [$like])
                              ->orWhereRaw('LOWER(opis) LIKE ?', [$like]);
                        });
                    }

                    $plan = $planQuery->first();
                }
            }

            // Final fallback: try to find any plan where napomena/opis contains the token
            if (!$plan && !empty($napToken)) {
                $like = "%{$napToken}%";
                $plan = \App\Models\PlanUgovaranja::where('project_id', $projectId)
                    ->where(function($q) use ($like) {
                        $q->whereRaw('LOWER(napomene) LIKE ?', [$like])
                          ->orWhereRaw('LOWER(opis) LIKE ?', [$like]);
                    })->first();
            }

            // Aggregate data from all stavke with this sifra_ugovaranja
            $earliestStart = $stavkeGroup->whereNotNull('pocetak_ir')->min('pocetak_ir');
            $latestEnd = $stavkeGroup->whereNotNull('kraj_ir')->max('kraj_ir');
            $napomene = $stavkeGroup->whereNotNull('napomene')->pluck('napomene')->implode(' | ');

            if ($plan) {
                // Update existing plan
                $plan->update([
                    'pocetak_ir' => $earliestStart ?: $plan->pocetak_ir,
                    'kraj_ir' => $latestEnd ?: $plan->kraj_ir,
                    'napomene' => $napomene ?: $plan->napomene,
                    'verzija_dinamike_br' => $verzija,
                ]);
                
                // Update plan_ugovaranja_id in all related dinamika items
                DinamikaIzvodjenja::where('project_id', $projectId)
                    ->where('verzija_br', $verzija)
                    ->where('sifra_ugovaranja', $sifraUgovaranja)
                    ->update(['plan_ugovaranja_id' => $plan->id]);
                
                $updatedCount++;
            } else {
                // Creation of new PlanUgovaranja from dinamika is intentionally disabled.
                // This prevents UI-driven version/confirm flows from auto-generating plans.
                \Log::info("Skipping creation of PlanUgovaranja for sifra_ugovaranja {$sifraUgovaranja}", [
                    'project_id' => $projectId,
                    'verzija' => $verzija,
                    'napomene' => $napomene,
                ]);
                $skippedCount++;
            }
        }

        \Log::info("Plan Ugovaranja sync: Updated {$updatedCount}, Created {$createdCount}, Skipped {$skippedCount}");
        return ['updated' => $updatedCount, 'created' => $createdCount, 'skipped' => $skippedCount];
    }

    /**
     * Form for uploading project plan files (PDF/JPG/PNG) used in dinamika locations.
     */
    public function planFiles($projectId)
    {
        if (!$this->canView()) {
            abort(403, 'Nemate dozvolu za pregled fajlova planova.');
        }

        $project = Project::findOrFail($projectId);
        $disk = Storage::disk('public');
        $basePath = "dinamika-planovi/{$projectId}";

        $files = collect($disk->files($basePath))
            ->map(function ($path) use ($disk) {
                return [
                    'name' => basename($path),
                    'url' => $disk->url($path),
                    'size_kb' => round(((int) $disk->size($path)) / 1024, 2),
                    'updated_at' => \Carbon\Carbon::createFromTimestamp($disk->lastModified($path)),
                ];
            })
            ->sortByDesc('updated_at')
            ->values();

        return view('dinamika.panel.plan_files', compact('project', 'files'));
    }

    /**
     * Upload plan file (PDF/JPG/PNG) for dinamika location usage.
     */
    public function uploadPlanFile(Request $request, $projectId)
    {
        if (!$this->canEdit()) {
            abort(403, 'Nemate dozvolu za upload fajlova planova.');
        }

        $request->validate([
            'plan_file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:20480',
        ]);

        $path = $request->file('plan_file')->store("dinamika-planovi/{$projectId}", 'public');
        $url = Storage::disk('public')->url($path);

        return back()->with('success', "Plan je uspešno dodat. Link: {$url}");
    }

    public function savePin(Request $request, $projectId, $dinamikaId)
    {
        if (!$this->canSetPin()) {
            abort(403, 'Nemate dozvolu za postavljanje pina.');
        }

        $request->validate([
            'lokacija_na_objektu_slika' => 'required|string|max:1024',
            'lokacija_pin_x' => 'required|numeric|min:0|max:100',
            'lokacija_pin_y' => 'required|numeric|min:0|max:100',
        ]);

        $dinamika = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('id', $dinamikaId)
            ->firstOrFail();

        $beforeAttributes = $this->changeLogger()->captureAttributes($dinamika);

        $dinamika->update([
            'lokacija_na_objektu_slika' => $request->lokacija_na_objektu_slika,
            'lokacija_pin_x' => $request->lokacija_pin_x,
            'lokacija_pin_y' => $request->lokacija_pin_y,
            'is_changed' => true,
            'updated_by' => auth()->id(),
        ]);

        $dinamika->refresh();
        $this->changeLogger()->logUpdated($dinamika, $beforeAttributes, auth()->id());

        return response()->json(['ok' => true]);
    }

    /**
     * Export dinamika to Excel
     */
    public function export($projectId, $verzija)
    {
        $project = Project::findOrFail($projectId);
        $fileName = "Dinamika_Izvodjenja_{$project->name}_v{$verzija}_" . date('Y-m-d') . ".xlsx";
        
        return Excel::download(
            new DinamikaIzvodjenjaExport($projectId, $verzija),
            $fileName
        );
    }

    /**
     * Istorija izmena jedne stavke (JSON za modal).
     */
    public function stavkaChangeHistory($projectId, $dinamikaId)
    {
        if (!$this->canView()) {
            abort(403);
        }

        $stavka = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('id', $dinamikaId)
            ->with(['grupaRadova', 'vrstaRadova', 'user', 'updatedBy', 'potvrdioUser'])
            ->firstOrFail();

        $logger = $this->changeLogger();
        $relatedIds = array_values(array_unique(array_merge([$stavka->id], $stavka->copiedFromAncestorIds())));

        $rows = DinamikaStavkaChange::whereIn('dinamika_izvodjenja_id', $relatedIds)
            ->with('user')
            ->orderByDesc('created_at')
            ->limit(200)
            ->get();

        $legacyFallback = false;
        if ($rows->isEmpty()) {
            $legacyFallback = true;
            $entries = collect($logger->buildLegacyFallbackEntries($stavka));
        } else {
            $entries = $rows->map(function (DinamikaStavkaChange $row) use ($logger, $stavka) {
                $meta = $row->meta ?? [];
                if ((int) $row->dinamika_izvodjenja_id !== (int) $stavka->id) {
                    $meta['from_predecessor_id'] = (int) $row->dinamika_izvodjenja_id;
                }

                return [
                    'id' => $row->id,
                    'action' => $row->action,
                    'action_label' => $row->actionLabel(),
                    'user' => $row->user?->name,
                    'at' => $row->created_at?->format('d.m.Y H:i'),
                    'at_iso' => $row->created_at?->toIso8601String(),
                    'verzija_br' => $row->verzija_br,
                    'changes' => $logger->formatChangesForDisplay($row->changes ?? []),
                    'snapshot' => $row->snapshot,
                    'meta' => $meta,
                ];
            });
        }

        return response()->json([
            'ok' => true,
            'legacy_fallback' => $legacyFallback,
            'stavka' => [
                'id' => $stavka->id,
                'sifra' => $stavka->sifra,
                'sifra_ugovaranja' => $stavka->sifra_ugovaranja,
                'opis' => $stavka->opis_radova,
                'verzija_br' => $stavka->verzija_br,
            ],
            'entries' => $entries,
        ]);
    }

    /**
     * Istorija izmena na nivou projekta (pregled + export podataka za analitiku).
     */
    public function projectChangeHistory(Request $request, $projectId)
    {
        if (!$this->canView()) {
            abort(403);
        }

        $project = Project::findOrFail($projectId);
        $verzija = $request->integer('verzija') ?: null;
        $action = trim((string) $request->query('action', ''));
        $field = trim((string) $request->query('field', ''));
        $datumOd = $request->query('datum_od');
        $datumDo = $request->query('datum_do');

        $query = DinamikaStavkaChange::where('project_id', $projectId)
            ->with(['user', 'dinamika.grupaRadova', 'dinamika.vrstaRadova', 'dinamika.pozicijaRadova']);

        if ($verzija) {
            $query->where('verzija_br', $verzija);
        }
        if ($action !== '') {
            $query->where('action', $action);
        }
        if ($datumOd) {
            $query->whereDate('created_at', '>=', $datumOd);
        }
        if ($datumDo) {
            $query->whereDate('created_at', '<=', $datumDo);
        }
        if ($field !== '') {
            $query->where('changes', 'like', '%"' . $field . '"%');
        }

        if ($request->query('export') === 'json') {
            $rows = (clone $query)->orderBy('created_at')->limit(50000)->get();

            return response()->json($rows->map(fn (DinamikaStavkaChange $r) => [
                'id' => $r->id,
                'dinamika_izvodjenja_id' => $r->dinamika_izvodjenja_id,
                'verzija_br' => $r->verzija_br,
                'action' => $r->action,
                'user' => $r->user?->name,
                'created_at' => $r->created_at?->toIso8601String(),
                'changes' => $r->changes,
                'snapshot' => $r->snapshot,
                'meta' => $r->meta,
            ]));
        }

        $entries = $query->orderByDesc('created_at')->paginate(50)->withQueryString();

        $versions = DinamikaIzvodjenja::where('project_id', $projectId)
            ->distinct()
            ->orderByDesc('verzija_br')
            ->pluck('verzija_br');

        return view('dinamika.panel.change-history', [
            'project' => $project,
            'entries' => $entries,
            'versions' => $versions,
            'fieldLabels' => DinamikaStavkaChangeLogger::FIELD_LABELS,
            'filters' => [
                'verzija' => $verzija,
                'action' => $action,
                'field' => $field,
                'datum_od' => $datumOd,
                'datum_do' => $datumDo,
            ],
        ]);
    }

    /**
     * Download Excel template for importing dinamika
     */
    public function exportTemplate()
    {
        $fileName = "Dinamika_Template_" . date('Y-m-d') . ".xlsx";
        
        return Excel::download(
            new DinamikaTemplateExport(),
            $fileName
        );
    }
}
