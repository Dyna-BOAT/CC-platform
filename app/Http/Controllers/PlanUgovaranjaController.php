<?php

namespace App\Http\Controllers;

use App\Exports\PlanUgovaranjaExport;
use App\Models\DinamikaIzvodjenja;
use App\Models\DinamikaIzvodjenjaHistory;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\ListaPonuda;
use App\Models\PlanUgovaranja;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\Tender;
use App\Models\UgovorPodizvodjac;
use App\Models\SituacijaUlazna;
use App\Models\SituacijaIzlazna;
use App\Models\UgovorGkKolicina;
use App\Models\UgovorGkKolicinaRealizacija;
use App\Services\Finance\GanttCashflowPsitService;
use App\Services\Finance\GanttPlanAvansService;
use App\Services\Finance\GkPredmerPozicijaProgress;
use App\Services\Finance\IzlaznaSituacijaObracunService;
use App\Services\Finance\OdobrenaPonudaExtractException;
use App\Services\Finance\OdobrenaPonudaKolicinaExtractor;
use App\Services\Predmer\GanttIzvodjenjeNabavkaCoverageService;
use App\Services\Predmer\OfferComparisonKooperantStavke;
use App\Services\Predmer\OdobrenaPonudaPredmerKatService;
use App\Services\Predmer\PredmerKategorijaMatcher;
use App\Services\Predmer\PredmerOdobrenaPonudaGapService;
use App\Models\UgovorInvestitor;
use App\Services\Finance\UlaznaFakturaUgovorSaldo;
use App\Support\SrAmountFormat;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

class PlanUgovaranjaController extends Controller
{
    /**
     * Parse "64.344,00" (evropski format) u broj za MySQL decimal kolonu.
     */
    private static function parseLocalizedDecimal($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) && is_numeric($value)) {
            return (float) $value;
        }
        $v = trim((string) $value);
        $v = str_replace(["\xc2\xa0", ' ', '.'], '', $v);
        $v = str_replace(',', '.', $v);
        $v = preg_replace('/[^0-9.\-]/', '', $v);
        return $v === '' ? null : (float) $v;
    }

    public function updateDocumentCurrency(Request $request, $fileId)
    {
        $request->validate([
            'currency' => 'required|in:RSD,EUR'
        ]);

        $file = \App\Models\PlanUgovaranjaFile::findOrFail($fileId);
        $file->currency = $request->input('currency');
        $file->save();

        if ($request->ajax()) {
            return response()->json(['success' => true, 'currency' => $file->currency]);
        }

        return redirect()->back()->with('success', 'Valuta fajla uspešno ažurirana.');
    }
    public function uploadFiles(Request $request, PlanUgovaranja $plan)
    {
        $googleAuthController = new GoogleAuthController();

        if ($request->hasFile('odobrena_ponuda')) {
            $file = $request->file('odobrena_ponuda');
            if ($file instanceof \Illuminate\Http\UploadedFile) {
                $fileName = $file->getClientOriginalName();

                $ugovor = $googleAuthController->upload(
                    Project::find($plan->project_id),
                    new Request(),
                    $file,
                    $fileName,
                    null,
                    '1.0 Administracija/1.10 Ponude/1.10.1 Odobrene ponude/Podizvođači'
                );

                // Izvlači ID iz Google Drive objekta ako je objekat
                $googleFileId = is_object($ugovor) ? $ugovor->id : $ugovor;
                $plan->files()->updateOrCreate(
                    ['type' => 'odobrena_ponuda'],
                    ['filename' => $file->getClientOriginalName(), 'google_file_id' => $googleFileId]
                );
            }
        }

        if ($request->hasFile('analiza')) {
            $file = $request->file('analiza');
            if ($file instanceof \Illuminate\Http\UploadedFile) {
                $fileName =  $file->getClientOriginalName();

                $analiza = $googleAuthController->upload(
                    Project::find($plan->project_id),
                    new Request(),
                    $file,
                    $fileName,
                    null,
                    '1.0 Administracija/1.10 Ponude/1.10.3 Analiza ponuda/Podizvođači'
                );

                // Izvlači ID iz Google Drive povratne vrednosti (array | object | string)
                if (is_array($analiza)) {
                    $googleFileId = $analiza['id'] ?? null;
                } elseif (is_object($analiza)) {
                    $googleFileId = $analiza->id ?? null;
                } else {
                    $googleFileId = $analiza;
                }
                $plan->files()->updateOrCreate(
                    ['type' => 'analiza'],
                    ['filename' => $file->getClientOriginalName(), 'google_file_id' => $googleFileId]
                );
            }
        }

        return redirect()->back()->with('success', 'Fajlovi uspešno uploadovani.');
    }
    /**
     * Delete a plan ugovaranja item
     */
    public function deleteStavka($id)
    {
        // permission check
        if (!auth()->user()->hasAnyRole(['admin', 'Koordinator projekta', 'Rukovodilac radova na gradilištu AG'])) {
            abort(403, 'Nemate dozvolu za brisanje plana.');
        }

        $plan = PlanUgovaranja::with('files')->find($id);
        if (!$plan) {
            return request()->ajax()
                ? response()->json(['error' => 'Stavka ne postoji.'], 404)
                : redirect()->back()->with('error', 'Stavka plana ne postoji.');
        }

        try {
            DB::transaction(function () use ($plan) {
                // snapshot za log
                $logData = $plan->toArray();
                $logData['files'] = $plan->files->map(function ($f) {
                    return [
                        'id' => $f->id,
                        'filename' => $f->filename,
                        'google_file_id' => $f->google_file_id,
                        'type' => $f->type,
                        'value' => $f->value,
                        'currency' => $f->currency ?? null,
                        'created_at' => $f->created_at?->toDateTimeString(),
                    ];
                })->toArray();

                $payload = [
                    'project_id' => $plan->project_id,
                    'plan_ugovaranja_id' => $plan->id,
                    'deleted_by' => auth()->id(),
                    'deleted_at' => now()->toDateTimeString(),
                    'data' => $logData,
                ];

                // log u kanal plan_deletions (podesite kanal u config/logging.php ako nije)
                if (config('logging.channels.plan_deletions')) {
                    Log::channel('plan_deletions')->info('PlanUgovaranja deleted', $payload);
                } else {
                    Log::info('PlanUgovaranja deleted', $payload);
                }

                // brišemo samo zapise fajlova iz baze (ne brišemo Drive fajlove)
                // $plan->files()->delete();

                // brišemo stavku
                $plan->delete();
            });

            if (request()->ajax()) {
                return response()->json(['success' => true]);
            }

            return redirect()->back()->with('success', 'Stavka plana uspešno obrisana.');
        } catch (\Throwable $e) {
            Log::error('Failed deleting plan ugovaranja: ' . $e->getMessage(), ['exception' => $e]);
            if (request()->ajax()) {
                return response()->json(['error' => 'Greška pri brisanju stavke.'], 500);
            }

            return redirect()->back()->with('error', 'Greška pri brisanju stavke plana.');
        }
    }

    /**
     * Soft-delete a plan item (mark deleted_at).
     */
    public function softDeleteStavka($id)
    {
        if (!auth()->user()->hasAnyRole(['admin', 'Koordinator projekta', 'Rukovodilac radova na gradilištu AG'])) {
            abort(403, 'Nemate dozvolu za brisanje plana.');
        }

        $plan = PlanUgovaranja::find($id);
        if (!$plan) {
            return request()->ajax()
                ? response()->json(['error' => 'Stavka ne postoji.'], 404)
                : redirect()->back()->with('error', 'Stavka plana ne postoji.');
        }

        try {
            $plan->delete(); // with SoftDeletes on model this will set deleted_at

            if (request()->ajax()) {
                return response()->json(['success' => true]);
            }

            return redirect()->back()->with('success', 'Stavka plana uspješno obrisana (soft delete).');
        } catch (\Throwable $e) {
            Log::error('Failed soft-deleting plan ugovaranja: ' . $e->getMessage(), ['exception' => $e]);
            if (request()->ajax()) {
                return response()->json(['error' => 'Greška pri brisanju stavke.'], 500);
            }
            return redirect()->back()->with('error', 'Greška pri brisanju stavke plana.');
        }
    }

    /**
     * Update a single plan item (partial update via AJAX or form).
     */
    public function updateStavka(Request $request, $id)
    {
        if (!auth()->user()->can('update', PlanUgovaranja::class) && !auth()->user()->hasAnyRole(['admin', 'Koordinator projekta'])) {
            abort(403, 'Nemate dozvolu za ažuriranje plana.');
        }

        $plan = PlanUgovaranja::find($id);
        if (!$plan) {
            return request()->ajax()
                ? response()->json(['error' => 'Stavka ne postoji.'], 404)
                : redirect()->back()->with('error', 'Stavka plana ne postoji.');
        }

        $allowed = [
            'status', 'kooperant', 'pocetak_ir', 'kraj_ir', 'potpisivanje_ugovora', 'vrednost_radova', 'napomene', 'nominovani_kooperanti'
        ];

        $data = array_intersect_key($request->only($allowed), array_flip($allowed));

        try {
            $plan->update($data);

            if ($request->ajax()) {
                return response()->json(['success' => true, 'plan' => $plan]);
            }
            return redirect()->back()->with('success', 'Stavka ažurirana.');
        } catch (\Throwable $e) {
            Log::error('Failed updating plan stavka: ' . $e->getMessage(), ['exception' => $e]);
            if ($request->ajax()) {
                return response()->json(['error' => 'Greška pri ažuriranju stavke.'], 500);
            }
            return redirect()->back()->with('error', 'Greška pri ažuriranju stavke.');
        }
    }

    public function planUgovaranjaExport(Request $request, $projectName)
    {
        $logo = $request->input('logo');
        $items = $request->input('items', []);
        $data = [];

        foreach ($items as $plan) {
            // ensure $plan is an array and provide defaults for missing keys
            if (!is_array($plan)) continue;
            $data[] = [
                $plan['grupa_radova'] ?? $plan['grupa'] ?? '',
                $plan['status'] ?? '',
                $plan['kooperant'] ?? '',
                // $plan['razlog_odbijanja_ponude'] ?? '',
                $plan['potpisivanje_ugovora'] ?? '',
                $plan['pocetak_ir'] ?? '',
                $plan['krajnji_datum_odobrenje_podizvodjaca'] ?? '',
                $plan['sifra'] ?? '',
                $plan['sifra_ugovaranja'] ?? '',
            ];
        }

        return Excel::download(new PlanUgovaranjaExport(
            $data,
            $projectName,
            '',
            $logo
        ), 'plan_ugovaranja.xlsx');
    }

    /**
     * Download an filled Excel template for Plan Ugovaranja (headers only)
     */
    public function downloadTemplate(Project $project)
    {
        $logo = app(\App\Services\CompanyBrandService::class)->logoAbsolutePath();

        // Pull existing plan items for this project to prefill the template
        $items = PlanUgovaranja::where('project_id', $project->id)
            ->orderBy('id')
            ->get();

        $data = [];
        foreach ($items as $item) {
            $data[] = [
                $item->grupa_radova ?? '',
                $item->status ?? '',
                $item->kooperant ?? '',
                $item->potpisivanje_ugovora ?? '',
                $item->pocetak_ir ?? '',
                $item->krajnji_datum_odobrenje_podizvodjaca ?? '',
            ];
        }

        return Excel::download(new PlanUgovaranjaExport($data, $project->name, '', $logo), 'plan_ugovaranja_template.xlsx');
    }
    public function index(Project $project, Request $request)
    {
        $project = Project::findOrFail($project->id);
        $maxVerzija = PlanUgovaranja::where('project_id', $project->id)
            ->max('verzija_dinamike_br');

        // Determine selected dinamika version only when provided in query
        $selectedVerzija = $request->has('verzija') ? intval($request->input('verzija')) : null;

        // Available dinamika versions for this project (from imported dinamika)
        $versions = DinamikaIzvodjenja::where('project_id', $project->id)
            ->distinct()
            ->orderBy('verzija_br')
            ->pluck('verzija_br')
            ->filter()
            ->values()
            ->all();

        // Find otpis (missing) history entries for the latest dinamika version
        $missingItems = collect();
        if ($maxVerzija) {
            $targetVerzijaForMissing = $selectedVerzija ?? $maxVerzija;
            $missingHistory = DinamikaIzvodjenjaHistory::where('verzija_br', $targetVerzijaForMissing)
                ->where('change_type', 'otpis')
                ->orderBy('created_at', 'desc')
                ->get();

            $missingItems = $missingHistory->map(function ($h) {
                $plan = PlanUgovaranja::find($h->plan_ugovaranja_id);
                return [
                    'plan_id' => $h->plan_ugovaranja_id,
                    'verzija' => $h->verzija_br,
                    'created_at' => $h->created_at,
                    'sifra' => $plan->sifra ?? null,
                    'grupa' => $plan->grupaRadova->naziv ?? null,
                    'opis' => $plan->opis ?? null,
                ];
            });
        }

        // Query za plan ugovaranja sa relacijama i fajlovima
        $planQuery = PlanUgovaranja::where('project_id', $project->id)
            ->with([
                'grupaRadova',
                'vrstaRadova',
                'pozicijaRadova',
                'files',
                'poslednjiUgovorPodizvodjac.partner',
                'ugovoriPodizvodjaca.partner',
                'ugovoriPodizvodjaca.aneksi',
                'ugovoriPodizvodjaca.odobrenaPonudaFile',
                'dinamike.grupaRadova',
                'dinamike.vrstaRadova',
                'dinamike.pozicijaRadova',
                'dinamike.podpozicijaRadova',
                'odobrenaPonuda',
                'odobrenaListaPonuda.poslovniPartner',
            ]);
        // dd($request->all());
        // FILTER po grupi radova
        if ($request->filled('grupa')) {
            $grupa = $request->grupa;
            $planQuery->whereHas('grupaRadova', function ($q) use ($grupa) {
                $q->where('naziv', 'like', "%$grupa%");
            });
        }

        // FILTER po kooperantu
        if ($request->filled('kooperant')) {
            $kooperant = $request->kooperant;
            $planQuery->where('kooperant', 'like', "%$kooperant%");
        }

        // FILTER po statusu
        if ($request->filled('status')) {
            $status = $request->status;
            $planQuery->where('status', $status);
        }

        // FILTER po vrsti radova / opis (matches relation `vrstaRadova->naziv` or plan opis)
        if ($request->filled('vrsta_opis')) {
            $qtxt = $request->vrsta_opis;
            $planQuery->where(function ($q) use ($qtxt) {
                $q->whereHas('vrstaRadova', function ($q2) use ($qtxt) {
                    $q2->where('naziv', 'like', "%{$qtxt}%");
                })
                ->orWhere('opis', 'like', "%{$qtxt}%");
            });
        }

        // Dobij filtrirane podatke
        // If a specific dinamika version is selected, limit plans to those present in that version
        if (!empty($selectedVerzija)) {
            // collect dinamika rows for this project+version
            $dinRows = DinamikaIzvodjenja::where('project_id', $project->id)
                ->where('verzija_br', $selectedVerzija)
                ->get();

            $planIds = $dinRows->pluck('plan_ugovaranja_id')->filter()->unique()->values()->all();
            $sifras = $dinRows->pluck('sifra')->filter()->unique()->values()->all();

            $planQuery->where(function ($q) use ($planIds, $sifras) {
                if (!empty($planIds)) {
                    $q->whereIn('id', $planIds);
                }
                if (!empty($sifras)) {
                    $q->orWhereIn('sifra', $sifras);
                }
            });
        }

        $planUgovaranja = $planQuery->orderBy('id')->get();

        // Compute status of each plan item relative to the previous dinamika version
        $planStatuses = [];
        $prevVerzija = $selectedVerzija ? intval($selectedVerzija) - 1 : null;
        foreach ($planUgovaranja as $p) {
            $status = 'bez_promene';
            if ($selectedVerzija) {
                $hasSelected = DinamikaIzvodjenja::where('plan_ugovaranja_id', $p->id)
                    ->where('verzija_br', $selectedVerzija)
                    ->exists();

                $hasPrev = $prevVerzija ? DinamikaIzvodjenja::where('plan_ugovaranja_id', $p->id)
                    ->where('verzija_br', $prevVerzija)
                    ->exists() : false;

                if ($hasSelected && !$hasPrev) {
                    $status = 'nova';
                } else {
                    $hist = DinamikaIzvodjenjaHistory::where('plan_ugovaranja_id', $p->id)
                        ->where('verzija_br', $selectedVerzija)
                        ->first();
                    if ($hist && $hist->hasFieldChanges()) {
                        $status = 'izmenjeno';
                    }
                }
            }
            $planStatuses[$p->id] = $status;
        }

        // Odobrene ponude za projekat
        $odobrenaPonuda = ListaPonuda::where('project_id', $project->id)
            ->where('finalna', 'yes')
            ->with('poslovniPartner', 'grupaRadova', 'vrstaRadova', 'pozicijaRadova')
            ->get();

        // info about the selected version (import metadata)
        $versionInfo = null;
        if ($selectedVerzija) {
            $versionInfo = DinamikaIzvodjenja::where('project_id', $project->id)
                ->where('verzija_br', $selectedVerzija)
                ->whereNotNull('import_date')
                ->orderBy('import_date', 'desc')
                ->first();
        }

        $izlaznaBoq = app(\App\Services\Predmer\IzlaznaPonudaBoqResolver::class)->resolve($project);
        $docCheckService = app(\App\Services\PlanUgovaranja\PlanUgovaranjaDocCheckService::class);
        $docCheckPassedByPlan = [];
        foreach ($planUgovaranja as $p) {
            $docCheckPassedByPlan[$p->id] = $docCheckService->allRequiredPassed($p);
        }

        return view('plan.ugovaranja.karticni_prikaz', compact(
            'planUgovaranja',
            'project',
            'izlaznaBoq',
            'docCheckPassedByPlan',
            'maxVerzija',
            'odobrenaPonuda',
            'versions',
            'missingItems',
            'selectedVerzija',
            'versionInfo'
        ));
    }

    /**
     * Detaljan pregled stavki dinamike za jednu stavku plana.
     */
    public function showDinamika(PlanUgovaranja $plan)
    {
        $project = Project::findOrFail($plan->project_id);

        $plan->loadMissing([
            'poslednjiUgovorPodizvodjac',
            'grupaRadova',
            'vrstaRadova',
            'pozicijaRadova',
            'podpozicijaRadova',
        ]);

        $dinamike = $plan->dinamike()
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova'])
            ->orderBy('verzija_br')
            ->orderBy('pocetak_ir')
            ->get();

        $odobrenaListaId = $plan->odobrena_lista_ponuda_id;
        $uOdobrenojPonudi = $dinamike->filter(function ($d) use ($odobrenaListaId) {
            return $odobrenaListaId
                && (int) ($d->odobrena_lista_ponuda_id ?? 0) === (int) $odobrenaListaId;
        });
        $dinamikaZbirUOdnosiUOdobrenojPonudi = (float) $uOdobrenojPonudi->sum(function ($d) {
            return (float) ($d->planirana_vrednost_radova ?? 0);
        });
        $dinamikaBrojUOdnosiUOdobrenojPonudi = $uOdobrenojPonudi->count();

        $saPotpisanimUgovorom = $dinamike->filter(function ($d) {
            return $d->potpisivanje_ugovora !== null && $d->potpisivanje_ugovora !== '';
        });
        $dinamikaZbirSaUgovoromPodizvodjaca = (float) $saPotpisanimUgovorom->sum(function ($d) {
            return (float) ($d->planirana_vrednost_radova ?? 0);
        });
        $dinamikaBrojSaUgovoromPodizvodjaca = $saPotpisanimUgovorom->count();

        $ugovorPodizvodjacVrednost = optional($plan->poslednjiUgovorPodizvodjac)->vrednost;

        $canUnlinkDinamika = auth()->user()?->hasAnyRole([
            'admin',
            'superadmin',
            'Koordinator projekta',
            'Plan i analiza',
            'Plan i anlaiza',
        ]) ?? false;

        $grupe = \App\Models\Kategorije\GrupaRadova::orderBy('sifra')->orderBy('naziv')->get(['id', 'sifra', 'naziv']);
        $vrste = \App\Models\Kategorije\VrstaRadova::orderBy('sifra')->orderBy('naziv')->get(['id', 'grupa_radova_id', 'sifra', 'naziv']);
        $pozicije = \App\Models\Kategorije\PozicijaRadova::orderBy('sifra')->orderBy('naziv')->get(['id', 'vrsta_radova_id', 'sifra', 'naziv']);
        $podpozicije = \App\Models\Kategorije\PodpozicijaRadova::orderBy('sifra')->orderBy('naziv')->get(['id', 'pozicija_radova_id', 'sifra', 'naziv']);

        return view('plan.ugovaranja.dinamika', compact(
            'plan',
            'project',
            'dinamike',
            'dinamikaZbirUOdnosiUOdobrenojPonudi',
            'dinamikaBrojUOdnosiUOdobrenojPonudi',
            'dinamikaZbirSaUgovoromPodizvodjaca',
            'dinamikaBrojSaUgovoromPodizvodjaca',
            'ugovorPodizvodjacVrednost',
            'canUnlinkDinamika',
            'grupe',
            'vrste',
            'pozicije',
            'podpozicije'
        ));
    }

    private function canManagePlanDinamikaLinks(): bool
    {
        return (bool) (auth()->user()?->hasAnyRole([
            'admin',
            'superadmin',
            'Koordinator projekta',
            'Plan i analiza',
            'Plan i anlaiza',
        ]));
    }

    /**
     * Izmena kategorija radova na stavci plana.
     */
    public function updatePlanKategorije(Request $request, PlanUgovaranja $plan)
    {
        if (!$this->canManagePlanDinamikaLinks()) {
            abort(403, 'Nemate dozvolu za izmenu kategorija plana.');
        }

        $data = $request->validate([
            'grupa_radova_id' => 'nullable|exists:grupa_radovas,id',
            'vrsta_radova_id' => 'nullable|exists:vrsta_radovas,id',
            'pozicija_radova_id' => 'nullable|exists:pozicija_radovas,id',
            'podpozicija_radova_id' => 'nullable|exists:podpozicija_radovas,id',
        ]);

        $plan->grupa_radova_id = $data['grupa_radova_id'] ?? null;
        $plan->vrsta_radova_id = $data['vrsta_radova_id'] ?? null;
        $plan->pozicija_radova_id = $data['pozicija_radova_id'] ?? null;
        if (Schema::hasColumn('plan_ugovaranjas', 'podpozicija_radova_id')) {
            $plan->podpozicija_radova_id = $data['podpozicija_radova_id'] ?? null;
        }
        $plan->save();

        return redirect()
            ->route('plan-ugovaranja.show-dinamika', $plan)
            ->with('success', 'Kategorije radova na planu #' . $plan->id . ' su ažurirane.');
    }

    /**
     * Izmena kategorija radova na stavci dinamike vezanoj za plan (admin korekcija).
     */
    public function updateDinamikaKategorije(Request $request, PlanUgovaranja $plan, DinamikaIzvodjenja $dinamika)
    {
        if (!$this->canManagePlanDinamikaLinks()) {
            abort(403, 'Nemate dozvolu za izmenu kategorija stavke dinamike.');
        }

        if ((int) $dinamika->project_id !== (int) $plan->project_id) {
            abort(404);
        }

        $linkedViaFk = (int) ($dinamika->plan_ugovaranja_id ?? 0) === (int) $plan->id;
        $linkedViaPivot = false;
        if (Schema::hasTable('dinamika_plan_links')) {
            $linkedViaPivot = DB::table('dinamika_plan_links')
                ->where('plan_id', $plan->id)
                ->where('dinamika_id', $dinamika->id)
                ->exists();
        }
        if (!$linkedViaFk && !$linkedViaPivot) {
            return redirect()
                ->route('plan-ugovaranja.show-dinamika', $plan)
                ->with('error', 'Stavka dinamike nije povezana sa ovim planom.');
        }

        $data = $request->validate([
            'grupa_radova_id' => 'required|exists:grupa_radovas,id',
            'vrsta_radova_id' => 'nullable|exists:vrsta_radovas,id',
            'pozicija_radova_id' => 'nullable|exists:pozicija_radovas,id',
            'podpozicija_radova_id' => 'nullable|exists:podpozicija_radovas,id',
        ]);

        $dinamika->grupa_radova_id = $data['grupa_radova_id'];
        $dinamika->vrsta_radova_id = $data['vrsta_radova_id'] ?? null;
        $dinamika->pozicija_radova_id = $data['pozicija_radova_id'] ?? null;
        $dinamika->podpozicija_radova_id = $data['podpozicija_radova_id'] ?? null;
        if (Schema::hasColumn('dinamika_izvodjenjas', 'updated_by')) {
            $dinamika->updated_by = auth()->id();
        }
        if (Schema::hasColumn('dinamika_izvodjenjas', 'is_changed')) {
            $dinamika->is_changed = true;
        }
        $dinamika->save();

        return redirect()
            ->route('plan-ugovaranja.show-dinamika', $plan)
            ->with('success', 'Kategorije stavke dinamike #' . $dinamika->id . ' su ažurirane.');
    }

    /**
     * Skini stavku dinamike sa stavke plana ugovaranja (FK + pivot veze).
     */
    public function unlinkDinamika(PlanUgovaranja $plan, DinamikaIzvodjenja $dinamika)
    {
        if (!$this->canManagePlanDinamikaLinks()) {
            abort(403, 'Nemate dozvolu da skidate stavke dinamike sa plana.');
        }

        if ((int) $dinamika->project_id !== (int) $plan->project_id) {
            abort(404);
        }

        $linkedViaFk = (int) ($dinamika->plan_ugovaranja_id ?? 0) === (int) $plan->id;
        $linkedViaPivot = false;
        if (Schema::hasTable('dinamika_plan_links')) {
            $linkedViaPivot = DB::table('dinamika_plan_links')
                ->where('plan_id', $plan->id)
                ->where('dinamika_id', $dinamika->id)
                ->exists();
        }

        if (!$linkedViaFk && !$linkedViaPivot) {
            return redirect()
                ->route('plan-ugovaranja.show-dinamika', $plan)
                ->with('error', 'Stavka dinamike nije povezana sa ovim planom.');
        }

        DB::transaction(function () use ($plan, $dinamika, $linkedViaFk) {
            if (Schema::hasTable('dinamika_plan_links')) {
                DB::table('dinamika_plan_links')
                    ->where('plan_id', $plan->id)
                    ->where('dinamika_id', $dinamika->id)
                    ->delete();
            }

            if ($linkedViaFk) {
                $dinamika->plan_ugovaranja_id = null;
                $dinamika->odobrena_lista_ponuda_id = null;
                $dinamika->updated_by = auth()->id();
                $dinamika->save();
            }

            // Osveži opseg datuma na planu prema preostalim vezama
            $remaining = DinamikaIzvodjenja::where('project_id', $plan->project_id)
                ->where('plan_ugovaranja_id', $plan->id)
                ->get(['pocetak_ir', 'kraj_ir']);
            if ($remaining->isNotEmpty()) {
                $plan->pocetak_ir = $remaining->min('pocetak_ir');
                if (Schema::hasColumn('plan_ugovaranjas', 'kraj_ir')) {
                    $plan->kraj_ir = $remaining->max('kraj_ir');
                }
                $plan->save();
            }
        });

        return redirect()
            ->route('plan-ugovaranja.show-dinamika', $plan)
            ->with('success', 'Stavka dinamike #' . $dinamika->id . ' je skinuta sa plana.');
    }

    /**
     * Reusable helper: fetch dinamika stavke for a project and optional version.
     * Returns a collection of DinamikaIzvodjenja with relations loaded.
     */
    public static function fetchDinamikaForProject(int $projectId, ?int $selectedVerzija = null)
    {
        // determine latest version if no explicit selected version
        $latestVersion = DinamikaIzvodjenja::where('project_id', $projectId)->max('verzija_br');

        if ($selectedVerzija) {
            $targetVerzija = $selectedVerzija;
        } else {
            $targetVerzija = $latestVersion && $latestVersion > 0 ? $latestVersion : null;
        }

        $query = DinamikaIzvodjenja::with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova'])
            ->where('project_id', $projectId)
            ->orderBy('pocetak_ir');

        if ($targetVerzija) {
            $query->where('verzija_br', $targetVerzija);
        }

        return $query->get();
    }
    // public function index(Project $project, Request $request)
    // {
    //     $project = Project::find($project->id);
    //     $maxVerzija = PlanUgovaranja::where('project_id', $project->id)
    //         ->max('verzija_dinamike_br');
    //     $planUgovaranja = PlanUgovaranja::where('project_id', $project->id)->with('grupaRadova', 'vrstaRadova', 'pozicijaRadova')->get();

    //     $odobrenaPonuda = ListaPonuda::where('project_id', $project->id)->where('finalna', 'yes')->with('poslovniPartner', 'grupaRadova', 'vrstaRadova', 'pozicijaRadova')->get();

    //     return view('plan.ugovaranja.karticni_prikaz', compact('planUgovaranja', 'project', 'maxVerzija', 'odobrenaPonuda'));
    // }

    // public function index(Project $project)
    // {
    //     $project = Project::find($project->id);

    //     $maxVerzija = PlanUgovaranja::where('project_id', $project->id)
    //         ->max('verzija_dinamike_br');

    //     $planUgovaranja = PlanUgovaranja::where('project_id', $project->id)
    //         ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
    //         ->get();

    //     $odobrenaPonuda = ListaPonuda::where('project_id', $project->id)
    //         ->where('finalna', 'yes')
    //         ->with(['poslovniPartner', 'grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'documents'])
    //         ->get();

    //     $planPonudeMap = $planUgovaranja->mapWithKeys(function ($plan) use ($odobrenaPonuda) {
    //         $matching = $odobrenaPonuda->filter(function ($ponuda) use ($plan) {
    //             return ($ponuda->grupa_radova == $plan->grupaRadova->naziv ?? '')
    //                 && ($plan->vrstaRadova->naziv ? in_array($plan->vrstaRadova->naziv, $ponuda->vrstaRadova->pluck('naziv')->toArray()) : true)
    //                 && ($plan->pozicijaRadova->naziv ? in_array($plan->pozicijaRadova->naziv, $ponuda->pozicijaRadova->pluck('naziv')->toArray()) : true);
    //         });
    //         return [$plan->id => $matching];
    //     });



    //     return view('plan.ugovaranja.karticni_prikaz', compact(
    //         'planUgovaranja',
    //         'project',
    //         'maxVerzija',
    //         'odobrenaPonuda',
    //         'planPonudeMap'
    //     ));
    // }


    public function show(Project $project)
    {
        $projectPlan = Project::find($project);

        return view('plan.ugovaranja.index', compact('project'));
    }

    // public function store(Request $request)
    // {
    //     // dd($request->all());
    //     if ($request->export == 1) {
    //         return $this->planUgovaranjaExport($request, $request->project_name);
    //     }

    //     $items = $request->input('items', []);
    //     $projectId = $request->project_id; // iz requesta
    //     // dd($items);
    //     foreach ($items as $index => $item) {
    //         if (empty($item['grupa_radova'])) {
    //             continue;
    //         }
    //         $planId = $item['plan_id'] ?? null;
    //         $item['project_id'] = $projectId;
    //         $item['user_id'] = $item['user_id'] ?? auth()->id(); // ako već nije setovano

    //         $file = $request->file("items.$index.predlog_ugovaranja");
    //         $ugovor = $request->file("items.$index.ugovor");

    //         if ($file instanceof \Illuminate\Http\UploadedFile) {
    //             // Dodaj timestamp u ime fajla
    //             $timestamp = now()->format('Ymd_His');
    //             $fileName = $timestamp . '_' . $file->getClientOriginalName();

    //             // Poziv postojećeg Google upload metoda
    //             $googleAuthController = new GoogleAuthController();
    //             // $googleAuthController->upload(Project::find($projectId), new Request([
    //             //     'file' => $file,
    //             //     'current_path' => 'Ponude/Ugovaranja'
    //             // ]));
    //             /** @var \Illuminate\Http\UploadedFile|null $uploadedFile */
    //             $uploadedFile = $request->file("items.$index.predlog_ugovaranja");
    //             $request = new Request();
    //             $googleAuthController->upload(Project::find($projectId), $request, $uploadedFile, $fileName, null, 'Ponude/PredlogUgovaranja');

    //             // Sačuvaj ime fajla u item-u (ili webViewLink)
    //             $item['predlog_ugovaranja'] = $fileName;
    //         }

    //          if ($ugovor instanceof \Illuminate\Http\UploadedFile) {
    //             // Dodaj timestamp u ime fajla
    //             $timestamp = now()->format('Ymd_His');
    //             $fileName = $timestamp . '_' . $file->getClientOriginalName();

    //             // Poziv postojećeg Google upload metoda
    //             $googleAuthController = new GoogleAuthController();
    //             // $googleAuthController->upload(Project::find($projectId), new Request([
    //             //     'file' => $file,
    //             //     'current_path' => 'Ponude/Ugovaranja'
    //             // ]));
    //             /** @var \Illuminate\Http\UploadedFile|null $uploadedFile */
    //             $uploadedFile = $request->file("items.$index.ugovor");
    //             $request = new Request();
    //             $googleAuthController->upload(Project::find($projectId), $request, $uploadedFile, $fileName, null, '000 Administracija/040 Ugovori/Podizvođači');

    //             // Sačuvaj ime fajla u item-u (ili webViewLink)
    //             $item['ugovor'] = $fileName;
    //         }

    //         // Kreiranje ili ažuriranje plana
    //         if (is_null($planId)) {
    //             PlanUgovaranja::create($item);
    //         } else {
    //             $existingPlan = PlanUgovaranja::find($planId);
    //             if ($existingPlan) {
    //                 $existingPlan->update($item);
    //             }
    //         }
    //     }

    //     return redirect()->back()
    //         ->with('success', 'Plan ugovaranja je ažuriran.');
    // }
    public function store(Request $request)
    {
        // Export ako je čekirano
        if ($request->export == 1) {
            return $this->planUgovaranjaExport($request, $request->project_name);
        }

        $items = $request->input('items', []);
        $projectId = $request->project_id;
        $warnings = [];

        foreach ($items as $index => $itemData) {
            // Debug: Log incoming item payload and whether ugovor file arrived
            try {
                Log::info('PlanUgovaranja.store incoming item', [
                    'index' => $index,
                    'plan_id' => $itemData['plan_id'] ?? null,
                    'kooperant' => $itemData['kooperant'] ?? null,
                    'has_file' => $request->hasFile("items.$index.ugovor") ? true : false,
                    'raw_item' => $itemData,
                ]);
            } catch (\Throwable $e) {
                Log::warning('Failed to log incoming item for PlanUgovaranja.store: ' . $e->getMessage());
            }

            // Ako postoji plan_id, update postojećeg plana; inače preskačemo jer nema dovoljno podataka
            $planId = $itemData['plan_id'] ?? null;

            // Za update postojećeg plana, plan_id mora postojati
            if (is_null($planId)) {
                // Za novi plan, mora postojati grupa_radova
                if (empty($itemData['grupa_radova'])) continue;
            }

            $itemData['project_id'] = $projectId;
            $itemData['user_id'] = $itemData['user_id'] ?? auth()->id();

            // `kooperant_id` je ID poslovnog partnera iz autocomplete-a.
            // Njega čuvamo kao FK na planu (`poslovni_partner_id`), a naziv partnera kao tekst u koloni `kooperant`.
            $kooperantId = $itemData['kooperant_id'] ?? null;
            if (array_key_exists('kooperant_id', $itemData)) {
                unset($itemData['kooperant_id']);
            }
            if (!empty($kooperantId)) {
                // poveži plan sa poslovnim partnerom i osveži naziv kooperanta prema bazi
                $itemData['poslovni_partner_id'] = $kooperantId;
                try {
                    $p = PoslovniPartner::find($kooperantId);
                    if ($p) {
                        $itemData['kooperant'] = $p->naziv;
                    }
                } catch (\Throwable $e) {
                    Log::warning('Neuspešno učitavanje PoslovniPartner za kooperant_id', [
                        'kooperant_id' => $kooperantId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // Extract modal flags and remove them from $itemData so we don't try
            // to persist unknown columns on the `plan_ugovaranjas` table.
            $flagSporazum = null;
            $flagUputstvo = null;
            if (array_key_exists('sporazum_bznr_present', $itemData)) {
                $flagSporazum = boolval($itemData['sporazum_bznr_present']);
                unset($itemData['sporazum_bznr_present']);
            }
            if (array_key_exists('uputstvo_upravljanje_otpadom_present', $itemData)) {
                $flagUputstvo = boolval($itemData['uputstvo_upravljanje_otpadom_present']);
                unset($itemData['uputstvo_upravljanje_otpadom_present']);
            }

            // Extract garancija (instrument) subfields from modal (nested array)
            $garancijaType = null;
            $gar_avans = null;
            $gar_dobro = null;
            $gar_garant = null;
            $gar_depozit = null;
            $gar_menica = null;
            if (array_key_exists('garancija', $itemData) && is_array($itemData['garancija'])) {
                $g = $itemData['garancija'];
                $garancijaType = $g['type'] ?? null;
                $gar_avans = isset($g['avans']) ? boolval($g['avans']) : false;
                $gar_dobro = isset($g['dobro_izvrsenje_posla']) ? boolval($g['dobro_izvrsenje_posla']) : false;
                $gar_garant = isset($g['garancija_otklanjanje_nedostataka']) ? boolval($g['garancija_otklanjanje_nedostataka']) : false;
                $gar_depozit = isset($g['depozit']) ? boolval($g['depozit']) : false;
                // map type to bankarska_garancija / menica
                $gar_menica = ($garancijaType === 'menica');
                $gar_bank = ($garancijaType === 'bankarska_garancija');
                // remove nested garancija so we don't try to persist it on PlanUgovaranja
                unset($itemData['garancija']);
            } else {
                $gar_bank = null; $gar_menica = null;
            }

            // Kreiranje ili update plana
            if (is_null($planId)) {
                $plan = PlanUgovaranja::createIfHasSifra($itemData);
            } else {
                $plan = PlanUgovaranja::find($planId);
                if ($plan) {
                    $oldKooperant = $plan->kooperant;
                    foreach (array_keys($itemData) as $column) {
                        if (! in_array($column, $plan->getFillable(), true)) {
                            continue;
                        }
                        if (! Schema::hasColumn('plan_ugovaranjas', $column)) {
                            unset($itemData[$column]);
                        }
                    }
                    $plan->update($itemData);
                    $newKooperant = $plan->kooperant;

                    if ($oldKooperant != $newKooperant) {
                        try {
                            $project = Project::find($projectId);
                            $projectId = $project->id;
                            $projectName = $project->name;
                            // die(dd($project));
                            $usersToNotify = \App\Models\User::role(['admin', 'Pravnik'])->get();
                            $usersToNotify = \App\Support\NotificationSubscriptions::filterUsers(
                                $usersToNotify,
                                \App\Notifications\KooperantChangedNotification::class
                            );
                            foreach ($usersToNotify as $user) {
                                $user->notify(new \App\Notifications\KooperantChangedNotification($projectId, $projectName, $plan, $newKooperant));
                            }
                        } catch (\Throwable $e) {
                            Log::warning('Greška pri slanju notifikacija o promeni kooperanta: ' . $e->getMessage());
                        }
                    }
                }
            }

            if (!$plan) continue;

            // Do NOT update PlanUgovaranja with these flags (no DB columns).
            // We'll persist them on the UgovorPodizvodjac record when saving the ugovor.

            $googleAuthController = new GoogleAuthController();

            // Upload predloga ugovaranja — samo posle prolaska čekiranja parametara
            $predlogFile = $request->file("items.$index.predlog_ugovaranja");
            if ($predlogFile instanceof \Illuminate\Http\UploadedFile) {
                $docCheckService = app(\App\Services\PlanUgovaranja\PlanUgovaranjaDocCheckService::class);
                if (! $docCheckService->allRequiredPassed($plan)) {
                    $warnings[] = 'Stavka #'.$plan->id.': upload predloga ugovora blokiran — potvrdite čekiranje parametara.';
                } else {
                    $fileName = $predlogFile->getClientOriginalName();

                    $predlog = $googleAuthController->upload(
                        Project::find($projectId),
                        new Request(),
                        $predlogFile,
                        $fileName,
                        null,
                        '1.0 Administracija/1.04 Ugovori/Podizvođači/Predlog ugovora'
                    );

                    // Čuvaj Google Drive file ID umesto imena fajla
                    if (is_array($predlog)) {
                        $predlogId = $predlog['id'] ?? null;
                    } elseif (is_object($predlog)) {
                        $predlogId = $predlog->id ?? null;
                    } else {
                        $predlogId = $predlog;
                    }

                    $plan->update(['predlog_ugovaranja' => $predlogId]);
                }
            }

            // Upload ugovora podizvodjaca - SAMO ZA RUKOVODIOCA PRAVNE SLUŽBE
            // Fajl može stići kao items.6.ugovor ili kao ugnježđeni niz items[6][ugovor]
            $ugovorFile = $request->file("items.$index.ugovor");
            if (!$ugovorFile instanceof \Illuminate\Http\UploadedFile) {
                $itemsFiles = $request->file('items');
                if (is_array($itemsFiles) && isset($itemsFiles[$index]['ugovor'])) {
                    $ugovorFile = $itemsFiles[$index]['ugovor'];
                }
            }
            if ($ugovorFile instanceof \Illuminate\Http\UploadedFile) {
                Log::info('PlanUgovaranja store: ugovor file received', ['index' => $index, 'plan_id' => $plan->id]);

                // Provera autorizacije
                // Allow both legacy role names and the 'Pravnik' role used in views
                if (!auth()->user()->hasAnyRole(['Pravnik', 'Rukovodilac pravne službe', 'admin', 'superadmin'])) {
                    return redirect()->back()->with('error', 'Nemate dozvolu za upload ovog dokumenta!');
                }

                $fileName = $ugovorFile->getClientOriginalName();

                try {
                    $ugovor = $googleAuthController->upload(
                        Project::find($projectId),
                        new Request(),
                        $ugovorFile,
                        $fileName,
                        null,
                        '1.0 Administracija/1.04 Ugovori/Podizvođači'
                    );
                    // Sačuvaj u UgovorPodizvodjac tabelu
                    // Extract id from possible return types
                    if (is_array($ugovor)) {
                        $ugovorId = $ugovor['id'] ?? null;
                    } elseif (is_object($ugovor)) {
                        $ugovorId = $ugovor->id ?? null;
                    } else {
                        $ugovorId = $ugovor;
                    }

                    $kooperantName = $itemData['kooperant'] ?? null;

                    // Partner: prvo po ID-ju (kooperant_id iz forme), pa plan->poslovni_partner_id, pa fallback po nazivu
                    $partner = null;
                    if (!empty($kooperantId)) {
                        $partner = PoslovniPartner::find($kooperantId);
                    }
                    if (!$partner && !empty($plan->poslovni_partner_id ?? null)) {
                        $partner = $plan->poslovniPartner()->first();
                    }
                    if (!$partner && !empty(trim($kooperantName ?? ''))) {
                        $partner = PoslovniPartner::where('naziv', $kooperantName)->first()
                            ?? PoslovniPartner::where('naziv', 'like', '%' . trim($kooperantName) . '%')->first();
                    }

                    // Uvek sačuvaj ugovor za plan, i ako nema jasno prepoznatog partnera.
                    try {
                        $ugovorRecord = UgovorPodizvodjac::firstOrNew([
                            'plan_ugovaranja_id' => $plan->id,
                            'poslovni_partner_id' => $partner?->id,
                        ]);
                        if (! $ugovorRecord->exists) {
                            $ugovorRecord->created_by = auth()->id();
                        }
                        $ugovorRecord->fill([
                            'google_file_id' => $ugovorId,
                            'vrednost' => self::parseLocalizedDecimal($itemData['vrednost_radova'] ?? null) ?? 0,
                            'valuta' => !empty($itemData['valuta']) ? strtoupper(trim((string) $itemData['valuta'])) : null,
                            // Persist presence flags on the ugovor record (nullable if not provided)
                            'bznr' => $flagSporazum !== null ? $flagSporazum : null,
                            'otpad' => $flagUputstvo !== null ? $flagUputstvo : null,
                            // Guarantee/instrument fields
                            'bankarska_garancija' => $gar_bank !== null ? $gar_bank : null,
                            'menica' => $gar_menica !== null ? $gar_menica : null,
                            'avans' => $gar_avans !== null ? $gar_avans : null,
                            'dobro_izvrsenje_posla' => $gar_dobro !== null ? $gar_dobro : null,
                            'garancija_garantni_rok' => $gar_garant !== null ? $gar_garant : null,
                            'depozit' => $gar_depozit !== null ? $gar_depozit : null,
                        ]);
                        $ugovorRecord->save();
                        Log::info('UgovorPodizvodjac saved', [
                            'plan_ugovaranja_id' => $plan->id,
                            'ugovor_podizvodjac_id' => $ugovorRecord->id,
                            'poslovni_partner_id' => $ugovorRecord->poslovni_partner_id,
                        ]);
                    } catch (\Throwable $dbEx) {
                        Log::error('UgovorPodizvodjac updateOrCreate failed', [
                            'plan_id' => $plan->id,
                            'error' => $dbEx->getMessage(),
                            'trace' => $dbEx->getTraceAsString(),
                        ]);
                        throw $dbEx;
                    }

                    if ($partner) {
                        Log::info("Ugovor uspešno sačuvan", [
                            'plan_id' => $plan->id,
                            'kooperant' => $kooperantName,
                            'partner_id' => $partner->id,
                            'google_file_id' => $ugovorId,
                            'ugovor_record_id' => $ugovorRecord->id
                        ]);
                    } else {
                        $msg = $kooperantName
                            ? "Ugovor je uploadovan i povezan sa stavkom plana {$plan->id}, ali kooperant '{$kooperantName}' nije pronađen u bazi partnera (poslovni_partner_id=null)."
                            : "Ugovor je uploadovan i povezan sa stavkom plana {$plan->id}, ali kooperant nije definisan (poslovni_partner_id=null).";
                        $warnings[] = $msg;
                        Log::warning($msg, [
                            'plan_id' => $plan->id,
                            'kooperant' => $kooperantName,
                            'kooperant_id' => $kooperantId,
                            'google_file_id' => $ugovorId,
                            'ugovor_record_id' => $ugovorRecord->id ?? null,
                        ]);
                    }
                } catch (\Exception $e) {
                    Log::error("Greška pri uploadu ugovora za plan {$plan->id}: " . $e->getMessage());
                    return redirect()->back()->with('error', 'Greška pri upload-u ugovora: ' . $e->getMessage());
                }
            }

            // AŽURIRAJ BZnR / OTPAD / GARANCIJE I KADA NEMA NOVOG FAJLA
            // Ako postoji već neki ugovor za ovu stavku, ažuriraj njegove booleanske flagove
            // na osnovu vrednosti iz modala (Da/Ne, čekirane garancije).
            if ($plan) {
                $existingUgovor = $plan->poslednjiUgovorPodizvodjac()->first();
                if ($existingUgovor) {
                    $updateFlags = [];

                    $parsedVrednost = self::parseLocalizedDecimal($itemData['vrednost_radova'] ?? null);
                    if ($parsedVrednost !== null) {
                        $updateFlags['vrednost'] = $parsedVrednost;
                    }

                    if (!empty($itemData['valuta'])) {
                        $updateFlags['valuta'] = strtoupper(trim((string) $itemData['valuta']));
                    }

                    if ($flagSporazum !== null) {
                        $updateFlags['bznr'] = $flagSporazum;
                    }
                    if ($flagUputstvo !== null) {
                        $updateFlags['otpad'] = $flagUputstvo;
                    }
                    if ($gar_bank !== null) {
                        $updateFlags['bankarska_garancija'] = $gar_bank;
                    }
                    if ($gar_menica !== null) {
                        $updateFlags['menica'] = $gar_menica;
                    }
                    if ($gar_avans !== null) {
                        $updateFlags['avans'] = $gar_avans;
                    }
                    if ($gar_dobro !== null) {
                        $updateFlags['dobro_izvrsenje_posla'] = $gar_dobro;
                    }
                    if ($gar_garant !== null) {
                        $updateFlags['garancija_garantni_rok'] = $gar_garant;
                    }
                    if ($gar_depozit !== null) {
                        $updateFlags['depozit'] = $gar_depozit;
                    }

                    if (!empty($updateFlags)) {
                        $existingUgovor->update($updateFlags);
                        Log::info('UgovorPodizvodjac flags updated without new file', [
                            'plan_id' => $plan->id,
                            'ugovor_id' => $existingUgovor->id,
                            'flags' => $updateFlags,
                        ]);
                    }
                }
            }
        }

        $redirect = redirect()->back()->with('success', 'Plan ugovaranja je ažuriran.');
        if (!empty($warnings)) {
            $redirect->with('warning', implode("\n", array_unique($warnings)));
        }
        return $redirect;
    }


    public function odobrenaPonudaView(Request $request)
    {
        // PRETRAGA PONUDA (levo)
        $ponude = ListaPonuda::with('documents', 'poslovniPartner')
            ->when($request->searchPonude, function ($q) use ($request) {
                $q->whereHas('poslovniPartner', function ($q2) use ($request) {
                    $q2->where('naziv', 'like', "%{$request->searchPonude}%");
                });
            })
            ->get();

        // PRETRAGA PLAN STAVKI (desno)
        $plan = PlanUgovaranja::when($request->searchPlan, function ($q) use ($request) {
            $q->where('grupa_radova', 'like', "%{$request->searchPlan}%")
                ->orWhere('opis_radova', 'like', "%{$request->searchPlan}%")
                ->orWhere('vrsta_radova', 'like', "%{$request->searchPlan}%");
        })
            ->get();

        return view('plan.odobrenaPonuda', compact('ponude', 'plan'));
    }


    public function storeLinkPonuda(Request $request, Tender $tender)
    {
        // $request->input('link') je array sa ključem: plan_stavka_id => ponuda_id
        foreach ($request->input('link', []) as $stavkaId => $ponudaId) {
            $stavka = PlanUgovaranja::find($stavkaId);
            if ($stavka) {
                $stavka->odobrena_ponuda_id = $ponudaId;
                $stavka->save();
            }
        }

        return redirect()->back()->with('success', 'Stavke uspešno uparene sa odobrenim ponudama.');
    }
    public function odobravanjePonuda($tenderId)
    {
        $ponude = ListaPonuda::with('dokumenta')->where('tender_id', $tenderId)->get();
        $plan = PlanUgovaranja::where('tender_id', $tenderId)
            ->with('odobrenaPonuda')
            ->get();

        return view('plan.odobravanje', compact('ponude', 'plan'));
    }
    public function setOdobrena(Request $request)
    {
        $stavka = PlanUgovaranja::findOrFail($request->stavka_id);
        $stavka->odobrena_ponuda_id = $request->ponuda_id;
        $stavka->save();

        return response()->json(['success' => true]);
    }

    // Upload odobrene ponude, analiza ponuda i ponuda (ulazna) - svi fajlovi se čuvaju u PlanUgovaranjaFile tabeli sa tipom koji razlikuje kategoriju dokumenta
    public function uploadDocument(Request $request, $planId)
    {
        $request->validate([
            'type' => 'required|in:ponuda,odobrena_ponuda,analiza'
        ]);

        $plan = PlanUgovaranja::findOrFail($planId);

        // prikupi fajlove iz više mogućih input imena (documents[], odobrena_ponuda[], document)
        $files = [];
        if ($request->hasFile('documents')) {
            $files = $request->file('documents');
        } elseif ($request->hasFile('odobrena_ponuda')) {
            $tmp = $request->file('odobrena_ponuda');
            $files = is_array($tmp) ? $tmp : [$tmp];
        } elseif ($request->hasFile('document')) {
            $tmp = $request->file('document');
            $files = is_array($tmp) ? $tmp : [$tmp];
        } else {
            return redirect()->back()->with('error', 'Nije poslat nijedan fajl za upload.');
        }

        $currency = $request->input('currency_ponuda', 'EUR');
        $value = $request->input('value', null);

        $googleAuthController = new GoogleAuthController();

        $uploadPath = match ($request->type) {
            'ponuda' => '1.0 Administracija/1.10 Ponude/1.10.2 Ulazne ponude/Podizvođači',
            'odobrena_ponuda' => '1.0 Administracija/1.10 Ponude/1.10.1 Odobrene ponude/Podizvođači',
            'analiza' => '1.0 Administracija/1.10 Ponude/1.10.3 Analiza ponuda/Podizvođači',
            default => '1.0 Administracija/1.04 Ugovori/Podizvođači'
        };

        foreach ($files as $file) {
            if (!($file instanceof \Illuminate\Http\UploadedFile)) continue;

            $originalName = $file->getClientOriginalName();
            $filename = $originalName;

            $driveRes = $googleAuthController->upload(
                Project::find($plan->project_id),
                new Request(),
                $file,
                $filename,
                null,
                $uploadPath
            );

            if (is_array($driveRes)) {
                $googleFileId = $driveRes['id'] ?? null;
            } elseif (is_object($driveRes)) {
                $googleFileId = $driveRes->id ?? null;
            } else {
                $googleFileId = $driveRes;
            }

            // kreiraj zapis po fajlu (odobrena_ponuda više fajlova dozvoljeno)
            \App\Models\PlanUgovaranjaFile::create([
                'plan_ugovaranja_id' => $planId,
                'type' => $request->type,
                'filename' => $originalName,
                'google_file_id' => $googleFileId,
                'value' => $value,
                'currency' => $request->type === 'ponuda' || $request->type === 'odobrena_ponuda' ? $currency : null,
            ]);
        }

        return redirect()->back()->with('success', 'Dokument(i) su uspešno uploadovani na Google Drive!');
    }
    // public function uploadDocument(Request $request, $planId)
    // {
    //     $request->validate([
    //         'document' => 'required|file|max:51200', // 50MB max
    //         'type' => 'required|in:ponuda,odobrena_ponuda,analiza'
    //     ]);

    //     $plan = PlanUgovaranja::findOrFail($planId);
    //     $file = $request->file('document');


    //     $timestamp = now()->format('Ymd_His');
    //     $originalName = $file->getClientOriginalName();
    //     $filename = $timestamp . '_' . $originalName;


    //     $googleAuthController = new GoogleAuthController();


    //     $uploadPath = match($request->type) {
    //         'ponuda' => '1.0 Administracija/1.10 Ponude/1.10.2 Ulazne ponude/Podizvođači',
    //         'odobrena_ponuda' => '1.0 Administracija/1.10 Ponude/1.10.1 Odobrene ponude/Podizvođači',
    //         'analiza' => '1.0 Administracija/1.10 Ponude/1.10.3 Analiza ponuda/Podizvođači',
    //         default => '1.0 Administracija/1.04 Ugovori/Podizvođači'
    //     };

    //     $driveFile = $googleAuthController->upload(
    //         Project::find($plan->project_id),
    //         new Request(),
    //         $file,
    //         $filename,
    //         null,
    //         $uploadPath
    //     );

    //      if (is_array($driveFile)) {
    //         $googleFileId = $driveFile['id'] ?? null;
    //     } elseif (is_object($driveFile)) {
    //         $googleFileId = $driveFile->id ?? null;
    //     } else {
    //         $googleFileId = $driveFile;
    //     }

    //      if ($request->type === 'odobrena_ponuda') {
    //         \App\Models\PlanUgovaranjaFile::updateOrCreate(
    //             [
    //                 'plan_ugovaranja_id' => $planId,
    //                 'type' => $request->type
    //             ],
    //             [
    //                 'filename' => $originalName,
    //                 'google_file_id' => $googleFileId,
    //                 'value' => $request->value
    //             ]
    //         );
    //     } else {
    //          \App\Models\PlanUgovaranjaFile::create([
    //             'plan_ugovaranja_id' => $planId,
    //             'type' => $request->type,
    //             'filename' => $originalName,
    //             'google_file_id' => $googleFileId,
    //             'value' => $request->value
    //         ]);
    //     }

    //     return redirect()->back()->with('success', 'Dokument je uspešno uploadovan na Google Drive!');
    // }

    public function downloadDocument($fileId)
    {
        $file = \App\Models\PlanUgovaranjaFile::findOrFail($fileId);

        // Redirect to Google Drive view link
        if ($file->google_file_id) {
            return redirect()->away('https://drive.google.com/file/d/' . $file->google_file_id . '/view');
        }

        return redirect()->back()->with('error', 'Fajl nije pronađen na Google Drive!');
    }

    public function deleteDocument($fileId)
    {
        $file = \App\Models\PlanUgovaranjaFile::findOrFail($fileId);

        // Delete from Google Drive
        if ($file->google_file_id) {
            try {
                $googleAuthController = new GoogleAuthController();
                $plan = PlanUgovaranja::find($file->plan_ugovaranja_id);
                $googleAuthController->deleteFile(Project::find($plan->project_id), $file->google_file_id);
            } catch (\Exception $e) {
                // Log error ali nastavi sa brisanjem iz baze
                \Log::error('Google Drive delete failed: ' . $e->getMessage());
            }
        }

        // Delete database record
        $file->delete();

        return redirect()->back()->with('success', 'Dokument je uspešno obrisan!');
    }

    /**
     * Prikaži timeline izmena za plan ugovaranja
     */
    public function timelineHistory($planId)
    {
        $plan = PlanUgovaranja::with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])->findOrFail($planId);

        // Dobij sve izmene sortirane po vremenu kreiranja (od najstarije do najnovije)
        $history = $plan->history()->orderBy('created_at', 'asc')->get();

        return view('plan.ugovaranja.timeline-history', compact('plan', 'history'));
    }

    /**
     * Procenat „napretka” po vremenu za Gantt: odnos proteklog perioda i ukupnog planiranog trajanja stavke.
     * Ako je status stavke plana „završeno” => 100% (bez računanja po datumima).
     */
    private function computeGanttTimeProgressPercent(PlanUgovaranja $item): float
    {
        $status = strtolower(trim((string) ($item->status ?? '')));
        if ($status === 'zavrseno') {
            return 100.0;
        }

        if (empty($item->pocetak_ir) || empty($item->kraj_ir)) {
            return 0.0;
        }

        $planStart = Carbon::parse($item->pocetak_ir)->startOfDay();
        $planEnd = Carbon::parse($item->kraj_ir)->endOfDay();
        $now = Carbon::now();

        if ($planEnd->lt($planStart)) {
            return 0.0;
        }

        $totalSeconds = max(1, $planEnd->timestamp - $planStart->timestamp);

        if ($now->lte($planStart)) {
            return 0.0;
        }
        if ($now->gte($planEnd)) {
            return 100.0;
        }

        $elapsed = $now->timestamp - $planStart->timestamp;

        return min(100.0, max(0.0, round(($elapsed / $totalSeconds) * 100, 1)));
    }

    /**
     * Broj kalendarskih dana preklapanja [rangeStart, rangeEnd] sa [monthStart, monthEnd] (uključivo).
     */
    private function ganttOverlapDaysInclusive(Carbon $rangeStart, Carbon $rangeEnd, Carbon $monthStart, Carbon $monthEnd): int
    {
        if ($rangeEnd->lt($rangeStart)) {
            return 0;
        }
        $ovStart = $rangeStart->copy()->max($monthStart);
        $ovEnd = $rangeEnd->copy()->min($monthEnd);
        if ($ovStart->gt($ovEnd)) {
            return 0;
        }

        return $ovStart->diffInDays($ovEnd) + 1;
    }

    /**
     * Interval za „realan” udeo u mesecu: potvrđeni realni datumi; inače završena stavka = ceo plan;
     * u toku bez realnih datuma = od planiranog početka do danas (ograničeno krajem plana).
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function effectiveRealRangeForGanttMonthly(PlanUgovaranja $item): ?array
    {
        if (empty($item->pocetak_ir) || empty($item->kraj_ir)) {
            return null;
        }
        $planStart = Carbon::parse($item->pocetak_ir)->startOfDay();
        $planEnd = Carbon::parse($item->kraj_ir)->startOfDay();
        if ($planEnd->lt($planStart)) {
            return null;
        }

        if (is_array($item->realna_verzija ?? null)
            && ! empty($item->realna_verzija['realni_pocetak'])
            && ! empty($item->realna_verzija['realni_kraj'])) {
            $r0 = Carbon::parse($item->realna_verzija['realni_pocetak'])->startOfDay();
            $r1 = Carbon::parse($item->realna_verzija['realni_kraj'])->startOfDay();
            if ($r1->lt($r0)) {
                return null;
            }

            return [$r0, $r1];
        }

        $status = strtolower(trim((string) ($item->status ?? '')));
        if ($status === 'zavrseno') {
            return [$planStart, $planEnd];
        }

        $now = Carbon::now()->startOfDay();
        $end = $planEnd->copy()->min($now);
        if ($end->lt($planStart)) {
            return null;
        }

        return [$planStart, $end];
    }

    /**
     * Dopunske stavke dinamike za PU stavku (za Gantt: link + odobrena lista ponuda).
     *
     * @return array<int, array{id: int, verzija_br: int, odobrena_vrednost: ?float, odobrena_valuta: ?string}>
     */
    private function ganttDopunskeDinamikaPayload(PlanUgovaranja $it): array
    {
        return $it->dinamike
            ->filter(fn ($d) => ! empty($d->dopunska_ponuda))
            ->map(function ($d) {
                $lista = $d->odobrenaListaPonuda;
                $v = $lista && $lista->vrednost_radova !== null ? (float) $lista->vrednost_radova : null;

                return [
                    'id' => (int) $d->id,
                    'verzija_br' => (int) $d->verzija_br,
                    'odobrena_vrednost' => $v,
                    'odobrena_valuta' => $lista && ! empty($lista->valuta_placanja) ? (string) $lista->valuta_placanja : null,
                    'ima_odobrenu_listu' => ! empty($d->odobrena_lista_ponuda_id),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Metrike po mesecu za Gantt: planirani %, realan % (isti imenilac = zbir planiranih dana),
     * ugovorena vrednost podizvođača raspoređena proporcionalno planu u tom mesecu.
     *
     * @param  \Illuminate\Support\Collection<int, PlanUgovaranja>  $planItems
     * @return array<string, array{plan_percent: float, real_percent: float, value_plan: float}>
     */
    private function computeGanttMonthlyMetrics($planItems, ?Carbon $minDate, ?Carbon $maxDate): array
    {
        if (!$minDate || !$maxDate || $planItems->isEmpty()) {
            return [];
        }

        $totalPlanDays = 0;
        foreach ($planItems as $item) {
            if (empty($item->pocetak_ir) || empty($item->kraj_ir)) {
                continue;
            }
            $pocetak = Carbon::parse($item->pocetak_ir)->startOfDay();
            $kraj = Carbon::parse($item->kraj_ir)->startOfDay();
            if ($kraj->lt($pocetak)) {
                continue;
            }
            $totalPlanDays += $pocetak->diffInDays($kraj) + 1;
        }

        if ($totalPlanDays <= 0) {
            return [];
        }

        $projectStart = $minDate->copy()->startOfDay();
        $projectEnd = $maxDate->copy()->startOfDay();

        $result = [];
        $cursor = $minDate->copy()->startOfMonth();
        while ($cursor->lte($maxDate)) {
            $key = $cursor->format('Y-m');
            $monthStart = $cursor->copy()->startOfMonth()->max($projectStart);
            $monthEnd = $cursor->copy()->endOfMonth()->startOfDay()->min($projectEnd);

            $planDaysInMonth = 0;
            $realDaysInMonth = 0;
            $valuePlanMonth = 0.0;

            foreach ($planItems as $item) {
                if (empty($item->pocetak_ir) || empty($item->kraj_ir)) {
                    continue;
                }
                $pocetak = Carbon::parse($item->pocetak_ir)->startOfDay();
                $kraj = Carbon::parse($item->kraj_ir)->startOfDay();
                if ($kraj->lt($pocetak)) {
                    continue;
                }

                $itemPlanDays = $pocetak->diffInDays($kraj) + 1;
                $planOverlap = $this->ganttOverlapDaysInclusive($pocetak, $kraj, $monthStart, $monthEnd);
                $planDaysInMonth += $planOverlap;

                // Planirani trošak po mesecu uzima vrednost direktno sa stavke plana ugovaranja
                // (tu je već preneta vrednost iz odobrene ponude pri uparivanju).
                $planValue = (float) ($item->vrednost_radova ?? 0);
                if ($planValue > 0 && $itemPlanDays > 0) {
                    $valuePlanMonth += $planValue * ($planOverlap / $itemPlanDays);
                }

                $realRange = $this->effectiveRealRangeForGanttMonthly($item);
                if ($realRange !== null) {
                    $realDaysInMonth += $this->ganttOverlapDaysInclusive(
                        $realRange[0],
                        $realRange[1],
                        $monthStart,
                        $monthEnd
                    );
                }
            }

            $result[$key] = [
                'plan_percent' => round(($planDaysInMonth / $totalPlanDays) * 100, 1),
                'real_percent' => round(($realDaysInMonth / $totalPlanDays) * 100, 1),
                'value_plan' => round($valuePlanMonth, 2),
            ];
            $cursor->addMonth();
        }

        return $result;
    }

    /**
     * Detalji po mesecu: stavke koje upadaju u mesec + suma ugovoreno po nedeljama (proporcionalno danima).
     *
     * @param  \Illuminate\Support\Collection<int, PlanUgovaranja>  $planItems
     * @return array<string, array{
     *   label: string,
     *   month_start: string,
     *   month_end: string,
     *   total_value_in_month: float,
     *   weeks: array<int, array{label: string, start: string, end: string, value: float}>,
     *   items: array<int, array{id:int, naziv:string, kooperant: ?string, start:string, end:string, vrednost: float, value_in_month: float, has_dopunska_ponuda?: bool, dopunske_dinamike?: array<int, array<string,mixed>>}>
     * }>
     */
    private function computeGanttMonthlyWeekDetails($planItems, ?Carbon $minDate, ?Carbon $maxDate): array
    {
        if (!$minDate || !$maxDate || $planItems->isEmpty()) return [];

        $projectStart = $minDate->copy()->startOfDay();
        $projectEnd = $maxDate->copy()->startOfDay();

        $out = [];
        $cursor = $minDate->copy()->startOfMonth();
        while ($cursor->lte($maxDate)) {
            $monthKey = $cursor->format('Y-m');
            $monthStart = $cursor->copy()->startOfMonth()->startOfDay()->max($projectStart);
            $monthEnd = $cursor->copy()->endOfMonth()->startOfDay()->min($projectEnd);

            // Weeks covering this month (ISO-ish weeks starting Monday)
            $weeks = [];
            $wCursor = $monthStart->copy()->startOfWeek(Carbon::MONDAY);
            while ($wCursor->lte($monthEnd)) {
                $wStart = $wCursor->copy()->max($monthStart);
                $wEnd = $wCursor->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay()->min($monthEnd);
                $weeks[] = [
                    'label' => $wStart->format('d.m') . '–' . $wEnd->format('d.m'),
                    'start' => $wStart->toDateString(),
                    'end' => $wEnd->toDateString(),
                    'value' => 0.0,
                ];
                $wCursor->addWeek();
            }

            $itemsInMonth = [];
            $totalValueInMonth = 0.0;

            foreach ($planItems as $it) {
                if (empty($it->pocetak_ir) || empty($it->kraj_ir)) continue;
                $p0 = Carbon::parse($it->pocetak_ir)->startOfDay();
                $p1 = Carbon::parse($it->kraj_ir)->startOfDay();
                if ($p1->lt($p0)) continue;

                $totalDays = $p0->diffInDays($p1) + 1;
                if ($totalDays <= 0) continue;

                $ovMonthDays = $this->ganttOverlapDaysInclusive($p0, $p1, $monthStart, $monthEnd);
                if ($ovMonthDays <= 0) continue;

                $vrednost = (float) ($it->vrednost_radova ?? 0);
                $valueInMonth = $vrednost > 0 ? ($vrednost * ($ovMonthDays / $totalDays)) : 0.0;
                $totalValueInMonth += $valueInMonth;

                $naziv = optional($it->pozicijaRadova)->naziv
                    ?? optional($it->vrstaRadova)->naziv
                    ?? optional($it->grupaRadova)->naziv
                    ?? ('PU #' . $it->id);
                $kooperant = optional(optional($it->odobrenaListaPonuda)->poslovniPartner)->naziv ?? null;

                $dopPayload = $this->ganttDopunskeDinamikaPayload($it);
                $itemsInMonth[] = [
                    'id' => (int) $it->id,
                    'naziv' => (string) $naziv,
                    'kooperant' => $kooperant ? (string) $kooperant : null,
                    'start' => $p0->toDateString(),
                    'end' => $p1->toDateString(),
                    'vrednost' => $vrednost,
                    'valuta' => !empty($it->valuta) ? (string) $it->valuta : null,
                    'value_in_month' => $valueInMonth,
                    'has_dopunska_ponuda' => count($dopPayload) > 0,
                    'dopunske_dinamike' => $dopPayload,
                ];

                // weekly allocation
                foreach ($weeks as $wi => $w) {
                    $wStart = Carbon::parse($w['start'])->startOfDay();
                    $wEnd = Carbon::parse($w['end'])->startOfDay();
                    $ovWeekDays = $this->ganttOverlapDaysInclusive($p0, $p1, $wStart, $wEnd);
                    if ($ovWeekDays <= 0) continue;
                    if ($vrednost <= 0) continue;
                    $weeks[$wi]['value'] += $vrednost * ($ovWeekDays / $totalDays);
                }
            }

            usort($itemsInMonth, fn ($a, $b) => strcmp($a['start'], $b['start']));

            $out[$monthKey] = [
                'label' => $cursor->format('M Y'),
                'month_start' => $monthStart->toDateString(),
                'month_end' => $monthEnd->toDateString(),
                'total_value_in_month' => $totalValueInMonth,
                'weeks' => $weeks,
                'items' => $itemsInMonth,
            ];

            $cursor->addMonth();
        }

        return $out;
    }

    /**
     * Projektovana vrednost za naplatu po mesecu: vrednost_ugovora sa ugovora investitora,
     * raspoređena proporcionalno danima ugovora (pocetak–kraj) u svakom mesecu.
     *
     * @return array<string, float> Y-m => iznos
     */
    private function computeGanttProjektovanaNaplataByMonth($ugovor, ?Carbon $minDate, ?Carbon $maxDate): array
    {
        if (!$ugovor || !$minDate || !$maxDate || empty($ugovor->pocetak) || empty($ugovor->kraj)) {
            return [];
        }

        $vrednost = (float) ($ugovor->vrednost_ugovora ?? 0);
        if ($vrednost <= 0) {
            return [];
        }

        $ugStart = Carbon::parse($ugovor->pocetak)->startOfDay();
        $ugEnd = Carbon::parse($ugovor->kraj)->startOfDay();
        if ($ugEnd->lt($ugStart)) {
            return [];
        }

        $totalUgovorDays = $ugStart->diffInDays($ugEnd) + 1;
        if ($totalUgovorDays <= 0) {
            return [];
        }

        $projectStart = $minDate->copy()->startOfDay();
        $projectEnd = $maxDate->copy()->startOfDay();

        $result = [];
        $cursor = $minDate->copy()->startOfMonth();
        while ($cursor->lte($maxDate)) {
            $monthKey = $cursor->format('Y-m');
            $monthStart = $cursor->copy()->startOfMonth()->startOfDay()->max($projectStart);
            $monthEnd = $cursor->copy()->endOfMonth()->startOfDay()->min($projectEnd);

            $overlapDays = $this->ganttOverlapDaysInclusive($ugStart, $ugEnd, $monthStart, $monthEnd);
            if ($overlapDays > 0) {
                $result[$monthKey] = round($vrednost * ($overlapDays / $totalUgovorDays), 2);
            }

            $cursor->addMonth();
        }

        return $result;
    }

    private function cashflowBucketMonthKey($row): ?string
    {
        try {
            $d = null;
            if (!empty($row->datum_naplate)) {
                $d = Carbon::parse($row->datum_naplate);
            } elseif (!empty($row->datum_izdavanja)) {
                $d = Carbon::parse($row->datum_izdavanja);
            } elseif (!empty($row->datum)) {
                $d = Carbon::parse($row->datum);
            }
            return $d ? $d->format('Y-m') : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Prikaži linearni gantt prikaz za ceo projekat
     */
    public function ganttView(Project $project)
    {
        // Dobavi ugovor investitora za bazne datume (sa aneksima za naplatu)
        $ugovor = $project->ugovorInvestitora()->with(['anexi', 'rekapitulacijaStavke', 'poslovniPartner'])->first();

        $ganttRelations = [
            'grupaRadova',
            'vrstaRadova',
            'pozicijaRadova',
            'history',
            'odobrenaPonuda.ponuda.poslovniPartner',
            'odobrenaListaPonuda.poslovniPartner',
            'dinamike.odobrenaListaPonuda.poslovniPartner',
            'poslednjiUgovorPodizvodjac.partner',
            'files' => function ($q) {
                $q->where('type', 'ugovor');
            },
        ];

        $planItems = PlanUgovaranja::with($ganttRelations)
            ->where('project_id', $project->id)
            ->whereNotNull('pocetak_ir')
            ->whereNotNull('kraj_ir')
            ->orderBy('pocetak_ir')
            ->get();

        // Ugovorene stavke van dinamike (npr. Ostale usluge) — nemaju pocetak_ir/kraj_ir.
        $planItemsVanDinamike = PlanUgovaranja::with($ganttRelations)
            ->where('project_id', $project->id)
            ->where(function ($q) {
                $q->whereNull('pocetak_ir')->orWhereNull('kraj_ir');
            })
            ->where(function ($q) {
                $q->where('status', 'ugovoreno')
                    ->orWhereHas('ugovoriPodizvodjaca')
                    ->orWhereHas('files', function ($f) {
                        $f->where('type', 'ugovor');
                    });
            })
            ->orderBy('id')
            ->get();

        $fallbackStart = ($ugovor && $ugovor->pocetak) ? Carbon::parse($ugovor->pocetak)->startOfDay() : null;
        $fallbackEnd = ($ugovor && $ugovor->kraj) ? Carbon::parse($ugovor->kraj)->startOfDay() : null;
        foreach ($planItems as $it) {
            $p0 = Carbon::parse($it->pocetak_ir)->startOfDay();
            $p1 = Carbon::parse($it->kraj_ir)->startOfDay();
            if (! $fallbackStart || $p0->lt($fallbackStart)) {
                $fallbackStart = $p0->copy();
            }
            if (! $fallbackEnd || $p1->gt($fallbackEnd)) {
                $fallbackEnd = $p1->copy();
            }
        }
        if (! $fallbackStart) {
            $fallbackStart = Carbon::now()->copy()->startOfYear()->startOfDay();
        }
        if (! $fallbackEnd || $fallbackEnd->lte($fallbackStart)) {
            $fallbackEnd = $fallbackStart->copy()->addMonths(6)->endOfDay();
        }

        foreach ($planItems as $item) {
            $item->gantt_van_dinamike = false;
            $item->gantt_date_source = 'dinamika';
        }

        foreach ($planItemsVanDinamike as $item) {
            $ugPod = $item->poslednjiUgovorPodizvodjac;
            $hasUgovor = (bool) (
                ($ugPod && (! empty($ugPod->google_file_id) || (float) ($ugPod->vrednost ?? 0) > 0))
                || ($item->relationLoaded('files') && $item->files->isNotEmpty())
                || strtolower(trim((string) ($item->status ?? ''))) === 'ugovoreno'
            );
            if (! $hasUgovor) {
                continue;
            }

            $start = ($ugPod && $ugPod->pocetak) ? Carbon::parse($ugPod->pocetak)->startOfDay() : $fallbackStart->copy();
            $end = ($ugPod && $ugPod->kraj) ? Carbon::parse($ugPod->kraj)->startOfDay() : $fallbackEnd->copy();
            if ($end->lt($start)) {
                $end = $start->copy()->addDay();
            }

            $dateSource = ($ugPod && ($ugPod->pocetak || $ugPod->kraj)) ? 'ugovor' : 'projekat';
            // Privremeno za prikaz na Gantt-u (ne upisuje se u bazu).
            $item->setAttribute('pocetak_ir', $start->toDateString());
            $item->setAttribute('kraj_ir', $end->toDateString());
            $item->gantt_van_dinamike = true;
            $item->gantt_date_source = $dateSource;
            $item->status = 'ugovoreno';

            $planItems->push($item);
        }

        // Procenat „izvedenosti” po vremenu: proteklo vreme u odnosu na planirano trajanje (pocetak_ir–kraj_ir) do danas.
        // Status završeno na stavci plana => uvek 100% (bez računanja).
        foreach ($planItems as $item) {
            $item->procenat_izvedeno = $this->computeGanttTimeProgressPercent($item);

            // Dodaj poslednju importovanu verziju (planirani datumi) i realnu verziju
            $poslednjaImportovanaVerzija = \App\Models\DinamikaIzvodjenja::where('plan_ugovaranja_id', $item->id)
                ->whereNotNull('import_file_name') // Samo importovane verzije
                ->whereNotNull('pocetak_ir')
                ->whereNotNull('kraj_ir')
                ->orderBy('verzija_br', 'desc')
                ->first();

            $item->planirana_verzija = null;
            if ($poslednjaImportovanaVerzija) {
                $item->planirana_verzija = [
                    'verzija_br' => $poslednjaImportovanaVerzija->verzija_br,
                    'pocetak_ir' => $poslednjaImportovanaVerzija->pocetak_ir,
                    'kraj_ir' => $poslednjaImportovanaVerzija->kraj_ir,
                    'import_file_name' => $poslednjaImportovanaVerzija->import_file_name,
                ];
            }

            // Dodaj realnu verziju (poslednja potvrđena verzija sa realnim datumima)
            $realnaVerzija = \App\Models\DinamikaIzvodjenja::where('plan_ugovaranja_id', $item->id)
                ->where('status_verzije', 'confirmed')
                ->whereNotNull('realni_pocetak')
                ->whereNotNull('realni_kraj')
                ->orderBy('verzija_br', 'desc')
                ->first();

            $item->realna_verzija = null;
            if ($realnaVerzija) {
                $item->realna_verzija = [
                    'verzija_br' => $realnaVerzija->verzija_br,
                    'realni_pocetak' => $realnaVerzija->realni_pocetak,
                    'realni_kraj' => $realnaVerzija->realni_kraj,
                ];
            }

            // Poslednje pomeranje datuma (ghost traka na Ganttu): pomereno_* ili prethodnik (copied_from).
            $item->pomeranje_plan = null;
            $item->pomeranje_realno = null;
            $latestDinForShift = \App\Models\DinamikaIzvodjenja::where('plan_ugovaranja_id', $item->id)
                ->whereNotNull('pocetak_ir')
                ->whereNotNull('kraj_ir')
                ->orderByRaw("CASE WHEN status_verzije = 'confirmed' THEN 0 ELSE 1 END")
                ->orderBy('verzija_br', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            if ($latestDinForShift) {
                $hasPomerenoCols = false;
                try {
                    $hasPomerenoCols = \Schema::hasColumn('dinamika_izvodjenjas', 'pomereno_pocetak_ir');
                } catch (\Throwable $e) {
                    $hasPomerenoCols = false;
                }

                $fromPoc = $hasPomerenoCols ? ($latestDinForShift->pomereno_pocetak_ir ?? null) : null;
                $fromKraj = $hasPomerenoCols ? ($latestDinForShift->pomereno_kraj_ir ?? null) : null;
                if ((!$fromPoc || !$fromKraj) && !empty($latestDinForShift->copied_from_id)) {
                    $prevDin = \App\Models\DinamikaIzvodjenja::where('id', (int) $latestDinForShift->copied_from_id)->first();
                    if ($prevDin && $prevDin->pocetak_ir && $prevDin->kraj_ir) {
                        $samePlan = (string) ($prevDin->pocetak_ir?->format('Y-m-d') ?? $prevDin->pocetak_ir)
                            === (string) ($latestDinForShift->pocetak_ir?->format('Y-m-d') ?? $latestDinForShift->pocetak_ir)
                            && (string) ($prevDin->kraj_ir?->format('Y-m-d') ?? $prevDin->kraj_ir)
                            === (string) ($latestDinForShift->kraj_ir?->format('Y-m-d') ?? $latestDinForShift->kraj_ir);
                        if (!$samePlan) {
                            $fromPoc = $prevDin->pocetak_ir;
                            $fromKraj = $prevDin->kraj_ir;
                        }
                    }
                }
                if ($fromPoc && $fromKraj) {
                    $toPoc = $latestDinForShift->pocetak_ir;
                    $toKraj = $latestDinForShift->kraj_ir;
                    $same = (string) (\Carbon\Carbon::parse($fromPoc)->format('Y-m-d'))
                        === (string) ($toPoc?->format('Y-m-d') ?? $toPoc)
                        && (string) (\Carbon\Carbon::parse($fromKraj)->format('Y-m-d'))
                        === (string) ($toKraj?->format('Y-m-d') ?? $toKraj);
                    if (!$same && $toPoc && $toKraj) {
                        $item->pomeranje_plan = [
                            'from_pocetak' => $fromPoc,
                            'from_kraj' => $fromKraj,
                            'to_pocetak' => $toPoc,
                            'to_kraj' => $toKraj,
                            'verzija_br' => $latestDinForShift->verzija_br,
                            'napomene' => $latestDinForShift->napomene,
                            'dinamika_id' => $latestDinForShift->id,
                        ];
                    }
                }

                $fromRealPoc = $hasPomerenoCols ? ($latestDinForShift->pomereno_realni_pocetak ?? null) : null;
                $fromRealKraj = $hasPomerenoCols ? ($latestDinForShift->pomereno_realni_kraj ?? null) : null;
                $toRealPoc = $latestDinForShift->realni_pocetak;
                $toRealKraj = $latestDinForShift->realni_kraj;
                if ($fromRealPoc && $fromRealKraj && $toRealPoc && $toRealKraj) {
                    $sameReal = (string) (\Carbon\Carbon::parse($fromRealPoc)->format('Y-m-d'))
                        === (string) ($toRealPoc?->format('Y-m-d') ?? $toRealPoc)
                        && (string) (\Carbon\Carbon::parse($fromRealKraj)->format('Y-m-d'))
                        === (string) ($toRealKraj?->format('Y-m-d') ?? $toRealKraj);
                    if (!$sameReal) {
                        $item->pomeranje_realno = [
                            'from_pocetak' => $fromRealPoc,
                            'from_kraj' => $fromRealKraj,
                            'to_pocetak' => $toRealPoc,
                            'to_kraj' => $toRealKraj,
                            'verzija_br' => $latestDinForShift->verzija_br,
                            'napomene' => $latestDinForShift->napomene,
                            'dinamika_id' => $latestDinForShift->id,
                        ];
                    }
                }
            }

            // Izvor odstupanja / napomene: verzija dinamike gde je pomeran datum ili je dodata STOP labela.
            // Pravilo: uzmi najnoviju potvrđenu verziju za ovu stavku koja ima:
            // - label=stop, ili
            // - realni datumi, ili
            // - is_changed=1 (ako kolona postoji)
            $odstupanjeQuery = \App\Models\DinamikaIzvodjenja::where('plan_ugovaranja_id', $item->id)
                ->where('status_verzije', 'confirmed')
                ->where(function ($q) {
                    $q->where('label', 'stop')
                      ->orWhereNotNull('realni_pocetak')
                      ->orWhereNotNull('realni_kraj');
                })
                ->orderBy('verzija_br', 'desc');

            try {
                if (\Schema::hasColumn('dinamika_izvodjenjas', 'is_changed')) {
                    $odstupanjeQuery->where(function ($q) {
                        $q->orWhere('is_changed', 1);
                    });
                }
            } catch (\Throwable $e) {
                // ignore schema checks
            }

            $odst = $odstupanjeQuery->first();
            $item->odstupanje_source = null;
            if ($odst) {
                $item->odstupanje_source = [
                    'id' => $odst->id,
                    'verzija_br' => $odst->verzija_br,
                    'label' => $odst->label,
                    'napomene' => $odst->napomene,
                    'pocetak_ir' => $odst->pocetak_ir,
                    'kraj_ir' => $odst->kraj_ir,
                    'realni_pocetak' => $odst->realni_pocetak,
                    'realni_kraj' => $odst->realni_kraj,
                ];
            }

            // Label source: najnovija dinamika sa labelom (kriticna/stop) za ovu PU stavku.
            // Preferiraj confirmed, ali ako ne postoji, uzmi najnoviju (npr. draft).
            $labelSrc = \App\Models\DinamikaIzvodjenja::where('plan_ugovaranja_id', $item->id)
                ->whereNotNull('label')
                ->orderByRaw("CASE WHEN status_verzije = 'confirmed' THEN 0 ELSE 1 END")
                ->orderBy('verzija_br', 'desc')
                ->first();
            $item->label_source = null;
            if ($labelSrc) {
                $item->label_source = [
                    'id' => $labelSrc->id,
                    'verzija_br' => $labelSrc->verzija_br,
                    'label' => $labelSrc->label,
                    'napomene' => $labelSrc->napomene,
                    'realni_pocetak' => $labelSrc->realni_pocetak,
                    'realni_kraj' => $labelSrc->realni_kraj,
                ];
            }
        }

        $this->attachGanttKolicinaKontrola($planItems, $project);

        // Label na nivou grupe radova: ako bilo koja PU stavka u istoj grupi ima label (kriticna/stop),
        // prikaži badge uz naziv grupe i omogući da se vidi na kojoj tačno PU stavci je label postavljen.
        $groupLabelSources = [];
        foreach ($planItems->groupBy('grupa_radova_id') as $grupaId => $itemsInGroup) {
            if (!$grupaId) continue;

            $planIds = $itemsInGroup->pluck('id')->filter()->values()->all();
            if (empty($planIds)) continue;

            $labelSrc = \App\Models\DinamikaIzvodjenja::whereIn('plan_ugovaranja_id', $planIds)
                ->whereNotNull('label')
                ->orderByRaw("CASE WHEN status_verzije = 'confirmed' THEN 0 ELSE 1 END")
                ->orderBy('verzija_br', 'desc')
                ->first();

            if (!$labelSrc) continue;

            $srcPlanItem = $itemsInGroup->firstWhere('id', $labelSrc->plan_ugovaranja_id);
            $srcPlanNaziv = '';
            if ($srcPlanItem) {
                $srcPlanNaziv = optional($srcPlanItem->pozicijaRadova)->naziv
                    ?? optional($srcPlanItem->grupaRadova)->naziv
                    ?? '';
            }

            $groupLabelSources[$grupaId] = [
                'id' => $labelSrc->id,
                'verzija_br' => $labelSrc->verzija_br,
                'label' => $labelSrc->label,
                'napomene' => $labelSrc->napomene,
                'plan_ugovaranja_id' => $labelSrc->plan_ugovaranja_id,
                'plan_naziv' => $srcPlanNaziv,
            ];
        }

        foreach ($planItems as $item) {
            $item->group_label_source = $groupLabelSources[$item->grupa_radova_id] ?? null;
        }

        // Stavke po grupi (za klik na naziv grupe na ganttu).
        $groupItemsMap = $planItems
            ->groupBy('grupa_radova_id')
            ->map(function ($itemsInGroup) {
                return $itemsInGroup->map(function ($it) {
                    $naziv = optional($it->pozicijaRadova)->naziv
                        ?? optional($it->vrstaRadova)->naziv
                        ?? optional($it->grupaRadova)->naziv
                        ?? ('PU #' . $it->id);
                    $kooperant = optional(optional($it->odobrenaListaPonuda)->poslovniPartner)->naziv ?? null;
                    $dopPayload = $this->ganttDopunskeDinamikaPayload($it);

                    return [
                        'id' => $it->id,
                        'naziv' => $naziv,
                        'kooperant' => $kooperant,
                        'status' => $it->status ?? null,
                        'pocetak_ir' => $it->pocetak_ir,
                        'kraj_ir' => $it->kraj_ir,
                        'has_dopunska_ponuda' => count($dopPayload) > 0,
                        'dopunske_dinamike' => $dopPayload,
                    ];
                })->values()->all();
            })
            ->toArray();

        // Pronađi min i max datume za ceo projekat
        $minDate = null;
        $maxDate = null;

        // Uključi ugovorene datume u raspon
        if ($ugovor && $ugovor->pocetak) {
            $minDate = \Carbon\Carbon::parse($ugovor->pocetak);
        }
        if ($ugovor && $ugovor->kraj) {
            $maxDate = \Carbon\Carbon::parse($ugovor->kraj);
        }

        foreach ($planItems as $item) {
            $pocetak = \Carbon\Carbon::parse($item->pocetak_ir);
            $kraj = \Carbon\Carbon::parse($item->kraj_ir);

            if (!$minDate || $pocetak < $minDate) $minDate = $pocetak;
            if (!$maxDate || $kraj > $maxDate) $maxDate = $kraj;

            // Proveri planiranu verziju (iz importa)
            if ($item->planirana_verzija) {
                $planPocetak = \Carbon\Carbon::parse($item->planirana_verzija['pocetak_ir']);
                $planKraj = \Carbon\Carbon::parse($item->planirana_verzija['kraj_ir']);
                if (!$minDate || $planPocetak < $minDate) $minDate = $planPocetak;
                if (!$maxDate || $planKraj > $maxDate) $maxDate = $planKraj;
            }

            // Proveri realnu verziju
            if ($item->realna_verzija) {
                $realniPocetak = \Carbon\Carbon::parse($item->realna_verzija['realni_pocetak']);
                $realniKraj = \Carbon\Carbon::parse($item->realna_verzija['realni_kraj']);
                if (!$minDate || $realniPocetak < $minDate) $minDate = $realniPocetak;
                if (!$maxDate || $realniKraj > $maxDate) $maxDate = $realniKraj;
            }

            foreach (['pomeranje_plan', 'pomeranje_realno'] as $pomeranjeKey) {
                $pom = $item->{$pomeranjeKey} ?? null;
                if (!is_array($pom)) {
                    continue;
                }
                foreach (['from_pocetak', 'from_kraj', 'to_pocetak', 'to_kraj'] as $dk) {
                    if (empty($pom[$dk])) {
                        continue;
                    }
                    $d = \Carbon\Carbon::parse($pom[$dk]);
                    if (!$minDate || $d < $minDate) {
                        $minDate = $d;
                    }
                    if (!$maxDate || $d > $maxDate) {
                        $maxDate = $d;
                    }
                }
            }
        }

        $ganttPlanAvansByMonth = [];
        $ganttPlanAvansByMonthEur = [];
        $ganttPlanAvansByMonthRsd = [];
        $ganttPlanAvansDetailsByMonth = [];
        try {
            $avansPack = app(GanttPlanAvansService::class)->forProject($project);
            $ganttPlanAvansByMonth = $avansPack['by_month'] ?? [];
            $ganttPlanAvansByMonthEur = $avansPack['by_month_eur'] ?? [];
            $ganttPlanAvansByMonthRsd = $avansPack['by_month_rsd'] ?? [];
            $ganttPlanAvansDetailsByMonth = $avansPack['details_by_month'] ?? [];

            foreach ($ganttPlanAvansDetailsByMonth as $monthRows) {
                foreach ($monthRows as $detailRow) {
                    if (empty($detailRow['date'])) {
                        continue;
                    }
                    $avansDate = Carbon::parse($detailRow['date'])->startOfDay();
                    if (!$minDate || $avansDate < $minDate) {
                        $minDate = $avansDate->copy();
                    }
                    if (!$maxDate || $avansDate > $maxDate) {
                        $maxDate = $avansDate->copy();
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Gantt plan avans nije učitan: '.$e->getMessage());
            $ganttPlanAvansByMonth = [];
            $ganttPlanAvansByMonthEur = [];
            $ganttPlanAvansByMonthRsd = [];
            $ganttPlanAvansDetailsByMonth = [];
        }

        // Bez kompletnog opsega: dopuni tekućom godinom da mesečni CF / KPI i dalje rade.
        $ganttDateRangeIsFallback = false;
        if (!$minDate) {
            $ganttDateRangeIsFallback = true;
            $minDate = Carbon::now()->copy()->startOfYear()->startOfDay();
        }
        if (!$maxDate) {
            $ganttDateRangeIsFallback = true;
            $maxDate = Carbon::now()->copy()->endOfYear()->endOfDay();
        }

        $ganttMonthlyMetrics = $this->computeGanttMonthlyMetrics($planItems, $minDate, $maxDate);
        $ganttMonthlyWeekDetails = $this->computeGanttMonthlyWeekDetails($planItems, $minDate, $maxDate);

        $ganttTimelineValuta = $planItems->pluck('valuta')->filter()->first()
            ?? optional($ugovor)->valuta
            ?? 'RSD';
        $ganttIsEurTimeline = strtoupper((string) $ganttTimelineValuta) === 'EUR';

        // Priliv / Napl po mesecu: PSIT (konta 2040 potraživanja + 4300 primljeni avansi).
        $ganttNaplacenoByMonth = [];
        $ganttNaplacenoEurByMonth = [];
        $ganttNaplacenoRsdByMonth = [];
        $ganttNaplacenoDisplayByMonth = [];
        $ganttNaplacenoTotalRsd = 0.0;
        $ganttNaplacenoTotalEur = 0.0;
        $ganttPsitNaplacenoContext = ['connected' => false, 'partner' => null, 'oj_sifre' => [], 'row_count' => 0, 'strategy' => 'partner_oj_only', 'analitika_terms' => []];
        $ganttFinTroskoviRows = [];
        $ganttCashflowFrom = $minDate ? Carbon::parse($minDate)->startOfMonth() : null;
        $ganttCashflowTo = $maxDate ? Carbon::parse($maxDate)->endOfMonth() : null;

        // Ispl / odliv po mesecu: FIN knjiženja na kontima iz GanttCashflowPsitService::ISPL_KONTO_GROUPS (5300/5310/5334/5110/5111) po analitici projekta.
        $ganttIsplacenoByMonth = [];
        $ganttIsplacenoByMonthByGroup = [];
        $ganttIsplacenoTotalsByGroup = [];
        $ganttIsplDetailRows = [];
        try {
            $psitIsplService = app(GanttCashflowPsitService::class);
            $isplGrouped = $psitIsplService->isplGroupedByMonth($project, $ganttCashflowFrom, $ganttCashflowTo);
            $ganttIsplacenoByMonth = $isplGrouped['by_month'];
            $ganttIsplacenoByMonthByGroup = $isplGrouped['by_month_by_group'];
            $ganttIsplacenoTotalsByGroup = $isplGrouped['totals_by_group'];
            $ganttIsplDetailRows = $psitIsplService
                ->isplDetailRows(
                    $project,
                    $ganttCashflowFrom
                        ? Carbon::parse($ganttCashflowFrom)->copy()->startOfYear()->subYears(1)
                        : now()->copy()->startOfYear()->subYears(2),
                    $ganttCashflowTo
                        ? Carbon::parse($ganttCashflowTo)->copy()->endOfYear()->addYear()
                        : now()->copy()->endOfYear()->addYear()
                );
        } catch (\Throwable $e) {
            // keep gantt rendering even if FIN query fails
        }
        $ganttIsplacenoTotal = array_sum($ganttIsplacenoByMonth);

        try {
            $psitService = app(GanttCashflowPsitService::class);
            $naplacenoGrouped = $psitService->naplacenoGroupedByMonth($project, $ganttCashflowFrom, $ganttCashflowTo);
            // Mesečni CF ostaje u opsegu Gantt-a; KPI „Naplaćeno” = ukupan priliv projekta iz PSIT-a.
            $ganttNaplacenoByMonth = $naplacenoGrouped['din'];
            $ganttNaplacenoEurByMonth = $naplacenoGrouped['eur'];
            $ganttNaplacenoRsdByMonth = $naplacenoGrouped['rsd'];
            $ganttNaplacenoDisplayByMonth = $psitService->naplacenoDisplayByMonth($project, $ganttCashflowFrom, $ganttCashflowTo);
            $psitTotalsAll = $psitService->naplacenoTotalsByCurrency($project, null, null);
            $ganttNaplacenoTotalEur = (float) ($psitTotalsAll['EUR'] ?? 0);
            $ganttNaplacenoTotalRsd = (float) ($psitTotalsAll['RSD'] ?? 0);
            $ganttPsitNaplacenoContext = $psitService->naplacenoFetchContext($project, $ganttCashflowFrom, $ganttCashflowTo);
            $ganttFinTroskoviRows = $psitService->troskoviByPartnerKonto($project, $ganttCashflowFrom, $ganttCashflowTo);
        } catch (\Throwable $e) {
            Log::warning('Gantt PSIT naplaceno nije učitano: ' . $e->getMessage());
            $ganttPsitNaplacenoContext = ['connected' => false, 'partner' => null, 'oj_sifre' => [], 'row_count' => 0, 'strategy' => 'partner_oj_only', 'analitika_terms' => []];
            $ganttFinTroskoviRows = [];
        }

        // Projektovana vrednost za naplatu: vrednost_ugovora investitora raspoređena po mesecima.
        $ganttProjektovanaNaplataByMonth = $this->computeGanttProjektovanaNaplataByMonth($ugovor, $minDate, $maxDate);
        $ganttProjektovanaNaplataTotal = array_sum($ganttProjektovanaNaplataByMonth);
        $ganttProjektovanaNaplataValuta = (string) ($ugovor?->valuta ?? $ganttTimelineValuta ?? 'RSD');

        // Zbirno ispred prikaza po mesecima.
        // Ukupno PU = zbir ugovorenih vrednosti sa ugovora podizvođača, razdvojeno po valuti.
        $ganttTotalPuByCurrency = UgovorPodizvodjac::query()
            ->whereHas('planUgovaranja', function ($q) use ($project) {
                $q->where('project_id', $project->id);
            })
            ->selectRaw("COALESCE(NULLIF(TRIM(valuta), ''), 'RSD') as valuta, SUM(COALESCE(vrednost, 0)) as total")
            ->groupBy(DB::raw("COALESCE(NULLIF(TRIM(valuta), ''), 'RSD')"))
            ->orderBy('valuta')
            ->get()
            ->map(function ($row) {
                return [
                    'valuta' => (string) ($row->valuta ?: 'RSD'),
                    'total' => (float) ($row->total ?? 0),
                ];
            })
            ->filter(fn ($row) => ($row['total'] ?? 0) > 0)
            ->values();
        $ganttTotalPuPlan = (float) $ganttTotalPuByCurrency->sum('total');
        // Uračunato ka investitoru = zbir vrednosti ponuda iz lista ponuda čiji je dokument označen kao uračunat.
        $uracunatoListaPonudaIds = \App\Models\PonudaDokument::query()
            ->where('uracunato_u_izlaznu_ponudu', true)
            ->whereHas('ponuda', function ($q) use ($project) {
                $q->where('project_id', $project->id);
            })
            ->pluck('lista_ponuda_id')
            ->filter()
            ->unique()
            ->values();
        $ganttTotalUracunatoInvestitor = (float) ListaPonuda::query()
            ->whereIn('id', $uracunatoListaPonudaIds)
            ->sum('vrednost_radova');

        // Nabavke: suma svih računa sa naloga za projekat (troškovi gradilišta)
        $nalogIds = \App\Models\Nalog::query()
            ->where(function ($q) use ($project) {
                $q->where('projekat', $project->id)
                    ->orWhere('project_id', $project->id);
            })
            ->pluck('id');
        $ganttNaloziCount = (int) $nalogIds->count();
        $ganttNaloziTotalRacuni = (float) \App\Models\RacunNaloga::query()
            ->whereIn('nalog_id', $nalogIds)
            ->sum('iznos');

        // % neugovorenih radova iz dinamike (poslednja verzija projekta).
        // Stavka se smatra ugovorenom samo ako je vezana na plan stavku koja ima:
        // - status = "ugovoreno"
        // - vrednost_radova > 0
        $latestDinamikaVerzija = DinamikaIzvodjenja::where('project_id', $project->id)->max('verzija_br');
        $dinamikaBaseQuery = DinamikaIzvodjenja::where('project_id', $project->id);
        if ($latestDinamikaVerzija) {
            $dinamikaBaseQuery->where('verzija_br', $latestDinamikaVerzija);
        }
        $ganttDinamikaUkupnoStavki = (clone $dinamikaBaseQuery)->count();
        $ganttUgovorenoPlan = function ($q) {
            $q->whereRaw('LOWER(COALESCE(status, "")) = ?', ['ugovoreno'])
                ->where('vrednost_radova', '>', 0);
        };
        $ganttDinamikaUgovoreneStavke = (clone $dinamikaBaseQuery)
            ->where(function ($q) use ($ganttUgovorenoPlan) {
                $q->whereHas('planUgovaranja', $ganttUgovorenoPlan);
                if (\Schema::hasTable('dinamika_plan_links')) {
                    $q->orWhereHas('planLinks.plan', $ganttUgovorenoPlan);
                }
            })
            ->count();
        $ganttDinamikaNeugovoreneStavke = max(0, $ganttDinamikaUkupnoStavki - $ganttDinamikaUgovoreneStavke);
        $ganttDinamikaNeugovorenePct = $ganttDinamikaUkupnoStavki > 0
            ? round(($ganttDinamikaNeugovoreneStavke / $ganttDinamikaUkupnoStavki) * 100, 1)
            : 0.0;

        $ganttSummaryValuta = UgovorPodizvodjac::query()
            ->whereHas('planUgovaranja', function ($q) use ($project) {
                $q->where('project_id', $project->id);
            })
            ->whereNotNull('valuta')
            ->value('valuta')
            ?? $ganttTimelineValuta;

        $ganttSaldoByUgovorId = $this->buildGanttSaldoByUgovorId($project);
        $ganttSituacijeByUgovorId = $this->buildGanttSituacijeByUgovorId($project);
        $ganttOstaloNaplataPctByUgovorId = $this->buildGanttOstaloNaplataPctByUgovorId(
            $project,
            $ganttSituacijeByUgovorId,
            $ganttIsplDetailRows
        );
        $ganttGkKolicinaByUgovorId = $this->buildGanttGkKolicinaByUgovorId($project);
        $ganttGkMeseci = $this->buildGanttGkMeseci($minDate, $maxDate);
        $ganttOdobrenaPonudaByUgovorId = $this->buildGanttOdobrenaPonudaByUgovorId($project);

        $ganttInvestitorNaplata = $this->buildGanttInvestitorNaplataContext(
            $ugovor,
            (float) $ganttNaplacenoTotalRsd,
            (float) $ganttNaplacenoTotalEur,
        );

        try {
            app(\App\Services\Dinamika\DinamikaZavisnostLinker::class)->decoratePlanItems($planItems);
        } catch (\Throwable $e) {
            report($e);
        }

        $ganttFinanceChart = $this->buildGanttFinanceChartData(
            naplRsd: (float) $ganttNaplacenoTotalRsd,
            naplEur: (float) $ganttNaplacenoTotalEur,
            isplRsd: (float) $ganttIsplacenoTotal,
            isplTotalsByGroup: $ganttIsplacenoTotalsByGroup,
            nabavkeRsd: (float) $ganttNaloziTotalRacuni,
            puByCurrency: $ganttTotalPuByCurrency,
            neugovorenePct: (float) $ganttDinamikaNeugovorenePct,
            ugovoreneStavke: (int) $ganttDinamikaUgovoreneStavke,
            neugovoreneStavke: (int) $ganttDinamikaNeugovoreneStavke,
            ukupnoStavki: (int) $ganttDinamikaUkupnoStavki,
            investitorNaplata: $ganttInvestitorNaplata,
        );

        $izvodjenjeNabavkaCoverage = app(GanttIzvodjenjeNabavkaCoverageService::class)->forProject($project);

        return view('plan.ugovaranja.gantt-view', compact(
            'project',
            'ugovor',
            'planItems',
            'groupItemsMap',
            'minDate',
            'maxDate',
            'ganttDateRangeIsFallback',
            'ganttMonthlyMetrics',
            'ganttMonthlyWeekDetails',
            'ganttIsplacenoByMonth',
            'ganttIsplacenoByMonthByGroup',
            'ganttIsplacenoTotalsByGroup',
            'ganttIsplacenoTotal',
            'ganttIsplDetailRows',
            'ganttFinTroskoviRows',
            'ganttNaplacenoByMonth',
            'ganttNaplacenoEurByMonth',
            'ganttNaplacenoRsdByMonth',
            'ganttNaplacenoDisplayByMonth',
            'ganttPsitNaplacenoContext',
            'ganttNaplacenoTotalRsd',
            'ganttNaplacenoTotalEur',
            'ganttProjektovanaNaplataByMonth',
            'ganttProjektovanaNaplataTotal',
            'ganttProjektovanaNaplataValuta',
            'ganttTimelineValuta',
            'ganttIsEurTimeline',
            'ganttPlanAvansByMonth',
            'ganttPlanAvansByMonthEur',
            'ganttPlanAvansByMonthRsd',
            'ganttPlanAvansDetailsByMonth',
            'ganttTotalPuPlan',
            'ganttTotalPuByCurrency',
            'ganttTotalUracunatoInvestitor',
            'ganttSummaryValuta',
            'ganttNaloziCount',
            'ganttNaloziTotalRacuni',
            'ganttDinamikaUkupnoStavki',
            'ganttDinamikaUgovoreneStavke',
            'ganttDinamikaNeugovoreneStavke',
            'ganttDinamikaNeugovorenePct',
            'ganttSaldoByUgovorId',
            'ganttSituacijeByUgovorId',
            'ganttOstaloNaplataPctByUgovorId',
            'ganttGkKolicinaByUgovorId',
            'ganttGkMeseci',
            'ganttOdobrenaPonudaByUgovorId',
            'ganttFinanceChart',
            'ganttInvestitorNaplata',
            'izvodjenjeNabavkaCoverage'
        ));
    }

    /**
     * Označi / skini labelu „direktni troškovi” na stavci dinamike (Gantt lista bez ugovora).
     */
    public function toggleAkvizacioniTrosak(Request $request, Project $project, DinamikaIzvodjenja $dinamika)
    {
        abort_unless(auth()->check() && auth()->user()->hasAnyRole(['admin', 'superadmin']), 403);
        abort_unless((int) $dinamika->project_id === (int) $project->id, 404);

        if (! Schema::hasColumn('dinamika_izvodjenjas', 'akvizacioni_trosak')) {
            return redirect()
                ->route('plan-ugovaranja.gantt-view', $project)
                ->with('error', 'Migracija za direktne troškove nije pokrenuta.');
        }

        $on = $request->boolean('akvizacioni_trosak');
        $before = app(\App\Services\Dinamika\DinamikaStavkaChangeLogger::class)->captureAttributes($dinamika);
        $dinamika->akvizacioni_trosak = $on;
        $dinamika->save();
        app(\App\Services\Dinamika\DinamikaStavkaChangeLogger::class)->logUpdated($dinamika, $before, auth()->id());

        return redirect()
            ->route('plan-ugovaranja.gantt-view', [
                'project' => $project,
                'coverage_lista' => $on ? 'akvizacioni' : 'nije',
            ])
            ->with('success', $on
                ? 'Pozicija je označena kao direktni troškovi.'
                : 'Labela direktni troškovi je uklonjena.');
    }

    /**
     * Store a manual građevinska knjiga quantity row linked to a subcontractor contract.
     */
    public function storeGkKolicina(Request $request, Project $project)
    {
        abort_unless(auth()->check() && auth()->user()->canEnterGkKolicine(), 403);

        $data = $request->validate([
            'ugovor_podizvodjac_id' => 'required|integer|exists:ugovor_podizvodjacs,id',
            'plan_ugovaranja_id' => 'nullable|integer|exists:plan_ugovaranjas,id',
            'mesec' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'sifra' => 'nullable|string|max:100',
            'opis' => 'nullable|string|max:1000',
            'jedinica' => 'nullable|string|max:50',
            'kolicina' => 'required|numeric',
            'napomena' => 'nullable|string|max:2000',
            'grupa_radova_id' => 'nullable|integer',
            'vrsta_radova_id' => 'nullable|integer',
            'pozicija_radova_id' => 'nullable|integer',
            'podpozicija_radova_id' => 'nullable|integer',
            'kat_label' => 'nullable|string|max:500',
        ]);

        $ugovor = UgovorPodizvodjac::query()
            ->whereKey((int) $data['ugovor_podizvodjac_id'])
            ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
            ->firstOrFail();

        $planId = $data['plan_ugovaranja_id'] ?? $ugovor->plan_ugovaranja_id;
        if ($planId) {
            $planOk = PlanUgovaranja::query()
                ->whereKey((int) $planId)
                ->where('project_id', $project->id)
                ->exists();
            abort_unless($planOk, 422);
        }

        $payload = [
            'project_id' => $project->id,
            'plan_ugovaranja_id' => $planId,
            'ugovor_podizvodjac_id' => $ugovor->id,
            'sifra' => $data['sifra'] ?? null,
            'opis' => $data['opis'] ?? null,
            'jedinica' => $data['jedinica'] ?? null,
            'kolicina' => $data['kolicina'],
            'izvor' => 'rucno',
            'napomena' => $data['napomena'] ?? null,
        ];
        if (Schema::hasColumn('ugovor_gk_kolicinas', 'mesec')) {
            $payload['mesec'] = $data['mesec'] ?? null;
        }
        if (Schema::hasColumn('ugovor_gk_kolicinas', 'grupa_radova_id')) {
            $payload['grupa_radova_id'] = $data['grupa_radova_id'] ?? null;
            $payload['vrsta_radova_id'] = $data['vrsta_radova_id'] ?? null;
            $payload['pozicija_radova_id'] = $data['pozicija_radova_id'] ?? null;
            $payload['podpozicija_radova_id'] = $data['podpozicija_radova_id'] ?? null;
            $payload['kat_label'] = $data['kat_label'] ?? null;
            $payload['kat_score'] = ($data['grupa_radova_id'] ?? $data['vrsta_radova_id'] ?? $data['pozicija_radova_id'])
                ? PredmerKategorijaMatcher::LINK_SCORE
                : null;
        }

        UgovorGkKolicina::create($payload);

        return redirect()
            ->route('plan-ugovaranja.gantt-view', $project)
            ->with('success', 'Količina iz građevinske knjige sačuvana.');
    }

    public function destroyGkKolicina(Project $project, UgovorGkKolicina $kolicina)
    {
        abort_unless(auth()->check() && auth()->user()->canEnterGkKolicine(), 403);
        abort_unless((int) $kolicina->project_id === (int) $project->id, 404);

        $kolicina->delete();

        return redirect()
            ->route('plan-ugovaranja.gantt-view', $project)
            ->with('success', 'Količina obrisana.');
    }

    /**
     * Unos realizovane količine za jednu stavku predmera iz odobrene ponude, po mesecu.
     * Nije vezano za ulazne situacije / PSIT.
     */
    public function storeGkKolicinaRealizacija(Request $request, Project $project, UgovorGkKolicina $kolicina)
    {
        abort_unless(auth()->check() && auth()->user()->canEnterGkKolicine(), 403);
        abort_unless((int) $kolicina->project_id === (int) $project->id, 404);
        abort_unless(Schema::hasTable('ugovor_gk_kolicina_realizacijas'), 422, 'Tabela realizacije nije dostupna.');
        abort_unless(Schema::hasColumn('ugovor_gk_kolicina_realizacijas', 'mesec'), 422, 'Migracija za mesec nije pokrenuta.');

        $data = $request->validate([
            'mesec' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'kolicina' => 'nullable',
        ]);

        $mesec = $data['mesec'];
        $raw = $data['kolicina'] ?? null;
        $qty = is_string($raw) || is_numeric($raw)
            ? self::parseLocalizedDecimal($raw)
            : null;

        if ($qty === null) {
            UgovorGkKolicinaRealizacija::query()
                ->where('ugovor_gk_kolicina_id', $kolicina->id)
                ->where('mesec', $mesec)
                ->delete();
        } else {
            UgovorGkKolicinaRealizacija::query()->updateOrCreate(
                [
                    'ugovor_gk_kolicina_id' => $kolicina->id,
                    'mesec' => $mesec,
                ],
                ['kolicina' => $qty]
            );
        }

        $this->stampGkVisakNapomena($kolicina->fresh());

        $serialized = $this->serializeGkKolicinaRows(collect([$kolicina->fresh()]))[0] ?? null;

        return response()->json([
            'ok' => true,
            'row' => $serialized,
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Zatvori / ponovo otvori poziciju predmera iz odobrene ponude.
     */
    public function toggleGkKolicinaZatvorena(Request $request, Project $project, UgovorGkKolicina $kolicina)
    {
        abort_unless(auth()->check() && auth()->user()->canEnterGkKolicine(), 403);
        abort_unless((int) $kolicina->project_id === (int) $project->id, 404);
        abort_unless(Schema::hasColumn('ugovor_gk_kolicinas', 'zatvorena'), 422, 'Pokreni migracije za zatvaranje pozicije.');

        $request->validate([
            'zatvorena' => 'required|boolean',
        ]);
        $closed = $request->boolean('zatvorena');
        $kolicina->zatvorena = $closed;
        $kolicina->zatvorena_at = $closed ? now() : null;
        $kolicina->save();

        $this->stampGkVisakNapomena($kolicina->fresh());

        $serialized = $this->serializeGkKolicinaRows(collect([$kolicina->fresh()]))[0] ?? null;

        return response()->json([
            'ok' => true,
            'row' => $serialized,
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Uvezi količine iz Excel odobrene ponude u ugovor_gk_kolicinas.
     * PDF / oštećen / nedostajući fajl vraća reason (missing|not_excel|corrupt|empty), bez OCR.
     * Zamenjuje prethodne redove sa izvor=odobrena_ponuda; ručne (rucno/sken) ostaju.
     */
    public function importGkKolicinaFromOdobrenaPonuda(
        Request $request,
        Project $project,
        OdobrenaPonudaKolicinaExtractor $extractor,
    ) {
        abort_unless(auth()->check() && auth()->user()->canEnterGkKolicine(), 403);
        abort_unless(Schema::hasTable('ugovor_gk_kolicinas'), 422, 'Tabela ugovor_gk_kolicinas nije dostupna.');

        $data = $request->validate([
            'ugovor_podizvodjac_id' => 'required|integer|exists:ugovor_podizvodjacs,id',
            'plan_ugovaranja_id' => 'nullable|integer|exists:plan_ugovaranjas,id',
        ]);

        $ugovor = UgovorPodizvodjac::query()
            ->whereKey((int) $data['ugovor_podizvodjac_id'])
            ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
            ->firstOrFail();

        $planId = $data['plan_ugovaranja_id'] ?? $ugovor->plan_ugovaranja_id;
        $plan = null;
        if ($planId) {
            $plan = PlanUgovaranja::query()
                ->whereKey((int) $planId)
                ->where('project_id', $project->id)
                ->first();
            abort_unless((bool) $plan, 422);
        }

        $izvor = 'odobrena_ponuda';
        $sourceLabel = 'Excela odobrene ponude';
        $fromAnaliza = app(OfferComparisonKooperantStavke::class)->rowsForUgovor($project, $ugovor);
        if (($fromAnaliza['rows'] ?? []) !== []) {
            $extracted = [
                'rows' => $fromAnaliza['rows'],
                'method' => 'analiza_obrada',
                'source' => $fromAnaliza['source'],
                'ponuda' => [
                    'filename' => $fromAnaliza['comparison_title'],
                    'kind' => 'analiza',
                ],
            ];
            $izvor = OfferComparisonKooperantStavke::IZVOR;
            $sourceLabel = 'gotove obrade analize ('.$fromAnaliza['comparison_title'].')';
        } else {
        try {
            $extracted = $extractor->extractForUgovor($project, $ugovor);
        } catch (OdobrenaPonudaExtractException $e) {
            $extra = $fromAnaliza['reason'] ?? null;

            return response()->json([
                'ok' => false,
                'reason' => $e->reason,
                'message' => $this->utf8ForJson($e->getMessage().($extra ? ' '.$extra : '')),
                'ponuda' => $e->ponuda,
                'suggest_pdf_boq' => $e->reason === 'not_excel',
            ], 422, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'reason' => 'error',
                'message' => $this->utf8ForJson($e->getMessage()),
            ], 422, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        }

        $rows = $extracted['rows'] ?? [];
        if ($rows === []) {
            return response()->json([
                'ok' => false,
                'reason' => 'empty',
                'message' => 'Nijedna stavka sa količinom nije pronađena u odobrenoj ponudi.',
                'ponuda' => $extracted['ponuda'] ?? null,
            ], 422, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }

        $stamped = $this->stampGkKategorijeFromListaPonuda($project, $plan, $rows);
        $rows = $stamped['rows'];

        $hasKat = Schema::hasColumn('ugovor_gk_kolicinas', 'grupa_radova_id');
        $linkedKat = 0;

        $saved = [];
        DB::transaction(function () use ($project, $ugovor, $planId, $rows, $hasKat, $izvor, &$saved, &$linkedKat) {
            $existing = UgovorGkKolicina::query()
                ->where('project_id', $project->id)
                ->where('ugovor_podizvodjac_id', $ugovor->id)
                ->where('izvor', $izvor)
                ->orderBy('id')
                ->get();
            $byKey = [];
            foreach ($existing as $row) {
                $key = $this->gkPredmerRowKey($row->sifra, $row->opis);
                $byKey[$key] ??= [];
                $byKey[$key][] = $row;
            }

            $keepIds = [];
            foreach ($rows as $row) {
                $payload = [
                    'project_id' => $project->id,
                    'plan_ugovaranja_id' => $planId,
                    'ugovor_podizvodjac_id' => $ugovor->id,
                    'sifra' => $row['sifra'] ?? null,
                    'opis' => $row['opis'] ?? null,
                    'jedinica' => $row['jedinica'] ?? null,
                    'kolicina' => $row['kolicina'],
                    'izvor' => $izvor,
                    'napomena' => $row['napomena'] ?? null,
                ];
                if (Schema::hasColumn('ugovor_gk_kolicinas', 'mesec')) {
                    $payload['mesec'] = null;
                }
                if ($hasKat) {
                    $hasIds = ! empty($row['grupa_radova_id']) || ! empty($row['vrsta_radova_id'])
                        || ! empty($row['pozicija_radova_id']) || ! empty($row['podpozicija_radova_id']);
                    $payload['grupa_radova_id'] = $row['grupa_radova_id'] ?? null;
                    $payload['vrsta_radova_id'] = $row['vrsta_radova_id'] ?? null;
                    $payload['pozicija_radova_id'] = $row['pozicija_radova_id'] ?? null;
                    $payload['podpozicija_radova_id'] = $row['podpozicija_radova_id'] ?? null;
                    $payload['kat_label'] = $row['kat_label'] ?? null;
                    $payload['kat_score'] = isset($row['kat_score']) ? (int) $row['kat_score'] : null;
                    if ($hasIds) {
                        $linkedKat++;
                    }
                }

                $key = $this->gkPredmerRowKey($payload['sifra'], $payload['opis']);
                $match = ($byKey[$key] ?? []) !== [] ? array_shift($byKey[$key]) : null;
                if ($match) {
                    $match->fill($payload);
                    $match->save();
                    $saved[] = $match;
                    $keepIds[] = (int) $match->id;
                } else {
                    $created = UgovorGkKolicina::create($payload);
                    $saved[] = $created;
                    $keepIds[] = (int) $created->id;
                }
            }

            $obsolete = UgovorGkKolicina::query()
                ->where('project_id', $project->id)
                ->where('ugovor_podizvodjac_id', $ugovor->id)
                ->where('izvor', $izvor);
            if ($keepIds !== []) {
                $obsolete->whereNotIn('id', $keepIds);
            }
            $obsolete->delete();
        });

        $all = UgovorGkKolicina::query()
            ->where('project_id', $project->id)
            ->where('ugovor_podizvodjac_id', $ugovor->id)
            ->orderBy('id')
            ->get();

        $katMsg = '';
        if ($hasKat) {
            $katMsg = ' Kategorija sa odobrene liste / povezanih pozicija predmera'
                .($stamped['from_dinamika'] > 0
                    ? ' ('.$stamped['from_dinamika'].' po poziciji predmera).'
                    : ' (Excel pozicije još nisu povezane sa kategorijama posle odobrenja).');
        }

        return response()->json([
            'ok' => true,
            'imported' => count($saved),
            'kategorije_povezano' => $linkedKat,
            'method' => $extracted['method'] ?? null,
            'source' => $extracted['source'] ?? null,
            'ponuda' => $extracted['ponuda'] ?? null,
            'message' => 'Uvezeno '.count($saved).' stavki predmera iz '.$sourceLabel.'.'.$katMsg.' Unesi realizovane količine po mesecu (nije vezano za situacije).',
            'rows' => $this->serializeGkKolicinaRows($all),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * PDF: Document AI → draft tabela pozicija (ne piše u ugovor_gk_kolicinas dok se ne potvrdi).
     */
    public function extractGkPdfBoqDraft(
        Request $request,
        Project $project,
        OdobrenaPonudaKolicinaExtractor $extractor,
        \App\Services\DocumentAi\PdfBoqPipeline $pipeline,
        \App\Services\DocumentAi\PdfBoqDraftStore $drafts,
    ) {
        abort_unless(auth()->check() && auth()->user()->canEnterGkKolicine(), 403);

        $data = $request->validate([
            'ugovor_podizvodjac_id' => 'required|integer|exists:ugovor_podizvodjacs,id',
            'plan_ugovaranja_id' => 'nullable|integer|exists:plan_ugovaranjas,id',
        ]);

        $ugovor = UgovorPodizvodjac::query()
            ->whereKey((int) $data['ugovor_podizvodjac_id'])
            ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
            ->firstOrFail();

        $candidate = $extractor->firstPdfCandidate($ugovor);
        if ($candidate === null) {
            return response()->json([
                'ok' => false,
                'reason' => 'missing',
                'message' => 'Nema odobrene ponude za ovog kooperanta. Dodaj Excel ili PDF na planu podugovaranja.',
            ], 422, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }

        $ponuda = $extractor->ponudaMeta($candidate);
        $localPath = null;
        try {
            [$localPath, $ext] = $extractor->downloadCandidatePublic($project, $candidate);
            $ext = strtolower((string) $ext);
            if ($ext !== 'pdf') {
                return response()->json([
                    'ok' => false,
                    'reason' => 'not_pdf',
                    'message' => 'Fajl nije PDF (ext=.'.$ext.'). Za Excel koristi „Uvezi iz odobrene ponude”.',
                    'ponuda' => $ponuda,
                ], 422, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            }

            $items = [];
            $provider = 'none';
            $legacyMethod = null;

            try {
                $result = $pipeline->run($localPath, $candidate['filename'] ?? basename($localPath));
                $items = $result['items'];
                $provider = $result['document']->source;
            } catch (\App\Services\DocumentAi\DocumentAiException $e) {
                \Log::info('GK PDF BOQ Document AI failed, trying legacy OCR', ['error' => $e->getMessage()]);
                $provider = 'docai-failed';
            }

            // Document AI često uhvati samo tehnički list (5–8 redova).
            // Paddle+heuristika+Ollama ide kroz više strana — spoji / zameni ako je bogatiji.
            try {
                $legacy = $extractor->extractPdfBoqFromPath($localPath);
                $legacyRows = $legacy['rows'] ?? [];
                $legacyMethod = $legacy['method'] ?? 'pdf-legacy';
                if ($legacyRows !== []) {
                    $mappedLegacy = [];
                    foreach ($legacyRows as $row) {
                        $mappedLegacy[] = [
                            'sifra' => $row['sifra'] ?? null,
                            'redni_broj' => $row['sifra'] ?? null,
                            'opis' => $row['opis'] ?? null,
                            'jm' => $row['jedinica'] ?? null,
                            'jedinica' => $row['jedinica'] ?? null,
                            'kolicina' => $row['kolicina'] ?? null,
                            'cena' => null,
                            'ukupno' => null,
                            'provider' => $legacyMethod,
                            'extract_path' => 'pdf-legacy',
                            'page' => null,
                            'match_key' => mb_strtolower(trim(
                                ($row['sifra'] ?? '').'|'.($row['opis'] ?? '').'|'.($row['jedinica'] ?? '')
                            )),
                        ];
                    }
                    $merged = $this->mergeGkBoqDraftItems($items, $mappedLegacy);
                    if (
                        count($merged) > count($items)
                        || count($items) < 12
                        || count($mappedLegacy) > count($items)
                    ) {
                        $items = count($mappedLegacy) > count($merged) ? $mappedLegacy : $merged;
                        $provider = $provider === 'none' || $provider === 'docai-failed'
                            ? $legacyMethod
                            : $provider.'+'.$legacyMethod;
                    }
                }
            } catch (\Throwable $e) {
                \Log::info('GK PDF BOQ legacy merge skipped', ['error' => $e->getMessage()]);
                if ($items === []) {
                    return response()->json([
                        'ok' => false,
                        'reason' => 'empty',
                        'message' => $this->utf8ForJson(
                            'PDF nije pročitan (Document AI i OCR). '
                            .$e->getMessage()
                            .' Proveri PaddleOCR/Docling ili dodaj Excel.'
                        ),
                        'ponuda' => $ponuda,
                        'provider' => $provider,
                    ], 422, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                }
            }

            if ($items === []) {
                return response()->json([
                    'ok' => false,
                    'reason' => 'empty',
                    'message' => 'Nije prepoznata nijedna stavka sa količinom iz PDF-a. Dodaj Excel verziju odobrene ponude.',
                    'ponuda' => $ponuda,
                    'provider' => $provider,
                ], 422, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            }

            $rows = array_map(function (array $item) {
                $opis = app(\App\Services\DocumentAi\BoqOpisNormalizer::class)
                    ->clean(isset($item['opis']) ? (string) $item['opis'] : null);

                return [
                    'sifra' => $item['sifra'] ?? $item['redni_broj'] ?? null,
                    'opis' => $opis,
                    'jedinica' => $item['jedinica'] ?? $item['jm'] ?? null,
                    'kolicina' => $item['kolicina'] ?? null,
                    'cena' => $item['cena'] ?? null,
                    'ukupno' => $item['ukupno'] ?? null,
                    'provider' => $item['provider'] ?? null,
                    'extract_path' => $item['extract_path'] ?? null,
                    'page' => $item['page'] ?? null,
                ];
            }, $items);

            $payload = [
                'status' => 'draft',
                'provider' => $provider,
                'legacy_method' => $legacyMethod,
                'extracted_at' => now()->toIso8601String(),
                'plan_ugovaranja_id' => $data['plan_ugovaranja_id'] ?? $ugovor->plan_ugovaranja_id,
                'ponuda' => $ponuda,
                'items' => $rows,
            ];
            $drafts->put('gantt_ugovor', (int) $ugovor->id, $payload);

            return response()->json([
                'ok' => true,
                'draft' => $payload,
                'message' => 'Napravljena draft tabela ('.count($rows).' stavki, '.$provider.').'
                    .(count($rows) < 12
                        ? ' Malo stavki — pregledaj draft ili dodaj Excel predmer.'
                        : ' Pregledaj opise i potvrdi.'),
            ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'reason' => 'error',
                'message' => $this->utf8ForJson($e->getMessage()),
                'ponuda' => $ponuda,
            ], 422, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        } finally {
            if (is_string($localPath) && is_file($localPath)) {
                @unlink($localPath);
            }
        }
    }

    /**
     * Potvrdi draft PDF tabelu → upsert ugovor_gk_kolicinas (isti path kao Excel uvoz).
     */
    public function confirmGkPdfBoqDraft(
        Request $request,
        Project $project,
        \App\Services\DocumentAi\PdfBoqDraftStore $drafts,
    ) {
        abort_unless(auth()->check() && auth()->user()->canEnterGkKolicine(), 403);
        abort_unless(Schema::hasTable('ugovor_gk_kolicinas'), 422, 'Tabela ugovor_gk_kolicinas nije dostupna.');

        $data = $request->validate([
            'ugovor_podizvodjac_id' => 'required|integer|exists:ugovor_podizvodjacs,id',
            'plan_ugovaranja_id' => 'nullable|integer|exists:plan_ugovaranjas,id',
            'items' => 'nullable|array',
            'items.*.sifra' => 'nullable|string|max:128',
            'items.*.opis' => 'nullable|string|max:2000',
            'items.*.jedinica' => 'nullable|string|max:64',
            'items.*.kolicina' => 'nullable|numeric',
        ]);

        $ugovor = UgovorPodizvodjac::query()
            ->whereKey((int) $data['ugovor_podizvodjac_id'])
            ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
            ->firstOrFail();

        $draft = $drafts->get('gantt_ugovor', (int) $ugovor->id);
        $rawItems = is_array($data['items'] ?? null) && $data['items'] !== []
            ? $data['items']
            : (is_array($draft['items'] ?? null) ? $draft['items'] : []);

        $opisNorm = app(\App\Services\DocumentAi\BoqOpisNormalizer::class);
        $rows = [];
        foreach ($rawItems as $row) {
            $kol = isset($row['kolicina']) && $row['kolicina'] !== '' && $row['kolicina'] !== null
                ? (float) $row['kolicina']
                : null;
            if ($kol === null) {
                continue;
            }
            $opis = $opisNorm->clean(isset($row['opis']) ? (string) $row['opis'] : null);
            $sifra = trim((string) ($row['sifra'] ?? ''));
            if (($opis === null || $opis === '') && $sifra === '') {
                continue;
            }
            $rows[] = [
                'sifra' => $sifra !== '' ? $sifra : null,
                'opis' => $opis,
                'jedinica' => isset($row['jedinica']) ? trim((string) $row['jedinica']) ?: null : null,
                'kolicina' => $kol,
            ];
        }

        if ($rows === []) {
            return response()->json([
                'ok' => false,
                'reason' => 'empty',
                'message' => 'Nema stavki sa količinom za potvrdu.',
            ], 422, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }

        $planId = $data['plan_ugovaranja_id'] ?? $draft['plan_ugovaranja_id'] ?? $ugovor->plan_ugovaranja_id;
        $plan = null;
        if ($planId) {
            $plan = PlanUgovaranja::query()
                ->whereKey((int) $planId)
                ->where('project_id', $project->id)
                ->first();
        }

        $stamped = $this->stampGkKategorijeFromListaPonuda($project, $plan, $rows);
        $rows = $stamped['rows'];
        $hasKat = Schema::hasColumn('ugovor_gk_kolicinas', 'grupa_radova_id');
        $linkedKat = 0;
        $saved = [];

        DB::transaction(function () use ($project, $ugovor, $planId, $rows, $hasKat, &$saved, &$linkedKat) {
            $existing = UgovorGkKolicina::query()
                ->where('project_id', $project->id)
                ->where('ugovor_podizvodjac_id', $ugovor->id)
                ->where('izvor', 'odobrena_ponuda')
                ->orderBy('id')
                ->get();
            $byKey = [];
            foreach ($existing as $row) {
                $key = $this->gkPredmerRowKey($row->sifra, $row->opis);
                $byKey[$key] ??= [];
                $byKey[$key][] = $row;
            }

            $keepIds = [];
            foreach ($rows as $row) {
                $payload = [
                    'project_id' => $project->id,
                    'plan_ugovaranja_id' => $planId,
                    'ugovor_podizvodjac_id' => $ugovor->id,
                    'sifra' => $row['sifra'] ?? null,
                    'opis' => $row['opis'] ?? null,
                    'jedinica' => $row['jedinica'] ?? null,
                    'kolicina' => $row['kolicina'],
                    'izvor' => 'odobrena_ponuda',
                    'napomena' => 'pdf_boq',
                ];
                if (Schema::hasColumn('ugovor_gk_kolicinas', 'mesec')) {
                    $payload['mesec'] = null;
                }
                if ($hasKat) {
                    $hasIds = ! empty($row['grupa_radova_id']) || ! empty($row['vrsta_radova_id'])
                        || ! empty($row['pozicija_radova_id']) || ! empty($row['podpozicija_radova_id']);
                    $payload['grupa_radova_id'] = $row['grupa_radova_id'] ?? null;
                    $payload['vrsta_radova_id'] = $row['vrsta_radova_id'] ?? null;
                    $payload['pozicija_radova_id'] = $row['pozicija_radova_id'] ?? null;
                    $payload['podpozicija_radova_id'] = $row['podpozicija_radova_id'] ?? null;
                    $payload['kat_label'] = $row['kat_label'] ?? null;
                    $payload['kat_score'] = isset($row['kat_score']) ? (int) $row['kat_score'] : null;
                    if ($hasIds) {
                        $linkedKat++;
                    }
                }

                $key = $this->gkPredmerRowKey($payload['sifra'], $payload['opis']);
                $match = ($byKey[$key] ?? []) !== [] ? array_shift($byKey[$key]) : null;
                if ($match) {
                    $match->fill($payload);
                    $match->save();
                    $saved[] = $match;
                    $keepIds[] = (int) $match->id;
                } else {
                    $created = UgovorGkKolicina::create($payload);
                    $saved[] = $created;
                    $keepIds[] = (int) $created->id;
                }
            }

            $obsolete = UgovorGkKolicina::query()
                ->where('project_id', $project->id)
                ->where('ugovor_podizvodjac_id', $ugovor->id)
                ->where('izvor', 'odobrena_ponuda');
            if ($keepIds !== []) {
                $obsolete->whereNotIn('id', $keepIds);
            }
            $obsolete->delete();
        });

        $drafts->put('gantt_ugovor', (int) $ugovor->id, array_merge($draft ?? [], [
            'status' => 'confirmed',
            'confirmed_at' => now()->toIso8601String(),
            'items' => $rows,
        ]));

        $all = UgovorGkKolicina::query()
            ->where('project_id', $project->id)
            ->where('ugovor_podizvodjac_id', $ugovor->id)
            ->orderBy('id')
            ->get();

        return response()->json([
            'ok' => true,
            'imported' => count($saved),
            'kategorije_povezano' => $linkedKat,
            'method' => 'pdf_boq',
            'message' => 'Potvrđeno '.count($saved).' stavki iz PDF tabele pozicija.',
            'rows' => $this->serializeGkKolicinaRows($all),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function utf8ForJson(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = (string) @mb_convert_encoding($value, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252, ISO-8859-2');
        }
        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $value);

        return is_string($clean) ? $clean : '';
    }

    /**
     * Kategorije predmera: prvo sa dinamike (ako su Excel pozicije već učitane),
     * inače sa stavke plana / odobrene liste ponuda (grupa → vrsta → pozicija).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{rows: list<array<string, mixed>>, from_dinamika: int, from_lista: int}
     */
    private function stampGkKategorijeFromListaPonuda(Project $project, ?PlanUgovaranja $plan, array $rows): array
    {
        if ($plan) {
            $plan->loadMissing([
                'grupaRadova',
                'vrstaRadova',
                'pozicijaRadova',
                'podpozicijaRadova',
                'odobrenaListaPonuda.grupaRadova',
                'odobrenaListaPonuda.vrstaRadova',
                'odobrenaListaPonuda.pozicijaRadova',
            ]);
        }

        $lista = $plan?->odobrenaListaPonuda;
        $inherit = $this->inheritKatFromListaAndPlan($plan, $lista instanceof ListaPonuda ? $lista : null);
        $fromDraft = $lista instanceof ListaPonuda
            ? app(OdobrenaPonudaPredmerKatService::class)->kategorijeByPredmerKey($lista)
            : [];
        $dinByKey = $this->dinamikaKatByPredmerKey($project, $plan);

        $fromPredmer = 0;
        $fromDinamika = 0;
        $fromLista = 0;
        foreach ($rows as $i => $row) {
            $key = $this->gkPredmerRowKey($row['sifra'] ?? null, $row['opis'] ?? null);
            $pozKey = mb_strtolower(trim((string) ($row['pozicija_predmera'] ?? $row['redni_broj'] ?? '')));
            $draftKat = $fromDraft[$key]
                ?? ($pozKey !== '' ? ($fromDraft['p:'.$pozKey] ?? $fromDraft['s:'.$pozKey] ?? null) : null);
            if ($draftKat && ($draftKat['pozicija_radova_id'] || $draftKat['vrsta_radova_id'] || $draftKat['grupa_radova_id'])) {
                $rows[$i] = array_merge($row, $draftKat, [
                    'kat_label' => $this->katLabelFromIds(
                        $draftKat['grupa_radova_id'] ?? null,
                        $draftKat['vrsta_radova_id'] ?? null,
                        $draftKat['pozicija_radova_id'] ?? null,
                        $draftKat['podpozicija_radova_id'] ?? null
                    ),
                    'kat_score' => 100,
                ]);
                $fromPredmer++;
                continue;
            }
            $din = $dinByKey[$key] ?? null;
            if ($din && ($din['grupa_radova_id'] || $din['vrsta_radova_id'] || $din['pozicija_radova_id'])) {
                $rows[$i] = array_merge($row, $din, ['kat_score' => 100]);
                $fromDinamika++;
                continue;
            }

            $rows[$i] = array_merge($row, $inherit);
            if ($inherit['grupa_radova_id'] || $inherit['vrsta_radova_id'] || $inherit['pozicija_radova_id']) {
                $fromLista++;
            }
        }

        return [
            'rows' => $rows,
            'from_dinamika' => $fromPredmer + $fromDinamika,
            'from_lista' => $fromLista,
        ];
    }

    /**
     * @return array{
     *   grupa_radova_id: ?int,
     *   vrsta_radova_id: ?int,
     *   pozicija_radova_id: ?int,
     *   podpozicija_radova_id: ?int,
     *   kat_label: ?string,
     *   kat_score: ?int
     * }
     */
    private function inheritKatFromListaAndPlan(?PlanUgovaranja $plan, ?ListaPonuda $lista): array
    {
        $g = $plan?->grupa_radova_id ?: $lista?->grupa_radova_id;
        $v = $plan?->vrsta_radova_id;
        $p = $plan?->pozicija_radova_id;
        $pp = $plan?->podpozicija_radova_id;

        if (! $v && $lista) {
            $vrste = $lista->vrstaRadova ?? collect();
            if ($vrste->count() === 1) {
                $v = (int) $vrste->first()->id;
            }
        }
        if (! $p && $lista) {
            $poz = $lista->pozicijaRadova ?? collect();
            if ($poz->count() === 1) {
                $p = (int) $poz->first()->id;
            }
        }

        $g = $g ? (int) $g : null;
        $v = $v ? (int) $v : null;
        $p = $p ? (int) $p : null;
        $pp = $pp ? (int) $pp : null;

        return [
            'grupa_radova_id' => $g,
            'vrsta_radova_id' => $v,
            'pozicija_radova_id' => $p,
            'podpozicija_radova_id' => $pp,
            'kat_label' => $this->katLabelFromIds($g, $v, $p, $pp),
            'kat_score' => ($g || $v || $p) ? 100 : null,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function dinamikaKatByPredmerKey(Project $project, ?PlanUgovaranja $plan): array
    {
        if (! $plan || ! Schema::hasTable('dinamika_izvodjenjas')) {
            return [];
        }

        $query = DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->where('plan_ugovaranja_id', $plan->id);
        $latest = DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->max('verzija_br');
        if ($latest) {
            $query->where('verzija_br', $latest);
        }

        $map = [];
        foreach ($query->get() as $din) {
            $sifra = trim((string) ($din->pozicija_predmera ?: $din->sifra ?: ''));
            $key = $this->gkPredmerRowKey($sifra !== '' ? $sifra : null, $din->opis_radova);
            $ids = [
                'grupa_radova_id' => $din->grupa_radova_id ? (int) $din->grupa_radova_id : null,
                'vrsta_radova_id' => $din->vrsta_radova_id ? (int) $din->vrsta_radova_id : null,
                'pozicija_radova_id' => $din->pozicija_radova_id ? (int) $din->pozicija_radova_id : null,
                'podpozicija_radova_id' => $din->podpozicija_radova_id ? (int) $din->podpozicija_radova_id : null,
            ];
            if (! ($ids['grupa_radova_id'] || $ids['vrsta_radova_id'] || $ids['pozicija_radova_id'])) {
                continue;
            }
            $ids['kat_label'] = $this->katLabelFromIds(
                $ids['grupa_radova_id'],
                $ids['vrsta_radova_id'],
                $ids['pozicija_radova_id'],
                $ids['podpozicija_radova_id']
            );
            $map[$key] = $ids;
        }

        return $map;
    }

    private function katLabelFromIds(?int $grupaId, ?int $vrstaId, ?int $pozId, ?int $podId): ?string
    {
        $parts = [];
        if ($grupaId) {
            $g = GrupaRadova::query()->find($grupaId, ['sifra', 'naziv']);
            if ($g) {
                $parts[] = trim(($g->sifra ? $g->sifra.' ' : '').$g->naziv);
            }
        }
        if ($vrstaId) {
            $v = VrstaRadova::query()->find($vrstaId, ['sifra', 'naziv']);
            if ($v) {
                $parts[] = trim(($v->sifra ? $v->sifra.' ' : '').$v->naziv);
            }
        }
        if ($pozId) {
            $p = PozicijaRadova::query()->find($pozId, ['sifra', 'naziv']);
            if ($p) {
                $parts[] = trim(($p->sifra ? $p->sifra.' ' : '').$p->naziv);
            }
        }
        if ($podId) {
            $pp = PodpozicijaRadova::query()->find($podId, ['sifra', 'naziv']);
            if ($pp) {
                $parts[] = trim(($pp->sifra ? $pp->sifra.' ' : '').$pp->naziv);
            }
        }

        return $parts !== [] ? implode(' › ', $parts) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildGanttInvestitorNaplataContext(
        ?UgovorInvestitor $ugovor,
        float $naplRsd,
        float $naplEur,
    ): array {
        if (! $ugovor) {
            return ['has_ugovor' => false];
        }

        $anexi = $ugovor->relationLoaded('anexi') ? $ugovor->anexi : $ugovor->anexi()->get();
        $base = round((float) ($ugovor->vrednost_ugovora ?? 0), 2);
        $anexiSum = round((float) $anexi->sum('vrednost_ugovora'), 2);
        $ukupno = app(IzlaznaSituacijaObracunService::class)->ugovorenaVrednost($ugovor);
        $valuta = $ugovor->valutaKod();
        $isEur = $valuta === 'EUR';
        $eurRate = (float) env('DB_FIN_GANTT_EUR_TO_RSD_RATE', 117.5);
        if ($eurRate <= 0) {
            $eurRate = 117.5;
        }

        // PSIT priliv može biti u RSD i/ili EUR — sve pretvori u valutu ugovora.
        $naplacenoPrimarno = $isEur
            ? round($naplEur + ($naplRsd / $eurRate), 2)
            : round($naplRsd + ($naplEur * $eurRate), 2);
        $preostalo = max(0, round($ukupno - $naplacenoPrimarno, 2));
        $naplacenoPct = $ukupno > 0
            ? round(min(100, ($naplacenoPrimarno / $ukupno) * 100), 1)
            : ($naplacenoPrimarno > 0 ? 100.0 : 0.0);

        return [
            'has_ugovor' => true,
            'valuta' => $valuta,
            'ugovor_base' => $base,
            'aneksi_sum' => $anexiSum,
            'aneksi_count' => $anexi->count(),
            'aneksi' => $anexi->map(function ($anex) {
                return [
                    'id' => (int) $anex->id,
                    'vrednost' => round((float) ($anex->vrednost_ugovora ?? 0), 2),
                    'predmet' => trim((string) ($anex->predmet_ugovora ?? '')) ?: null,
                    'pocetak' => $anex->pocetak?->format('d.m.Y'),
                ];
            })->values()->all(),
            'ukupno_ugovoreno' => $ukupno,
            'naplaceno_rsd' => round($naplRsd, 2),
            'naplaceno_eur' => round($naplEur, 2),
            'naplaceno_primarno' => $naplacenoPrimarno,
            'preostalo_za_naplatu' => $preostalo,
            'naplaceno_pct' => $naplacenoPct,
            'is_eur_contract' => $isEur,
            'eur_rate' => $eurRate,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, array{valuta: string, total: float}>  $puByCurrency
     * @param  array<string, mixed>  $investitorNaplata
     * @return array<string, mixed>
     */
    private function buildGanttFinanceChartData(
        float $naplRsd,
        float $naplEur,
        float $isplRsd,
        array $isplTotalsByGroup,
        float $nabavkeRsd,
        $puByCurrency,
        float $neugovorenePct,
        int $ugovoreneStavke,
        int $neugovoreneStavke,
        int $ukupnoStavki,
        array $investitorNaplata,
    ): array {
        $eurRate = (float) env('DB_FIN_GANTT_EUR_TO_RSD_RATE', 117.5);
        $isplGroupDefs = GanttCashflowPsitService::isplKontoGroupDefinitions();
        $isplKontaLabel = GanttCashflowPsitService::isplKontaLabel();

        $cashflowLabels = [
            'Priliv — Napl. investitor PSIT (RSD)',
            'Priliv — Napl. investitor PSIT (EUR)',
        ];
        $cashflowValues = [
            round($naplRsd, 2),
            round($naplEur, 2),
        ];
        $cashflowTypes = ['priliv', 'priliv'];
        $cashflowColors = ['#198754', '#20c997'];
        $odlivColors = ['#fd7e14', '#ffc107', '#e67e22', '#d35400', '#c0392b', '#dc3545'];
        $colorIdx = 0;
        foreach ($isplGroupDefs as $groupKey => $groupDef) {
            $cashflowLabels[] = 'Odliv — ' . ($groupDef['label'] ?? $groupKey) . ' ' . $groupKey . ' (RSD)';
            $cashflowValues[] = round((float) ($isplTotalsByGroup[$groupKey] ?? 0), 2);
            $cashflowTypes[] = 'odliv';
            $cashflowColors[] = $odlivColors[$colorIdx % count($odlivColors)];
            $colorIdx++;
        }
        $cashflowLabels[] = 'Odliv — Nabavke gradilište (RSD)';
        $cashflowValues[] = round($nabavkeRsd, 2);
        $cashflowTypes[] = 'odliv';
        $cashflowColors[] = '#dc3545';

        $puRsd = 0.0;
        $puEur = 0.0;
        foreach ($puByCurrency as $row) {
            $valuta = strtoupper(trim((string) ($row['valuta'] ?? 'RSD')));
            $total = (float) ($row['total'] ?? 0);
            if (in_array($valuta, ['EUR', 'EURO', 'EVRO', '€'], true)) {
                $puEur += $total;
            } else {
                $puRsd += $total;
            }
        }

        $preostaloIsplRsd = max(0, round($puRsd - $isplRsd, 2));
        $isplPctRsd = $puRsd > 0
            ? round(min(100, ($isplRsd / $puRsd) * 100), 1)
            : ($isplRsd > 0 ? 100.0 : 0.0);

        $prilivRsdEquiv = round($naplRsd + ($naplEur * $eurRate), 2);
        $odlivRsd = round($isplRsd + $nabavkeRsd, 2);
        $netoRsd = round($prilivRsdEquiv - $odlivRsd, 2);
        $ugovorenePct = $ukupnoStavki > 0 ? round(100 - $neugovorenePct, 1) : 0.0;

        $invValuta = (string) ($investitorNaplata['valuta'] ?? 'RSD');
        $invUkupno = (float) ($investitorNaplata['ukupno_ugovoreno'] ?? 0);
        $invNaplaceno = (float) ($investitorNaplata['naplaceno_primarno'] ?? 0);
        $invPreostalo = (float) ($investitorNaplata['preostalo_za_naplatu'] ?? 0);

        return [
            'eur_rate' => $eurRate,
            'investitor' => [
                'labels' => ['Naplaćeno (PSIT)', 'Preostalo za naplatu'],
                'values' => [round($invNaplaceno, 2), round($invPreostalo, 2)],
                'colors' => ['#198754', '#f8d7da'],
                'bar_labels' => [
                    'Ugovoreno (ugovor + aneksi)',
                    'Naplaćeno (PSIT)',
                    'Preostalo za naplatu',
                ],
                'bar_values' => [
                    round($invUkupno, 2),
                    round($invNaplaceno, 2),
                    round($invPreostalo, 2),
                ],
                'bar_colors' => ['#0d6efd', '#198754', '#dc3545'],
                'valuta' => $invValuta,
                'ugovor_base' => (float) ($investitorNaplata['ugovor_base'] ?? 0),
                'aneksi_sum' => (float) ($investitorNaplata['aneksi_sum'] ?? 0),
                'ukupno_ugovoreno' => round($invUkupno, 2),
                'naplaceno_pct' => (float) ($investitorNaplata['naplaceno_pct'] ?? 0),
                'has_ugovor' => (bool) ($investitorNaplata['has_ugovor'] ?? false),
            ],
            'cashflow' => [
                'labels' => $cashflowLabels,
                'values' => $cashflowValues,
                'types' => $cashflowTypes,
                'colors' => $cashflowColors,
            ],
            'subcontractor' => [
                'labels' => ['Isplaćeno (RSD)', 'Preostalo za isplatu (RSD)'],
                'values' => [round($isplRsd, 2), $preostaloIsplRsd],
                'colors' => ['#0d6efd', '#e9ecef'],
                'ugovoreno_rsd' => round($puRsd, 2),
                'ugovoreno_eur' => round($puEur, 2),
                'ispl_pct' => $isplPctRsd,
            ],
            'dinamika' => [
                'labels' => ['Ugovoreno u dinamici', 'Neugovoreno'],
                'values' => [$ugovoreneStavke, $neugovoreneStavke],
                'colors' => ['#198754', '#dc3545'],
                'ugovorene_pct' => $ugovorenePct,
                'neugovorene_pct' => $neugovorenePct,
                'ukupno' => $ukupnoStavki,
            ],
            'summary' => [
                'priliv_rsd_equiv' => $prilivRsdEquiv,
                'odliv_rsd' => $odlivRsd,
                'neto_rsd' => $netoRsd,
                'preostalo_ispl_rsd' => $preostaloIsplRsd,
                'ispl_pct_rsd' => $isplPctRsd,
                'preostalo_naplata' => round($invPreostalo, 2),
                'preostalo_naplata_valuta' => $invValuta,
                'ugovoreno_investitor' => round($invUkupno, 2),
                'ugovoreno_investitor_valuta' => $invValuta,
                'ispl_konta_label' => $isplKontaLabel,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildGanttSaldoByUgovorId(Project $project): array
    {
        $ugovori = UgovorPodizvodjac::query()
            ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
            ->get();

        if ($ugovori->isEmpty()) {
            return [];
        }

        $situacije = SituacijaUlazna::query()
            ->where('project_id', $project->id)
            ->whereNotNull('ugovor_podizvodjac_id')
            ->get()
            ->groupBy('ugovor_podizvodjac_id');

        $hasAnexCol = Schema::hasColumn('situacija_ulazna', 'anex_ugovor_podizvodjac_id');
        $map = [];

        foreach ($ugovori as $ugovor) {
            $group = $situacije->get($ugovor->id, collect());
            if ($hasAnexCol) {
                $group = $group->filter(fn (SituacijaUlazna $s) => empty($s->anex_ugovor_podizvodjac_id));
            }
            $map[$ugovor->id] = UlaznaFakturaUgovorSaldo::izracunaj($ugovor, collect($group));
        }

        return $map;
    }

    /**
     * Lista + sažetak ulaznih situacija po ugovoru podizvođača (za Gantt modal).
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildGanttSituacijeByUgovorId(Project $project): array
    {
        $ugovori = UgovorPodizvodjac::query()
            ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
            ->get()
            ->keyBy('id');

        if ($ugovori->isEmpty()) {
            return [];
        }

        $situacije = SituacijaUlazna::query()
            ->where('project_id', $project->id)
            ->whereIn('ugovor_podizvodjac_id', $ugovori->keys()->all())
            ->orderByDesc('datum_izdavanja')
            ->orderByDesc('datum')
            ->orderByDesc('id')
            ->get();

        $hasAnexCol = Schema::hasColumn('situacija_ulazna', 'anex_ugovor_podizvodjac_id');
        $grouped = $situacije
            ->when($hasAnexCol, fn ($c) => $c->filter(fn (SituacijaUlazna $s) => empty($s->anex_ugovor_podizvodjac_id)))
            ->groupBy('ugovor_podizvodjac_id');

        $map = [];
        foreach ($ugovori as $ugovorId => $ugovor) {
            $group = $grouped->get($ugovorId, collect());
            $valuta = $ugovor->valuta ?: 'RSD';
            $stavke = $group->map(function (SituacijaUlazna $s) use ($valuta, $project) {
                $placeno = ! empty($s->datum_naplate);
                $vrednost = (float) ($s->vrednost ?? 0);
                $datum = $s->datum_izdavanja ?? $s->datum;

                return [
                    'id' => $s->id,
                    'tip' => (string) ($s->tip ?? ''),
                    'naziv' => (string) ($s->naziv ?? ''),
                    'bar' => trim((string) ($s->bar ?? '')),
                    'datum' => $datum ? $datum->format('d.m.Y') : null,
                    'datum_naplate' => $s->datum_naplate ? $s->datum_naplate->format('d.m.Y') : null,
                    'vrednost' => $vrednost,
                    'vrednost_fmt' => SrAmountFormat::format($vrednost),
                    'valuta' => $s->valuta ?: $valuta,
                    'placeno' => $placeno,
                    'url' => route('lista-faktura-ulazna', $project) . '?situacija_id=' . $s->id,
                ];
            })->values()->all();

            $sumaSve = round((float) collect($stavke)->sum('vrednost'), 2);
            $sumaPlaceno = round((float) collect($stavke)->where('placeno', true)->sum('vrednost'), 2);
            $brojPlacenih = (int) collect($stavke)->where('placeno', true)->count();

            $map[(int) $ugovorId] = [
                'ugovor_id' => (int) $ugovorId,
                'valuta' => $valuta,
                'broj' => count($stavke),
                'broj_placenih' => $brojPlacenih,
                'suma_sve' => $sumaSve,
                'suma_placeno' => $sumaPlaceno,
                'suma_sve_fmt' => SrAmountFormat::format($sumaSve),
                'suma_placeno_fmt' => SrAmountFormat::format($sumaPlaceno),
                'stavke' => $stavke,
            ];
        }

        return $map;
    }

    /**
     * Koliko od ugovorene sume podizvođaču još ostaje da naplati, u procentima.
     * Prvo izdate situacije, a ako ih nema — već isplaćeno (PSIT).
     *
     * @param  array<int, array<string, mixed>>  $situacijeByUgovor
     * @param  list<array<string, mixed>>  $isplDetailRows
     * @return array<int, float>
     */
    private function buildGanttOstaloNaplataPctByUgovorId(Project $project, array $situacijeByUgovor, array $isplDetailRows): array
    {
        $ugovori = UgovorPodizvodjac::query()
            ->with('partner:id,naziv')
            ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
            ->get();

        $eurRate = (float) env('DB_FIN_GANTT_EUR_TO_RSD_RATE', 117.5);
        if ($eurRate <= 0) {
            $eurRate = 117.5;
        }

        $norm = static function (string $s): string {
            return str_replace('.', '', mb_strtolower(trim($s)));
        };

        $map = [];
        foreach ($ugovori as $ugovor) {
            $ugovorIznos = (float) ($ugovor->vrednost ?? 0);
            if ($ugovorIznos <= 0) {
                continue;
            }

            $sit = $situacijeByUgovor[(int) $ugovor->id] ?? null;
            $fakturisano = (float) ($sit['suma_sve'] ?? 0);

            $consumed = $fakturisano;
            if ($consumed <= 0) {
                $aliases = array_values(array_unique(array_filter([
                    $norm((string) ($ugovor->partner?->naziv ?? '')),
                ])));
                $paidRsd = 0.0;
                foreach ($isplDetailRows as $row) {
                    $partner = $norm((string) ($row['partner'] ?? ''));
                    if ($partner === '' || $aliases === []) {
                        continue;
                    }
                    foreach ($aliases as $alias) {
                        if ($alias !== '' && ($partner === $alias || str_contains($partner, $alias) || str_contains($alias, $partner))) {
                            $paidRsd += (float) ($row['iznos_rsd'] ?? 0);
                            break;
                        }
                    }
                }
                if ($paidRsd > 0) {
                    $valuta = strtoupper(trim((string) ($ugovor->valuta ?? 'RSD')));
                    $isEur = in_array($valuta, ['EUR', '€', 'EVRO', 'EURO'], true);
                    $consumed = $isEur ? round($paidRsd / $eurRate, 2) : round($paidRsd, 2);
                }
            }

            $map[(int) $ugovor->id] = round(max(0, ($ugovorIznos - $consumed) / $ugovorIznos * 100), 1);
        }

        return $map;
    }

    /**
     * @return array<int, list<array<string, mixed>>>
     */
    private function buildGanttGkKolicinaByUgovorId(Project $project): array
    {
        if (! Schema::hasTable('ugovor_gk_kolicinas')) {
            return [];
        }

        $query = UgovorGkKolicina::query()->where('project_id', $project->id);
        if (Schema::hasColumn('ugovor_gk_kolicinas', 'mesec')) {
            $query->orderByRaw('mesec is null')->orderByDesc('mesec');
        }
        $rows = $query->orderBy('id')->get();

        $map = [];
        foreach ($this->serializeGkKolicinaRows($rows) as $item) {
            $uid = (int) ($item['ugovor_podizvodjac_id'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $map[$uid] ??= [];
            $map[$uid][] = $item;
        }

        return $map;
    }

    /**
     * Link i vrsta odobrene ponude po ugovoru (za Gantt popup, bez preuzimanja fajla).
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildGanttOdobrenaPonudaByUgovorId(Project $project): array
    {
        $ugovori = UgovorPodizvodjac::query()
            ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
            ->with([
                'odobrenaPonudaFile',
                'planUgovaranja.files',
                'planUgovaranja.odobrenaPonuda',
                'planUgovaranja.odobrenaListaPonuda.documents',
            ])
            ->get();

        if ($ugovori->isEmpty()) {
            return [];
        }

        $extractor = app(OdobrenaPonudaKolicinaExtractor::class);
        $map = [];
        foreach ($ugovori as $ugovor) {
            $map[(int) $ugovor->id] = $extractor->describeForUgovor($ugovor);
        }

        return $map;
    }

    /**
     * Zelena linija na Gantt-u: zatvorene pozicije predmera / ukupno (odobrena ponuda).
     */
    private function attachGanttKolicinaKontrola($planItems, Project $project): void
    {
        $positionsByPlan = [];
        $jedinicaByPlan = [];
        $opisByPlan = [];
        $realByGk = [];

        if (Schema::hasTable('ugovor_gk_kolicinas')) {
            $hasZatvorena = Schema::hasColumn('ugovor_gk_kolicinas', 'zatvorena');
            $cols = ['id', 'plan_ugovaranja_id', 'kolicina', 'izvor', 'jedinica', 'opis', 'napomena', 'sifra'];
            if ($hasZatvorena) {
                $cols[] = 'zatvorena';
            }
            $gkRows = UgovorGkKolicina::query()
                ->where('project_id', $project->id)
                ->get($cols);
            $gkIds = $gkRows->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();
            if ($gkIds !== [] && Schema::hasTable('ugovor_gk_kolicina_realizacijas')) {
                $sums = UgovorGkKolicinaRealizacija::query()
                    ->whereIn('ugovor_gk_kolicina_id', $gkIds)
                    ->groupBy('ugovor_gk_kolicina_id')
                    ->selectRaw('ugovor_gk_kolicina_id as gid, SUM(kolicina) as qty')
                    ->get();
                foreach ($sums as $sumRow) {
                    $realByGk[(int) $sumRow->gid] = (float) $sumRow->qty;
                }
            }
            foreach ($gkRows as $row) {
                $pid = (int) ($row->plan_ugovaranja_id ?? 0);
                if ($pid <= 0) {
                    continue;
                }
                $izvor = strtolower(trim((string) ($row->izvor ?? 'rucno')));
                if (! in_array($izvor, ['odobrena_ponuda', OfferComparisonKooperantStavke::IZVOR], true)) {
                    continue;
                }
                $positionsByPlan[$pid][] = [
                    'odobreno' => (float) $row->kolicina,
                    'realizovano' => (float) ($realByGk[(int) $row->id] ?? 0),
                    'zatvorena' => $hasZatvorena && (bool) $row->zatvorena,
                    'sifra' => $row->sifra,
                    'opis' => $row->opis,
                    'napomena' => $row->napomena,
                    'izvor' => $izvor,
                ];
                if (empty($jedinicaByPlan[$pid]) && filled($row->jedinica)) {
                    $jedinicaByPlan[$pid] = trim((string) $row->jedinica);
                }
                $bit = trim((string) ($row->opis ?: $row->napomena ?: ''));
                if ($bit !== '') {
                    $opisByPlan[$pid][] = $bit;
                }
            }
        }

        foreach ($planItems as $item) {
            $pid = (int) $item->id;
            $positions = $positionsByPlan[$pid] ?? [];
            $jedinica = $jedinicaByPlan[$pid] ?? null;
            $opisParts = array_values(array_unique($opisByPlan[$pid] ?? []));
            $sources = array_values(array_unique(array_filter(array_column($positions, 'izvor'))));
            $izvor = $positions === []
                ? null
                : (in_array('odobrena_ponuda', $sources, true) ? 'odobrena_ponuda' : ($sources[0] ?? null));
            $planQty = 0.0;
            $realQty = 0.0;
            $pozicijaUkupno = 0;
            $pozicijaZatvoreno = 0;
            $pozicijaLabel = null;
            $pct = null;
            $visakCount = 0;
            $visakNapomene = [];

            if ($positions !== []) {
                $summ = GkPredmerPozicijaProgress::summarize($positions);
                $pozicijaUkupno = $summ['total'];
                $pozicijaZatvoreno = $summ['closed'];
                $pozicijaLabel = $summ['label'];
                $pct = $summ['pct'];
                $visakCount = $summ['visak_count'];
                $visakNapomene = array_values(array_filter(array_map(
                    fn ($row) => $row['napomena'] ?? null,
                    $summ['visak_over_20']
                )));
                foreach ($positions as $p) {
                    $stored = trim((string) ($p['napomena'] ?? ''));
                    if ($stored === '' || ! str_contains($stored, 'Višak količine')) {
                        continue;
                    }
                    foreach (preg_split('/\R/u', $stored) ?: [] as $line) {
                        $line = trim((string) $line);
                        if ($line !== '' && str_contains($line, 'Višak količine') && ! in_array($line, $visakNapomene, true)) {
                            $visakNapomene[] = $line;
                        }
                    }
                }
                $planQty = (float) array_sum(array_column($positions, 'odobreno'));
                $realQty = (float) array_sum(array_column($positions, 'realizovano'));
            }

            if ($pozicijaUkupno <= 0 && $planQty <= 0) {
                $dins = collect($item->dinamike ?? []);
                $withQty = $dins->filter(fn ($d) => $d->kolicina !== null && (float) $d->kolicina > 0);
                if ($withQty->isNotEmpty()) {
                    $ver = (int) $withQty->max('verzija_br');
                    $ofVer = $withQty->where('verzija_br', $ver);
                    $planQty = (float) $ofVer->sum(fn ($d) => (float) $d->kolicina);
                    $jedinica = $jedinica ?: optional($ofVer->first(fn ($d) => filled($d->jedinica_mere)))->jedinica_mere;
                    $izvor = $ofVer->contains(fn ($d) => ! empty($d->predmer_prepare_draft_id))
                        ? 'predmer'
                        : 'dinamika';
                    foreach ($ofVer as $d) {
                        $bit = trim((string) ($d->opis_radova ?: $d->napomene ?: ''));
                        if ($bit !== '') {
                            $opisParts[] = $bit;
                        }
                    }
                }
            }

            if ($pozicijaUkupno <= 0 && $planQty <= 0 && $item->kolicina !== null && (float) $item->kolicina > 0) {
                $planQty = (float) $item->kolicina;
                $jedinica = $jedinica ?: $item->jedinica_mere;
                $izvor = 'plan';
                foreach ([$item->opis ?? null, $item->napomene ?? null] as $bit) {
                    $bit = trim((string) $bit);
                    if ($bit !== '') {
                        $opisParts[] = $bit;
                    }
                }
            }

            if ($pozicijaUkupno <= 0 && $planQty <= 0) {
                $item->gantt_kolicina_kontrola = null;
                continue;
            }

            if ($pct === null) {
                $pct = $planQty > 0 ? round($realQty / $planQty * 100, 1) : null;
            }

            $dinLista = collect($item->dinamike ?? [])
                ->first(fn ($d) => $d->odobrenaListaPonuda);
            $lista = $item->odobrenaListaPonuda
                ?? optional($item->odobrenaPonuda)->ponuda
                ?? optional($dinLista)->odobrenaListaPonuda;
            $odobrenaPartner = trim((string) (
                optional(optional($lista)->poslovniPartner)->naziv
                ?: optional($lista)->naziv_ponudjaca
                ?: optional($lista)->poslovni_partner_name
                ?: ''
            ));
            $odobrenaFajl = trim((string) (optional($item->odobrenaPonuda)->filename ?? ''));
            $odobrenaVrednost = $lista && $lista->vrednost_radova !== null ? (float) $lista->vrednost_radova : null;
            $odobrenaValuta = $lista ? trim((string) ($lista->valuta_placanja ?? '')) : '';

            $item->gantt_kolicina_kontrola = [
                'plan_qty' => $planQty,
                'plan_qty_fmt' => SrAmountFormat::format($planQty, 3),
                'gk_qty' => $realQty,
                'gk_qty_fmt' => SrAmountFormat::format($realQty, 3),
                'jedinica' => $jedinica ? trim((string) $jedinica) : '',
                'pct' => $pct,
                'izvor' => $izvor,
                'opis' => implode(' · ', array_unique(array_slice($opisParts, 0, 3))),
                'pozicija_ukupno' => $pozicijaUkupno,
                'pozicija_zatvoreno' => $pozicijaZatvoreno,
                'pozicija_label' => $pozicijaLabel,
                'visak_count' => $visakCount,
                'visak_napomene' => $visakNapomene,
                'odobrena_partner' => $odobrenaPartner !== '' ? $odobrenaPartner : null,
                'odobrena_fajl' => $odobrenaFajl !== '' ? $odobrenaFajl : null,
                'odobrena_vrednost' => $odobrenaVrednost,
                'odobrena_vrednost_fmt' => $odobrenaVrednost !== null
                    ? (SrAmountFormat::format($odobrenaVrednost, 2) . ($odobrenaValuta !== '' ? (' ' . $odobrenaValuta) : ''))
                    : null,
            ];
        }
    }

    /**
     * Analiza pokrivanja ugovora - uporedi ugovorene grupe sa dinamikom izvođenja
     */
    public function analizaPokrivanja(Project $project)
    {
        $ugovor = $project->ugovorInvestitora()->with(['grupeRadova', 'poslovniPartner'])->first();

        if (!$ugovor) {
            return redirect()->back()->with('error', 'Projekat nema ugovor sa investitorom.');
        }

        // Za ovu stranu: prikazujemo dinamiku iz prve verzije (v1), bez oslanjanja na ugovorene kategorije.
        $dinamikaV1 = \App\Models\DinamikaIzvodjenja::with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova'])
            ->where('project_id', (int) $project->id)
            ->where('verzija_br', 1)
            ->orderBy('grupa_radova_id')
            ->orderBy('vrsta_radova_id')
            ->orderBy('pozicija_radova_id')
            ->get();

        // Mapiranje: dinamika stavka -> plan stavka (da bismo znali šta je ugovoreno)
        $dinamikaToPlanId = [];
        $planMap = collect();
        $dinamikaContractStatus = []; // dinamika_id => 'ugovoreno' | 'na_planu' | 'nije'
        $dinamikaContractCounts = ['ugovoreno' => 0, 'na_planu' => 0, 'nije' => 0];
        $planBySifra = collect(); // sifra_ugovaranja => PlanUgovaranja

        // Fallback map (dinamika v1 -> plan) preko sifra_ugovaranja
        try {
            $sifre = $dinamikaV1
                ->pluck('sifra_ugovaranja')
                ->filter(fn ($v) => !empty(trim((string) $v)))
                ->map(fn ($v) => trim((string) $v))
                ->unique()
                ->values()
                ->all();
            if (!empty($sifre) && \Schema::hasColumn('plan_ugovaranjas', 'sifra_ugovaranja')) {
                $planBySifra = \App\Models\PlanUgovaranja::with(['poslednjiUgovorPodizvodjac'])
                    ->where('project_id', (int) $project->id)
                    ->whereIn('sifra_ugovaranja', $sifre)
                    ->get()
                    ->keyBy(function ($p) {
                        return trim((string) ($p->sifra_ugovaranja ?? ''));
                    });
            }
        } catch (\Throwable $e) {
            // ignore
        }
        try {
            $dinIds = $dinamikaV1->pluck('id')->filter()->map(fn ($v) => (int) $v)->all();

            // Prefer pivot (dinamika_plan_links) ako postoji, jer podržava više veza po tipu.
            if (!empty($dinIds) && \Schema::hasTable('dinamika_plan_links')) {
                $links = \DB::table('dinamika_plan_links')
                    ->where('project_id', (int) $project->id)
                    ->whereIn('dinamika_id', $dinIds)
                    ->get(['dinamika_id', 'plan_id', 'tip_angazovanja', 'created_at']);

                // uzmi "prvu" vezu za prikaz (rad/radimaterijal/empty imaju prioritet)
                foreach ($links as $lnk) {
                    $did = (int) ($lnk->dinamika_id ?? 0);
                    $pid = (int) ($lnk->plan_id ?? 0);
                    if ($did <= 0 || $pid <= 0) continue;
                    if (!isset($dinamikaToPlanId[$did])) {
                        $dinamikaToPlanId[$did] = $pid;
                    }
                }
            }

            // Fallback: legacy FK na dinamici
            foreach ($dinamikaV1 as $d) {
                $did = (int) ($d->id ?? 0);
                if ($did <= 0) continue;
                if (!isset($dinamikaToPlanId[$did]) && !empty($d->plan_ugovaranja_id)) {
                    $dinamikaToPlanId[$did] = (int) $d->plan_ugovaranja_id;
                }
            }

            $planIds = array_values(array_unique(array_filter(array_map('intval', array_values($dinamikaToPlanId)))));
            if (!empty($planIds)) {
                $planMap = \App\Models\PlanUgovaranja::with(['poslednjiUgovorPodizvodjac'])
                    ->where('project_id', (int) $project->id)
                    ->whereIn('id', $planIds)
                    ->get()
                    ->keyBy('id');
            }
        } catch (\Throwable $e) {
            // keep page stable even if pivot missing
        }

        // izračunaj status po dinamici (ugovoreno / na planu / nije)
        foreach ($dinamikaV1 as $d) {
            $did = (int) ($d->id ?? 0);
            if ($did <= 0) continue;

            $pid = !empty($dinamikaToPlanId[$did] ?? null) ? (int) $dinamikaToPlanId[$did] : null;
            $plan = null;
            if ($pid && $planMap) {
                $plan = $planMap[$pid] ?? null;
            }
            // fallback: match by sifra_ugovaranja
            if (!$plan) {
                $s = trim((string) ($d->sifra_ugovaranja ?? ''));
                if ($s !== '' && $planBySifra) {
                    $plan = $planBySifra[$s] ?? null;
                }
            }

            $ug = $plan?->poslednjiUgovorPodizvodjac;

            $status = 'nije';
            if ($plan) {
                $st = strtolower(trim((string) ($plan->status ?? '')));
                $hasUgovor = (bool) ($ug && ((!empty($ug->google_file_id)) || ((float) ($ug->vrednost ?? 0) > 0)));
                if ($st === 'ugovoreno' || $hasUgovor) {
                    $status = 'ugovoreno';
                } else {
                    $status = 'na_planu';
                }
            }

            $dinamikaContractStatus[$did] = $status;
            if (isset($dinamikaContractCounts[$status])) {
                $dinamikaContractCounts[$status] += 1;
            }
        }

        // Lista promena po verzijama (v2..vN): koristimo is_changed + copied_from_id kada postoji.
        $maxVerzija = (int) (\App\Models\DinamikaIzvodjenja::where('project_id', (int) $project->id)->max('verzija_br') ?? 1);
        $promenePoVerziji = [];

        $hasIsChanged = false;
        $hasCopiedFrom = false;
        try {
            $hasIsChanged = \Schema::hasColumn('dinamika_izvodjenjas', 'is_changed');
            $hasCopiedFrom = \Schema::hasColumn('dinamika_izvodjenjas', 'copied_from_id');
        } catch (\Throwable $e) {
            // ignore
        }

        $formatDate = function ($d) {
            if (empty($d)) return '-';
            try { return \Carbon\Carbon::parse($d)->format('d.m.Y'); } catch (\Throwable $e) { return (string) $d; }
        };

        for ($v = 2; $v <= $maxVerzija; $v++) {
            $q = \App\Models\DinamikaIzvodjenja::with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova'])
                ->where('project_id', (int) $project->id)
                ->where('verzija_br', $v);

            if ($hasIsChanged) {
                $q->where('is_changed', true);
            }

            $changed = $q->get();
            if ($changed->isEmpty()) continue;

            $rows = [];
            foreach ($changed as $cur) {
                $prev = null;
                if ($hasCopiedFrom && !empty($cur->copied_from_id)) {
                    $prev = \App\Models\DinamikaIzvodjenja::where('project_id', (int) $project->id)
                        ->where('id', (int) $cur->copied_from_id)
                        ->first();
                }

                $diffs = [];
                if ($prev) {
                    if ((string)($cur->pocetak_ir ?? '') !== (string)($prev->pocetak_ir ?? '')) {
                        $diffs[] = 'Planirani početak: ' . $formatDate($prev->pocetak_ir) . ' → ' . $formatDate($cur->pocetak_ir);
                    }
                    if ((string)($cur->kraj_ir ?? '') !== (string)($prev->kraj_ir ?? '')) {
                        $diffs[] = 'Planirani kraj: ' . $formatDate($prev->kraj_ir) . ' → ' . $formatDate($cur->kraj_ir);
                    }
                    if ((string)($cur->potpisivanje_ugovora ?? '') !== (string)($prev->potpisivanje_ugovora ?? '')) {
                        $diffs[] = 'Datum ugovaranja: ' . $formatDate($prev->potpisivanje_ugovora) . ' → ' . $formatDate($cur->potpisivanje_ugovora);
                    }
                    if ((string)($cur->realni_pocetak ?? '') !== (string)($prev->realni_pocetak ?? '')) {
                        $diffs[] = 'Realni početak: ' . $formatDate($prev->realni_pocetak) . ' → ' . $formatDate($cur->realni_pocetak);
                    }
                    if ((string)($cur->realni_kraj ?? '') !== (string)($prev->realni_kraj ?? '')) {
                        $diffs[] = 'Realni kraj: ' . $formatDate($prev->realni_kraj) . ' → ' . $formatDate($cur->realni_kraj);
                    }
                    if ((string)($cur->status_aktivnosti ?? '') !== (string)($prev->status_aktivnosti ?? '')) {
                        $diffs[] = 'Status: ' . (($prev->status_aktivnosti ?? '-') ?: '-') . ' → ' . (($cur->status_aktivnosti ?? '-') ?: '-');
                    }
                    if ((string)($cur->napomene ?? '') !== (string)($prev->napomene ?? '')) {
                        $diffs[] = 'Napomena je menjana';
                    }
                    if ((string)($cur->planirana_vrednost_radova ?? '') !== (string)($prev->planirana_vrednost_radova ?? '')) {
                        $diffs[] = 'Planirana vrednost: ' . number_format((float)($prev->planirana_vrednost_radova ?? 0), 2, ',', '.') . ' → ' . number_format((float)($cur->planirana_vrednost_radova ?? 0), 2, ',', '.');
                    }
                }

                $rows[] = [
                    'current' => $cur,
                    'previous_id' => $prev?->id,
                    'diffs' => $diffs,
                ];
            }

            $promenePoVerziji[$v] = $rows;
        }

        $predmerOfferGap = app(PredmerOdobrenaPonudaGapService::class)->forProject($project);

        return view('plan.ugovaranja.analiza-pokrivanja', compact(
            'project',
            'ugovor',
            'dinamikaV1',
            'dinamikaToPlanId',
            'planMap',
            'dinamikaContractStatus',
            'dinamikaContractCounts',
            'maxVerzija',
            'promenePoVerziji',
            'predmerOfferGap'
        ));
    }

    /**
     * Spoji Document AI + legacy PDF OCR redove (po šifri/opisu).
     *
     * @param  list<array<string, mixed>>  $primary
     * @param  list<array<string, mixed>>  $secondary
     * @return list<array<string, mixed>>
     */
    private function mergeGkBoqDraftItems(array $primary, array $secondary): array
    {
        $out = [];
        $seen = [];
        foreach (array_merge($primary, $secondary) as $item) {
            $sifra = trim((string) ($item['sifra'] ?? $item['redni_broj'] ?? ''));
            $opis = trim((string) ($item['opis'] ?? ''));
            $key = $this->gkPredmerRowKey($sifra !== '' ? $sifra : null, $opis !== '' ? $opis : null);
            if ($key === 'o:' || $key === 's:') {
                continue;
            }
            if (isset($seen[$key])) {
                $idx = $seen[$key];
                $prev = $out[$idx];
                $prevLen = mb_strlen((string) ($prev['opis'] ?? ''));
                $newLen = mb_strlen($opis);
                // Zadrži duži / jasniji opis
                if ($newLen > $prevLen + 5) {
                    $out[$idx] = $item;
                }

                continue;
            }
            $seen[$key] = count($out);
            $out[] = $item;
        }

        return $out;
    }

    private function gkPredmerRowKey(?string $sifra, ?string $opis): string
    {
        $s = mb_strtolower(trim((string) $sifra));
        if ($s !== '') {
            return 's:'.$s;
        }

        return 'o:'.mb_strtolower(trim((string) $opis));
    }

    /**
     * Meseci za unos realizacije predmera (nije vezano za situacije).
     *
     * @return list<array{value: string, label: string}>
     */
    private function buildGanttGkMeseci(?Carbon $minDate, ?Carbon $maxDate): array
    {
        $start = $minDate
            ? Carbon::parse($minDate)->copy()->startOfMonth()
            : now()->copy()->startOfMonth()->subMonths(2);
        $end = $maxDate
            ? Carbon::parse($maxDate)->copy()->startOfMonth()
            : now()->copy()->startOfMonth()->addMonths(2);
        if ($start->gt($end)) {
            [$start, $end] = [$end->copy(), $start->copy()];
        }
        if ($start->diffInMonths($end) > 36) {
            $end = $start->copy()->addMonths(36);
        }

        $names = [
            1 => 'januar', 2 => 'februar', 3 => 'mart', 4 => 'april',
            5 => 'maj', 6 => 'jun', 7 => 'jul', 8 => 'avgust',
            9 => 'septembar', 10 => 'oktobar', 11 => 'novembar', 12 => 'decembar',
        ];
        $out = [];
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $n = (int) $cursor->format('n');
            $out[] = [
                'value' => $cursor->format('Y-m'),
                'label' => ($names[$n] ?? $cursor->format('m')).' '.$cursor->format('Y').'.',
            ];
            $cursor->addMonth();
        }

        return $out;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, UgovorGkKolicina>  $rows
     * @return list<array<string, mixed>>
     */
    private function serializeGkKolicinaRows($rows): array
    {
        $ids = $rows->pluck('id')->filter()->values();
        $realByGk = [];
        if ($ids->isNotEmpty() && Schema::hasTable('ugovor_gk_kolicina_realizacijas')) {
            $reals = UgovorGkKolicinaRealizacija::query()
                ->whereIn('ugovor_gk_kolicina_id', $ids->all())
                ->get();
            foreach ($reals as $real) {
                $gid = (int) $real->ugovor_gk_kolicina_id;
                $ym = trim((string) ($real->mesec ?? ''));
                if ($ym === '' || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)) {
                    continue;
                }
                $realByGk[$gid][$ym] = (float) $real->kolicina;
            }
        }

        $out = [];
        $opisNorm = app(\App\Services\DocumentAi\BoqOpisNormalizer::class);
        foreach ($rows as $row) {
            if (! $row) {
                continue;
            }
            $mesec = Schema::hasColumn('ugovor_gk_kolicinas', 'mesec')
                ? (string) ($row->mesec ?? '')
                : '';
            $mesecFmt = null;
            if (preg_match('/^(\d{4})-(\d{2})$/', $mesec, $m)) {
                $mesecFmt = $m[2].'.'.$m[1].'.';
            }
            $realMap = $realByGk[(int) $row->id] ?? [];
            $realSum = array_sum($realMap);
            $ugovoreno = (float) $row->kolicina;
            $surplus = GkPredmerPozicijaProgress::surplusFlags($ugovoreno, $realSum);
            $zatvorena = Schema::hasColumn('ugovor_gk_kolicinas', 'zatvorena')
                ? (bool) $row->zatvorena
                : false;
            $opisRaw = $row->opis;
            $opisClean = is_string($opisRaw) ? $opisNorm->clean($opisRaw) : null;
            $item = [
                'id' => $row->id,
                'ugovor_podizvodjac_id' => (int) $row->ugovor_podizvodjac_id,
                'mesec' => $mesec !== '' ? $mesec : null,
                'mesec_fmt' => $mesecFmt,
                'sifra' => $row->sifra,
                'opis' => $opisClean ?? $opisRaw,
                'jedinica' => $row->jedinica,
                'kolicina' => $ugovoreno,
                'kolicina_fmt' => SrAmountFormat::format($ugovoreno, 3),
                'izvor' => $row->izvor,
                'izvor_label' => \App\Services\DocumentAi\BoqOpisNormalizer::izvorLabel($row->izvor),
                'napomena' => $row->napomena,
                'zatvorena' => $zatvorena,
                'visak' => $surplus['visak'],
                'visak_over_20' => $surplus['over_20'],
                'visak_pct' => $surplus['pct'],
                'realizacije' => $realMap,
                'realizovano' => $realSum,
                'realizovano_fmt' => SrAmountFormat::format($realSum, 3),
                'preostalo' => $ugovoreno - $realSum,
                'preostalo_fmt' => SrAmountFormat::format($ugovoreno - $realSum, 3),
            ];
            if (Schema::hasColumn('ugovor_gk_kolicinas', 'grupa_radova_id')) {
                $item['grupa_radova_id'] = $row->grupa_radova_id;
                $item['vrsta_radova_id'] = $row->vrsta_radova_id;
                $item['pozicija_radova_id'] = $row->pozicija_radova_id;
                $item['podpozicija_radova_id'] = $row->podpozicija_radova_id;
                $item['kat_label'] = $row->kat_label;
                $item['kat_score'] = $row->kat_score !== null ? (int) $row->kat_score : null;
            }
            $out[] = $item;
        }

        return $out;
    }

    private function stampGkVisakNapomena(?UgovorGkKolicina $kolicina): void
    {
        if (! $kolicina) {
            return;
        }
        $realSum = (float) $kolicina->realizacije()->sum('kolicina');
        $stamped = GkPredmerPozicijaProgress::stampNapomenaIfOver20(
            $kolicina->napomena,
            (float) $kolicina->kolicina,
            $realSum,
            $kolicina->sifra,
            $kolicina->opis
        );
        if ($stamped !== $kolicina->napomena) {
            $kolicina->napomena = $stamped;
            $kolicina->save();
        }
    }
}
