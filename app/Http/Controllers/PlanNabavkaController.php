<?php

namespace App\Http\Controllers;

use App\Models\DinamikaIzvodjenja;
use App\Models\PlanNabavka;
use App\Models\PlanNabavkaOtpremnica;
use App\Models\Project;
use App\Models\PlanNabavkaOffer;
use App\Services\PlanNabavka\PlanNabavkaFromDinamikaPredmerGenerator;
use App\Services\PlanNabavka\PlanNabavkaNapomenaLogger;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\PlanNabavkaTemplateExport;
use App\Imports\PlanNabavkaImport;
use App\Models\PoslovniPartner;
use App\Support\PlanNabavkaAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PlanNabavkaController extends Controller
{
    private function canEdit(Project $project): bool
    {
        return PlanNabavkaAccess::canEdit(auth()->user(), $project);
    }

    private function canImport(Project $project): bool
    {
        return PlanNabavkaAccess::canImport(auth()->user(), $project);
    }

    private function canView(Project $project): bool
    {
        return PlanNabavkaAccess::canView(auth()->user(), $project);
    }

    private function canManagePlanNabavkaOtpremnice(Project $project): bool
    {
        return PlanNabavkaAccess::canManageOtpremnice(auth()->user(), $project);
    }

    /**
     * Vrati samo ona polja koja je korisnik STVARNO izmenio u odnosu na trenutnu vrednost u bazi.
     * Tako `$plan->save()` ne dira ostale kolone čak i ako format prikaza varira (npr. lokalizovani brojevi).
     *
     * @param  \App\Models\PlanNabavka $plan
     * @param  array $fields  Sirovi `plans[id][...]` ulaz iz forme.
     * @return array<string, mixed>  Mapa kolona koje se menjaju (može biti prazna).
     */
    private function diffPlanFields($plan, array $fields): array
    {
        $candidates = [
            'grupa_radova'        => 'string',
            'pozicija'            => 'string',
            'pozicija_predmera'   => 'string',
            'jedinica_mere'       => 'string',
            'proverene_kolicine'  => 'numeric',
            'datum_isporuke'      => 'date',
            'datum_ugovaranja'    => 'date',
            'status'              => 'string',
            'napomena'            => 'string',
            'opis_materijala'     => 'string',
            'poslovni_partner_id' => 'int',
        ];

        $changes = [];
        foreach ($candidates as $field => $type) {
            if (!array_key_exists($field, $fields)) {
                continue;
            }
            $raw = $fields[$field];
            $new = $this->coerceFieldValue($raw, $type);
            $cur = $this->coerceFieldValue($plan->{$field}, $type);

            if ($this->fieldsEqual($new, $cur, $type)) {
                continue;
            }
            $changes[$field] = $new;
        }

        return $changes;
    }

    private function coerceFieldValue($value, string $type)
    {
        if ($value === null) return null;
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') return null;
        }

        switch ($type) {
            case 'numeric':
                $normalized = $this->parseLocalizedNumber($value);
                return $normalized === null ? null : (float) $normalized;
            case 'int':
                return is_numeric($value) ? (int) $value : null;
            case 'date':
                if ($value instanceof \DateTimeInterface) {
                    return $value->format('Y-m-d');
                }
                try {
                    return \Carbon\Carbon::parse((string) $value)->format('Y-m-d');
                } catch (\Throwable $e) {
                    return null;
                }
            case 'string':
            default:
                return (string) $value;
        }
    }

    private function fieldsEqual($a, $b, string $type): bool
    {
        if ($a === null && $b === null) return true;
        if ($a === null || $b === null) return false;

        if ($type === 'numeric') {
            return abs((float) $a - (float) $b) < 0.005; // tolerancija ispod jedne stotinke
        }
        return (string) $a === (string) $b;
    }

    /**
     * Detektuj format brojnog stringa i vrati plain numeric string ("1234.56").
     * Podržava:
     *   - "1.234,56" (EU/SR – tačka hiljaditeljska, zarez decimalni)
     *   - "1234,56"  (samo zarez kao decimalni)
     *   - "1234.56"  (plain – tačka decimalna)  ← NE diramo
     *   - "1234"     (ceo broj)                 ← NE diramo
     * Vraća null za prazno/nečitljivo.
     */
    private function parseLocalizedNumber($value): ?string
    {
        if ($value === null) return null;
        if (is_int($value) || is_float($value)) return (string) $value;
        if (!is_string($value)) return null;

        $v = trim($value);
        if ($v === '') return null;

        // Skini non-breaking razmake i obične razmake
        $v = str_replace(["\xc2\xa0", ' '], '', $v);

        // Već plain ("1234" ili "1234.56") — vrati kako jeste
        if (preg_match('/^-?\d+(\.\d+)?$/', $v)) {
            return is_numeric($v) ? $v : null;
        }

        // Inače tretiraj kao EU format: tačka = hiljaditeljska, zarez = decimalna
        $v = str_replace('.', '', $v);
        $v = str_replace(',', '.', $v);

        return is_numeric($v) ? $v : null;
    }

    public function showByProject(Request $request, Project $project)
    {
        abort_unless($this->canView($project), 403, 'Nemate pristup planu nabavke ovog projekta.');

        $projectId = (int) $project->id;
        // Do not load full rows here; the frontend will fetch minimal data for the first tab via AJAX
        $versions = PlanNabavka::where('project_id', $projectId)
            ->orderBy('verzija_br', 'desc')
            ->pluck('verzija_br')
            ->unique()
            ->values()
            ->all();
        $latestVersion = !empty($versions) ? max($versions) : 1;
        $verzija = (int) $request->query('verzija', $latestVersion);

        $query = PlanNabavka::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->with([
                'partner:id,naziv,pib',
                'updatedBy:id,name',
                'otpremnice',
                'dinamikaIzvodjenja:id,sifra,label,verzija_br,opis_radova',
                'napomenaLogs' => fn ($q) => $q->with('user:id,name')->limit(20),
            ])
            ->select([
                'id',
                'grupa_radova',
                'pozicija',
                'pozicija_predmera',
                'jedinica_mere',
                'kolicina',
                'proverene_kolicine',
                'datum_isporuke',
                'datum_ugovaranja',
                'status',
                'napomena',
                'opis_materijala',
                'naziv_materijala',
                'poslovni_partner_id',
                'verzija_br',
                'status_verzije',
                'copied_from_id',
                'dinamika_izvodjenja_id',
                'is_changed',
                'updated_by',
                'updated_at',
            ]);

        // Free-text pretraga po više polja, uključujući naziv poslovnog partnera
        if ($request->filled('pretraga')) {
            $term = trim((string) $request->input('pretraga'));
            $like = '%' . $term . '%';
            $query->where(function ($q) use ($like, $term) {
                $q->where('grupa_radova', 'like', $like)
                    ->orWhere('pozicija', 'like', $like)
                    ->orWhere('pozicija_predmera', 'like', $like)
                    ->orWhere('jedinica_mere', 'like', $like)
                    ->orWhere('napomena', 'like', $like)
                    ->orWhere('opis_materijala', 'like', $like)
                    ->orWhere('naziv_materijala', 'like', $like)
                    ->orWhereHas('partner', function ($pq) use ($like) {
                        $pq->where('naziv', 'like', $like)
                            ->orWhere('pib', 'like', $like);
                    });
                if (ctype_digit(trim($term))) {
                    $q->orWhere('pozicija_predmera', '=', (int) trim($term));
                }
            });
        }

        // Backward compatibility: stari `grupa` filter (ako neko ima sačuvan link)
        if ($request->filled('grupa')) {
            $query->where('grupa_radova', 'like', '%' . $request->input('grupa') . '%');
        }

        if ($request->filled('datum_isporuke_od')) {
            $query->whereDate('datum_isporuke', '>=', $request->input('datum_isporuke_od'));
        }
        if ($request->filled('datum_isporuke_do')) {
            $query->whereDate('datum_isporuke', '<=', $request->input('datum_isporuke_do'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('poslovni_partner_id')) {
            $query->where('poslovni_partner_id', (int) $request->input('poslovni_partner_id'));
        }

        $plans = $query
            ->orderBy('pozicija')
            ->paginate(20)
            ->appends($request->only([
                'verzija', 'pretraga', 'grupa', 'status',
                'datum_isporuke_od', 'datum_isporuke_do', 'poslovni_partner_id',
            ]));

        $isDraft = PlanNabavka::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->where('status_verzije', 'draft')
            ->exists();
        $draftVersion = PlanNabavka::where('project_id', $projectId)
            ->where('status_verzije', 'draft')
            ->max('verzija_br');
        $versionInfo = PlanNabavka::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->select('import_date', 'import_file_name', 'import_file_google_id')
            ->first();

        // Lista distinktivnih statusa iz baze za dropdown filter
        $statusOptions = PlanNabavka::where('project_id', $projectId)
            ->whereNotNull('status')
            ->where('status', '<>', '')
            ->pluck('status')
            ->unique()
            ->values()
            ->all();

        // Partneri za filter i edit selekt.
        // Ne ograničavamo strogo po `tip` jer neki partneri (npr. DUNEX) mogu biti
        // upisani kao "investitor", "projektant" ili imati NULL tip, a treba da
        // budu vidljivi kao mogući dobavljači/podizvođači. Sortiramo prioritetno
        // dobavljače/podizvođače pa ostale.
        $partners = PoslovniPartner::query()
            ->visibleInLists()
            ->orderByRaw("CASE WHEN tip IN ('dobavljac','podizvodjac') THEN 0 ELSE 1 END")
            ->orderBy('naziv')
            ->get(['id', 'naziv', 'pib', 'drzava', 'tip']);

        $canEditPlan = $this->canEdit($project);
        $canImportPlan = $this->canImport($project);
        $canDeletePlan = PlanNabavkaAccess::canDelete(auth()->user(), $project);
        $canManagePlanOtpremnice = $this->canManagePlanNabavkaOtpremnice($project);
        $dinamikaGenerateContext = DinamikaIzvodjenja::planNabavkaGenerateContext($projectId);

        return view('nabavke.project', compact(
            'plans', 'project', 'projectId', 'versions', 'latestVersion',
            'verzija', 'isDraft', 'draftVersion', 'versionInfo', 'statusOptions', 'partners',
            'canEditPlan', 'canImportPlan', 'canDeletePlan', 'canManagePlanOtpremnice',
            'dinamikaGenerateContext'
        ));
    }

    /**
     * Generiše novu DRAFT verziju plana nabavke: količine iz predmera (Drive), datumi iz dinamike.
     */
    public function generateFromDinamikaPredmer(Request $request, Project $project, PlanNabavkaFromDinamikaPredmerGenerator $generator)
    {
        if (!$this->canImport($project)) {
            abort(403, 'Nemate dozvolu za generisanje plana nabavke.');
        }
        if (PlanNabavka::where('project_id', $project->id)->where('status_verzije', 'draft')->exists()) {
            return back()->with('error', 'Već postoji DRAFT verzija. Potvrdite je pre generisanja nove verzije.');
        }

        $validated = $request->validate([
            'dinamika_verzija' => 'nullable|integer|min:1',
            'lead_isporuka_dana' => 'nullable|integer|min:0|max:365',
            'lead_ugovaranje_dana' => 'nullable|integer|min:0|max:365',
            'predmer_files' => 'nullable|array',
            'predmer_files.*' => 'file|max:512000|mimes:xlsx,xls,csv,zip',
        ]);

        try {
            $result = $generator->generate(
                $project,
                isset($validated['dinamika_verzija']) ? (int) $validated['dinamika_verzija'] : null,
                (int) ($validated['lead_isporuka_dana'] ?? PlanNabavkaFromDinamikaPredmerGenerator::DEFAULT_LEAD_ISPORUKA_DAYS),
                (int) ($validated['lead_ugovaranje_dana'] ?? PlanNabavkaFromDinamikaPredmerGenerator::DEFAULT_LEAD_UGOVARANJE_DAYS),
                $request->file('predmer_files', []),
            );
        } catch (\Throwable $e) {
            return redirect()
                ->route('plan-nabavka.project.show', ['project' => $project->id])
                ->with('error', $e->getMessage());
        }

        $msg = sprintf(
            'Kreirana je verzija %d (DRAFT): %d stavki. Preskočeno (bez datuma/količine): %d. Sa statusom „Nije još ubacena na plan ugovaranja”: %d. Predmer bez para u dinamici: %d.',
            $result['verzija_br'],
            $result['created'],
            $result['skipped'],
            $result['bez_plana_ugovaranja'] ?? 0,
            $result['unmatched_predmer']
        );

        return redirect()
            ->route('plan-nabavka.project.show', ['project' => $project->id, 'verzija' => $result['verzija_br']])
            ->with('success', $msg);
    }

    /**
     * Return minimal plan items for the given project (used by the first tab via AJAX)
     */
    public function items(Project $project)
    {
        abort_unless($this->canView($project), 403, 'Nemate pristup planu nabavke ovog projekta.');

        $projectId = (int) $project->id;
        $items = PlanNabavka::where('project_id', $projectId)
            ->select([
                'id',
                'grupa_radova',
                'pozicija',
                'jedinica_mere',
                'kolicina',
                'datum_isporuke',
                'datum_ugovaranja',
                'status',
                'napomena',
                'poslovni_partner_id',
            ])
            // ->with(['partner:id,naziv'])
            // ->orderBy('pozicija_predmera')
            ->paginate(10);

        // transform paginated collection to minimal shape
        $items->getCollection()->transform(function ($item) {
            return [
                'id' => $item->id,
                'grupa_radova' => $item->grupa_radova,
                'pozicija' => $item->pozicija_predmera ?? $item->pozicija,
                'jedinica_mere' => $item->jedinica_mere,
                'kolicina' => $item->proverene_kolicine ?? $item->kolicina,
                'datum_isporuke' => $item->datum_isporuke,
                'datum_ugovaranja' => $item->datum_ugovaranja,
                'status' => $item->status,
                'napomena' => $item->napomena ?? $item->opis_materijala,
                'poslovni_partner_id' => $item->poslovni_partner_id,
                'poslovni_partner_name' => $item->poslovni_partner_id ? PoslovniPartner::find($item->poslovni_partner_id)->naziv : null,
            ];
        });

        return response()->json($items);
    }

    public function downloadTemplate(Project $project)
    {
        abort_unless($this->canView($project), 403, 'Nemate pristup planu nabavke ovog projekta.');

        $fileName = 'plan_nabavka_template_' . $project->id . '.xlsx';
        return Excel::download(new PlanNabavkaTemplateExport(), $fileName);
    }

    /**
     * Accept uploaded template file and store it for later import processing.
     */
    public function import(Request $request, Project $project)
    {
        $projectId = (int) $project->id;
        if (!$this->canImport($project)) {
            abort(403, 'Nemate dozvolu za import plana nabavke.');
        }
        if (PlanNabavka::where('project_id', $projectId)->where('status_verzije', 'draft')->exists()) {
            return back()->with('error', 'Već postoji DRAFT verzija. Potvrdite je pre uvoza nove verzije.');
        }

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:20480',
        ]);

        $file = $request->file('file');
        // dd($file);

        // store original upload
        // $path = $file->store("imports/plan_nabavka/{$projectId}");

        // import rows into DB
        try {
            $latest = PlanNabavka::where('project_id', $projectId)->max('verzija_br') ?? 0;
            $newVersion = (int) $latest + 1;
            $import = new PlanNabavkaImport($projectId, [
                'verzija_br' => $newVersion,
                'previous_verzija_br' => (int) $latest,
                'import_file_name' => $file ? $file->getClientOriginalName() : null,
                'import_date' => now(),
            ]);
            // pass the UploadedFile directly so the reader type can be detected
            Excel::import($import, $file);
            $created = PlanNabavka::where('project_id', $projectId)
                ->where('verzija_br', $newVersion)
                ->count();
            if ($created === 0) {
                return back()->with('error', 'Fajl nema nijednu popunjenu stavku za uvoz.');
            }
        } catch (\Throwable $e) {
            return back()->with('error', 'Greška pri importu: ' . $e->getMessage());
        }

        return redirect()
            ->route('plan-nabavka.project.show', ['project' => $projectId, 'verzija' => $newVersion])
            ->with('success', "Fajl je importovan u novu verziju {$newVersion} (DRAFT).");
    }

    public function createManualVersion(Request $request, Project $project)
    {
        abort_unless(
            $this->canEdit($project),
            403,
            'Nemate dozvolu za ručno kreiranje verzije plana nabavke.'
        );

        $projectId = (int) $project->id;
        $latestVersion = (int) (PlanNabavka::where('project_id', $projectId)->max('verzija_br') ?? 0);
        $hasDraft = PlanNabavka::where('project_id', $projectId)
            ->where('status_verzije', 'draft')
            ->exists();
        if ($hasDraft) {
            return back()->with('error', 'Već postoji DRAFT verzija. Potvrdite je pre kreiranja nove verzije.');
        }

        if ($latestVersion === 0) {
            $data = $request->validate([
                'pozicija_predmera' => 'nullable|string|max:255',
                'grupa_radova' => 'nullable|string|max:255',
                'pozicija' => 'required|string|max:255',
                'opis_materijala' => 'nullable|string|max:1000',
                'jedinica_mere' => 'nullable|string|max:50',
                'proverene_kolicine' => 'nullable',
                'datum_isporuke' => 'nullable|date',
                'datum_ugovaranja' => 'nullable|date',
                'status' => 'nullable|string|max:100',
                'napomena' => 'nullable|string|max:2000',
            ]);
            $quantity = $this->parseLocalizedNumber($data['proverene_kolicine'] ?? null);
            $positionNumber = null;
            if (! empty($data['pozicija_predmera'])) {
                $digits = preg_replace('/\D/', '', (string) $data['pozicija_predmera']);
                $positionNumber = $digits !== '' ? (int) $digits : null;
            }

            PlanNabavka::create([
                'project_id' => $projectId,
                'tender_id' => $project->tender_id,
                'verzija_br' => 1,
                'status_verzije' => 'draft',
                'tip_verzije' => 'manual',
                'is_changed' => true,
                'pozicija_predmera' => $positionNumber,
                'grupa_radova' => $data['grupa_radova'] ?? null,
                'pozicija' => $data['pozicija'],
                'opis_materijala' => $data['opis_materijala'] ?? null,
                'jedinica_mere' => $data['jedinica_mere'] ?? null,
                'proverene_kolicine' => $quantity,
                'kolicina' => $quantity,
                'datum_isporuke' => $data['datum_isporuke'] ?? null,
                'datum_ugovaranja' => $data['datum_ugovaranja'] ?? null,
                'status' => ($data['status'] ?? null) ?: 'Planirano',
                'napomena' => $data['napomena'] ?? null,
                'updated_by' => auth()->id(),
            ]);

            return redirect()
                ->route('plan-nabavka.project.show', ['project' => $projectId, 'verzija' => 1])
                ->with('success', 'Kreirana je prva ručna DRAFT verzija plana nabavke.');
        }

        $data = $request->validate([
            'source_version' => 'required|integer|min:1',
        ]);
        $sourceVersion = (int) $data['source_version'];
        $sourceRows = PlanNabavka::where('project_id', $projectId)
            ->where('verzija_br', $sourceVersion)
            ->orderBy('id')
            ->get();
        if ($sourceRows->isEmpty()) {
            return back()->with('error', 'Izabrana verzija ne postoji.');
        }

        $newVersion = $latestVersion + 1;
        DB::transaction(function () use ($sourceRows, $newVersion) {
            foreach ($sourceRows as $source) {
                $copy = $source->replicate([
                    'status_verzije',
                    'tip_verzije',
                    'copied_from_id',
                    'is_changed',
                    'potvrdjena_verzija_at',
                    'potvrdio_user_id',
                    'updated_by',
                    'import_file_name',
                    'import_file_google_id',
                    'import_date',
                ]);
                $copy->verzija_br = $newVersion;
                $copy->status_verzije = 'draft';
                $copy->tip_verzije = 'manual';
                $copy->copied_from_id = $source->id;
                $copy->is_changed = false;
                $copy->potvrdjena_verzija_at = null;
                $copy->potvrdio_user_id = null;
                $copy->updated_by = auth()->id();
                $copy->import_file_name = null;
                $copy->import_file_google_id = null;
                $copy->import_date = null;
                $copy->save();
            }
        });

        return redirect()
            ->route('plan-nabavka.project.show', ['project' => $projectId, 'verzija' => $newVersion])
            ->with('success', "Kreirana je ručna DRAFT verzija {$newVersion} kopiranjem verzije {$sourceVersion}.");
    }

    public function confirmVersion(Request $request, Project $project, $verzija)
    {
        $projectId = (int) $project->id;
        if (!$this->canEdit($project)) {
            abort(403, 'Nemate dozvolu za potvrdu verzije plana nabavke.');
        }

        $exists = PlanNabavka::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->exists();
        if (!$exists) {
            return back()->with('error', 'Verzija ne postoji.');
        }

        $already = PlanNabavka::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->where('status_verzije', 'confirmed')
            ->exists();
        if ($already) {
            return back()->with('success', 'Verzija je već potvrđena.');
        }

        $now = now();
        PlanNabavka::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->update([
                'status_verzije' => 'confirmed',
                'potvrdjena_verzija_at' => $now,
                'potvrdio_user_id' => auth()->id(),
            ]);

        return redirect()
            ->route('plan-nabavka.project.show', ['project' => $projectId, 'verzija' => $verzija])
            ->with('success', "Verzija {$verzija} je potvrđena.");
    }

    /**
     * Approve a plan item by assigning an already-approved offer to it and updating status.
     */
    public function approve(Request $request, PlanNabavka $plan)
    {
        $project = Project::findOrFail($plan->project_id);
        abort_unless($this->canEdit($project), 403, 'Nemate dozvolu za odobravanje stavke plana nabavke.');
        abort_if($plan->status_verzije !== 'draft', 422, 'Potvrđena verzija se ne može menjati.');

        // find an offer for this plan that is marked as approved (case-insensitive)
        $offer = PlanNabavkaOffer::where('plan_nabavka_id', $plan->id)
            ->whereRaw('LOWER(status) LIKE ?', ['%odobren%'])
            ->orderBy('id')
            ->first();

        if (! $offer) {
            return back()->with('error', 'Nema odobrene ponude za ovu stavku.');
        }

        // assign supplier/partner from the approved offer and update status
        $plan->poslovni_partner_id = $offer->poslovni_partner_id;
        $plan->status = 'Poruceno';
        $plan->save();

        return back()->with('success', 'Stavka je odobrena i dobavljač je dodeljen.');
    }
    public function updateItem(Request $request, PlanNabavka $plan)
    {
        $project = Project::findOrFail($plan->project_id);
        if (!$this->canEdit($project)) {
            abort(403, 'Nemate dozvolu za izmenu stavki plana nabavke.');
        }
        if ($plan->status_verzije !== 'draft') {
            return response()->json(['success' => false, 'message' => 'Ne možete menjati potvrđenu verziju.'], 422);
        }

        $data = $request->validate([
            'grupa_radova'         => 'nullable|string|max:255',
            'pozicija'             => 'nullable|string|max:255',
            'pozicija_predmera'    => 'nullable|string|max:255',
            'jedinica_mere'        => 'nullable|string|max:50',
            'proverene_kolicine'   => 'nullable',
            'datum_isporuke'       => 'nullable|date',
            'datum_ugovaranja'     => 'nullable|date',
            'status'               => 'nullable|string|max:100',
            'napomena'             => 'nullable|string',
            'opis_materijala'      => 'nullable|string',
            'poslovni_partner_id'  => 'nullable|integer|exists:poslovni_partners,id',
        ]);

        // Normalize localized number strings (e.g. "1.234,56" -> "1234.56", a "1234.56" ne diraj)
        if (array_key_exists('proverene_kolicine', $data)) {
            $data['proverene_kolicine'] = $this->parseLocalizedNumber($data['proverene_kolicine']);
        }

        // `pozicija` je NOT NULL u bazi — ne dozvoli prazno upisivanje
        if (array_key_exists('pozicija', $data) && ($data['pozicija'] === null || $data['pozicija'] === '')) {
            $data['pozicija'] = $data['pozicija_predmera'] ?? $plan->pozicija_predmera ?? $plan->pozicija ?? '';
            $data['pozicija'] = (string) $data['pozicija'];
        }

        $oldNapomena = (string) ($plan->napomena ?? '');
        $plan->fill($data);
        if ($plan->isDirty()) {
            if (array_key_exists('napomena', $data)) {
                app(PlanNabavkaNapomenaLogger::class)->logIfChanged(
                    $plan,
                    $oldNapomena,
                    (string) ($data['napomena'] ?? ''),
                    'plan_edit'
                );
            }
            $plan->updated_by = auth()->id();
            $plan->is_changed = true;
            $plan->save();
        }

        return response()->json([
            'success' => true,
            'plan'    => $plan->fresh(),
        ]);
    }
    public function index()
    {
        //
    }

    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        //
    }

    public function show(PlanNabavka $planNabavka)
    {
        //
    }

    public function edit(PlanNabavka $planNabavka)
    {
        //
    }

    public function update(Request $request, Project $project)
    {
        $projectId = (int) $project->id;
        if (!$this->canEdit($project)) {
            abort(403, 'Nemate dozvolu za izmenu plana nabavke.');
        }

        $verzija = (int) $request->input('verzija', $request->query('verzija', 0));
        if ($verzija <= 0) {
            $verzija = (int) (PlanNabavka::where('project_id', $projectId)->max('verzija_br') ?? 1);
        }

        $isDraft = PlanNabavka::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->where('status_verzije', 'draft')
            ->exists();
        if (!$isDraft) {
            return response()->json(['success' => false, 'message' => 'Ne možete menjati potvrđenu verziju.'], 422);
        }

        $plans = (array) $request->input('plans', []);
        foreach ($plans as $id => $fields) {
            $plan = PlanNabavka::where('project_id', $projectId)
                ->where('verzija_br', $verzija)
                ->where('id', $id)
                ->first();
            if (!$plan) continue;

            $changed = $this->diffPlanFields($plan, $fields);

            if (!empty($changed)) {
                // `pozicija` je NOT NULL u bazi — ako je korisnik obrisao, popuni iz pozicija_predmera
                if (array_key_exists('pozicija', $changed) && ($changed['pozicija'] === null || $changed['pozicija'] === '')) {
                    $changed['pozicija'] = (string) ($fields['pozicija_predmera'] ?? $plan->pozicija_predmera ?? $plan->pozicija ?? '');
                }

                if (array_key_exists('napomena', $changed)) {
                    app(PlanNabavkaNapomenaLogger::class)->logIfChanged(
                        $plan,
                        (string) ($plan->napomena ?? ''),
                        (string) ($changed['napomena'] ?? ''),
                        'plan_edit'
                    );
                }

                $changed['updated_by'] = auth()->id();
                $changed['is_changed'] = true;

                $plan->fill($changed);
                $plan->save();
            }
        }

        // Create new row if provided
        $new = (array) $request->input('new', []);
        if (!empty($new)) {
            $hasAny = collect($new)->filter(fn($v) => $v !== null && $v !== '')->isNotEmpty();
            if ($hasAny) {
                if (array_key_exists('proverene_kolicine', $new)) {
                    $new['proverene_kolicine'] = $this->parseLocalizedNumber($new['proverene_kolicine']);
                }

                // `pozicija` je NOT NULL u bazi; ako korisnik nije uneo, popuni iz pozicija_predmera (ili prazan string).
                $pozicijaVal = $new['pozicija'] ?? $new['pozicija_predmera'] ?? '';

                PlanNabavka::create([
                    'project_id' => (int) $projectId,
                    'tender_id' => $project->tender_id,
                    'verzija_br' => $verzija,
                    'status_verzije' => 'draft',
                    'tip_verzije' => 'manual',
                    'copied_from_id' => null,
                    'is_changed' => true,
                    'grupa_radova' => $new['grupa_radova'] ?? null,
                    'pozicija_predmera' => $new['pozicija_predmera'] ?? null,
                    'pozicija' => (string) $pozicijaVal,
                    'jedinica_mere' => $new['jedinica_mere'] ?? null,
                    'proverene_kolicine' => $new['proverene_kolicine'] ?? null,
                    'kolicina' => $new['proverene_kolicine'] ?? null,
                    'datum_isporuke' => $new['datum_isporuke'] ?? null,
                    'datum_ugovaranja' => $new['datum_ugovaranja'] ?? null,
                    'status' => $new['status'] ?? null,
                    'napomena' => $new['napomena'] ?? null,
                    'opis_materijala' => $new['opis_materijala'] ?? null,
                    'poslovni_partner_id' => $new['poslovni_partner_id'] ?? null,
                    'updated_by' => auth()->id(),
                ]);
            }
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }
        return back()->with('success', 'Plan je ažuriran.');
    }

    public function destroy(PlanNabavka $planNabavka)
    {
        $project = Project::findOrFail($planNabavka->project_id);
        abort_unless(
            PlanNabavkaAccess::canDelete(auth()->user(), $project),
            403,
            'Nemate dozvolu za brisanje stavki plana nabavke.'
        );
        abort_if($planNabavka->status_verzije !== 'draft', 422, 'Potvrđena verzija se ne može brisati.');

        $planNabavka->delete();

        return back()->with('success', 'Stavka je obrisana.');
    }

    public function storePlanOtpremnica(Request $request, PlanNabavka $plan)
    {
        $project = Project::findOrFail($plan->project_id);
        if (!$this->canManagePlanNabavkaOtpremnice($project)) {
            abort(403, 'Nemate dozvolu za dodavanje otpremnica.');
        }

        $request->validate([
            'broj_otpremnice' => 'nullable|string|max:191',
            'datum_otpremnice' => 'nullable|date',
            'dobavljac' => 'nullable|string|max:191',
            'napomena' => 'nullable|string',
            'fajl' => 'required|file|max:20480',
        ]);

        $uploadedFile = $request->file('fajl');
        $filename = $uploadedFile->getClientOriginalName();
        $googleFileId = null;

        $drivePath = '4.0 Izvođenje/4.06 Nabavka/4.06.01 Plan nabavke/Otpremnice/stavka-' . $plan->id;

        if ($project->google_refresh_token) {
            try {
                $googleCtrl = app(\App\Http\Controllers\GoogleAuthController::class);
                $result = $googleCtrl->upload($project, $request, $uploadedFile, $filename, null, $drivePath);
                $googleFileId = $result['id'] ?? null;
            } catch (\Throwable $e) {
                \Log::warning('Plan nabavka otpremnica Drive upload failed: ' . $e->getMessage());
            }
        }

        PlanNabavkaOtpremnica::create([
            'plan_nabavka_id' => $plan->id,
            'broj_otpremnice' => $request->input('broj_otpremnice'),
            'datum_otpremnice' => $request->input('datum_otpremnice'),
            'dobavljac' => $request->input('dobavljac'),
            'napomena' => $request->input('napomena'),
            'filename' => $filename,
            'google_file_id' => $googleFileId,
            'path' => $googleFileId,
            'created_by' => auth()->id(),
        ]);

        return back()->with('success', 'Otpremnica je sačuvana.');
    }

    public function replacePlanOtpremnica(Request $request, PlanNabavkaOtpremnica $planNabavkaOtpremnica)
    {
        $request->validate([
            'fajl' => 'required|file|max:20480',
        ]);

        $plan = $planNabavkaOtpremnica->planNabavka;
        if (!$plan) {
            abort(404);
        }
        $project = Project::findOrFail($plan->project_id);
        if (!$this->canManagePlanNabavkaOtpremnice($project)) {
            abort(403, 'Nemate dozvolu za izmenu otpremnice.');
        }

        if ($planNabavkaOtpremnica->google_file_id && $project->google_refresh_token) {
            try {
                $googleCtrl = app(\App\Http\Controllers\GoogleAuthController::class);
                $service = $googleCtrl->getDriveServiceForProject($project);
                $service->files->delete($planNabavkaOtpremnica->google_file_id);
            } catch (\Throwable $e) {
                \Log::warning('Failed to delete plan nabavka otpremnica from Drive: ' . $e->getMessage());
            }
        }

        $uploadedFile = $request->file('fajl');
        $filename = $uploadedFile->getClientOriginalName();
        $googleFileId = null;
        $drivePath = '4.0 Izvođenje/4.06 Nabavka/4.06.01 Plan nabavke/Otpremnice/stavka-' . $plan->id;

        if ($project->google_refresh_token) {
            try {
                $googleCtrl = app(\App\Http\Controllers\GoogleAuthController::class);
                $result = $googleCtrl->upload($project, $request, $uploadedFile, $filename, null, $drivePath);
                $googleFileId = $result['id'] ?? null;
            } catch (\Throwable $e) {
                \Log::warning('Plan nabavka otpremnica replace upload failed: ' . $e->getMessage());
            }
        }

        $planNabavkaOtpremnica->update([
            'filename' => $filename,
            'google_file_id' => $googleFileId,
            'path' => $googleFileId,
        ]);

        return back()->with('success', 'Otpremnica je zamenjena novim fajlom.');
    }

    public function destroyPlanOtpremnica(PlanNabavkaOtpremnica $planNabavkaOtpremnica)
    {
        $plan = $planNabavkaOtpremnica->planNabavka;
        $project = $plan ? Project::find($plan->project_id) : null;
        if (!$project || !$this->canManagePlanNabavkaOtpremnice($project)) {
            abort(403, 'Nemate dozvolu za brisanje otpremnice.');
        }

        if ($planNabavkaOtpremnica->google_file_id && $project && $project->google_refresh_token) {
            try {
                $googleCtrl = app(\App\Http\Controllers\GoogleAuthController::class);
                $service = $googleCtrl->getDriveServiceForProject($project);
                $service->files->delete($planNabavkaOtpremnica->google_file_id);
            } catch (\Throwable $e) {
                \Log::warning('Failed to delete plan nabavka otpremnica from Drive: ' . $e->getMessage());
            }
        }

        $planNabavkaOtpremnica->delete();

        return back()->with('success', 'Otpremnica obrisana.');
    }
}
