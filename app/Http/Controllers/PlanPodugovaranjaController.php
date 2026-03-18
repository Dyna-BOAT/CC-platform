<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\PlanUgovaranja;
use App\Models\UgovorPodizvodjac;
use App\Models\AnexUgovorPodizvodjac;
use App\Models\PlanUgovaranjaFile;
use App\Models\DinamikaIzvodjenja;
use App\Models\PonudaDokument;
use App\Models\Project;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PlanPodugovaranjaController extends Controller
{
    private function fillPlanFromApprovedDocument(PlanUgovaranja $plan): void
    {
        if (empty($plan->odobrena_document_id)) {
            return;
        }

        $doc = PonudaDokument::with(['ponuda.poslovniPartner'])->find($plan->odobrena_document_id);
        if (!$doc || !$doc->ponuda) {
            return;
        }

        if (empty($plan->odobrena_lista_ponuda_id) && !empty($doc->lista_ponuda_id)) {
            $plan->odobrena_lista_ponuda_id = $doc->lista_ponuda_id;
        }

        if (empty($plan->poslovni_partner_id) && !empty($doc->ponuda->poslovni_partner_id)) {
            $plan->poslovni_partner_id = $doc->ponuda->poslovni_partner_id;
        }

        if ((float) ($plan->vrednost_radova ?? 0) <= 0 && !empty($doc->ponuda->vrednost_radova)) {
            $plan->vrednost_radova = $doc->ponuda->vrednost_radova;
        }

        if (empty($plan->kooperant)) {
            $plan->kooperant = $doc->ponuda->poslovniPartner?->naziv ?? $doc->ponuda->naziv_ponudjaca;
        }

        if (empty($plan->opis)) {
            $plan->opis = $doc->filename ? ('Odobrena ponuda: ' . $doc->filename) : 'Odobrena ponuda';
        }

        // status: ima odobrenu ponudu => u toku ugovaranja
        $plan->status = 'u toku ugovaranja';
    }
    public function index(Request $request, $projectId)
    {
        $project = Project::findOrFail($projectId);
        $planIds = PlanUgovaranja::where(
            'project_id', $projectId)
            ->pluck('id')
            ->all();
        $documents = UgovorPodizvodjac::whereIn('plan_ugovaranja_id', $planIds)
            ->with(['partner', 'aneksi', 'planUgovaranja'])
            ->orderBy('created_at', 'desc')
            ->get();

        // Fetch dinamika stavke using the canonical helper from PlanUgovaranjaController
        $dinamikaStavke = \App\Http\Controllers\PlanUgovaranjaController::fetchDinamikaForProject($projectId);

        // exclude already linked dinamika stavke (vezane za ugovore ili anekse ovog projekta)
        $linkedIds = [];
        if (Schema::hasTable('podugovaranja_dinamika')) {
            $ugovorIds = UgovorPodizvodjac::whereIn('plan_ugovaranja_id', $planIds)->pluck('id')->all();
            $anexIds = AnexUgovorPodizvodjac::whereIn('ugovor_podizvodjac_id', $ugovorIds)->pluck('id')->all();

            if (Schema::hasColumn('podugovaranja_dinamika', 'document_type')) {
                $linkedIds = DB::table('podugovaranja_dinamika')
                    ->where(function ($q) use ($ugovorIds, $anexIds) {
                        $q->where(function ($q2) use ($ugovorIds) {
                            $q2->where('document_type', 'ugovor')->whereIn('document_id', $ugovorIds);
                        })->orWhere(function ($q2) use ($anexIds) {
                            $q2->where('document_type', 'anex')->whereIn('document_id', $anexIds);
                        });
                    })
                    ->pluck('dinamika_stavka_id')
                    ->unique()
                    ->values()
                    ->all();
            } else {
                $linkedIds = DB::table('podugovaranja_dinamika')
                    ->join('ugovor_podizvodjacs', 'podugovaranja_dinamika.document_id', '=', 'ugovor_podizvodjacs.id')
                    ->whereIn('ugovor_podizvodjacs.plan_ugovaranja_id', $planIds)
                    ->pluck('podugovaranja_dinamika.dinamika_stavka_id')
                    ->unique()
                    ->filter()
                    ->values()
                    ->all();
            }

            if (!empty($linkedIds)) {
                $dinamikaStavke = $dinamikaStavke->filter(function ($d) use ($linkedIds) {
                    return !in_array($d->id, $linkedIds);
                })->values();
            }
        }

        $planStavke = PlanUgovaranja::where('project_id', $projectId)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
            ->orderBy('sifra_ugovaranja')
            ->get();
        $odobrenaPonudaFiles = PlanUgovaranjaFile::where('type', 'odobrena_ponuda')
            ->whereIn('plan_ugovaranja_id', $planIds)
            ->with(['plan:id,project_id,sifra_ugovaranja,grupa_radova_id,vrsta_radova_id,pozicija_radova_id', 'plan.grupaRadova', 'plan.vrstaRadova', 'plan.pozicijaRadova'])
            ->orderBy('id', 'desc')
            ->get();
        $ponudaFiles = PlanUgovaranjaFile::where('type', 'ponuda')
            ->whereIn('plan_ugovaranja_id', $planIds)
            ->with(['plan:id,project_id,sifra_ugovaranja,grupa_radova_id,vrsta_radova_id,pozicija_radova_id', 'plan.grupaRadova', 'plan.vrstaRadova', 'plan.pozicijaRadova'])
            ->orderBy('created_at', 'desc')
            ->get();

        return view('plan.ugovaranja.azuriranje', compact('project', 'documents', 'dinamikaStavke', 'planStavke', 'odobrenaPonudaFiles', 'ponudaFiles'));
    }

    public function upload(Request $request, $projectId)
    {
        $request->validate([
            'file' => 'required|file|max:10240',
            'type' => 'nullable|string',
            'supplier_id' => 'nullable|integer',
            'version' => 'nullable|integer',
            'plan_id' => 'nullable|integer',
        ]);

        $file = $request->file('file');
        $disk = 'public';
        $path = $file->store("podugovaranja/{$projectId}", $disk);

        $planId = $request->input('plan_id');
        $type = $request->input('type');

        $created = null;
        if ($planId) {
            $plan = PlanUgovaranja::find($planId);
            if ($plan) {
                $ugovor = UgovorPodizvodjac::create([
                    'plan_ugovaranja_id' => $plan->id,
                    'poslovni_partner_id' => $request->input('supplier_id'),
                    'google_file_id' => null,
                    'vrednost' => $request->input('vrednost') ?? 0,
                ]);

                if ($type === 'anex') {
                    $anex = AnexUgovorPodizvodjac::create([
                        'ugovor_podizvodjac_id' => $ugovor->id,
                        'original_name' => $file->getClientOriginalName(),
                        'path' => $path,
                        'storage_disk' => $disk,
                        'user_id' => $request->user() ? $request->user()->id : null,
                    ]);
                    $created = $anex;
                } else {
                    PlanUgovaranjaFile::create([
                        'plan_ugovaranja_id' => $plan->id,
                        'type' => $type ?? 'ugovor',
                        'filename' => $path,
                        'google_file_id' => null,
                    ]);
                    $created = $ugovor;
                }
            }
        } else {
            $odobrenaFileId = $request->input('odobrena_ponuda_file_id');
            $planIdFromOdobrena = null;
            if ($odobrenaFileId) {
                $of = PlanUgovaranjaFile::where('id', $odobrenaFileId)->where('type', 'odobrena_ponuda')->with('plan')->first();
                if ($of && $of->plan && (int) $of->plan->project_id === (int) $projectId) {
                    $planIdFromOdobrena = $of->plan_ugovaranja_id;
                }
            }
            $ugovor = UgovorPodizvodjac::create([
                'plan_ugovaranja_id' => $planIdFromOdobrena,
                'odobrena_ponuda_file_id' => $odobrenaFileId,
                'poslovni_partner_id' => $request->input('supplier_id'),
                'google_file_id' => null,
                'vrednost' => $request->input('vrednost') ?? 0,
            ]);

            if ($type === 'anex') {
                $anex = AnexUgovorPodizvodjac::create([
                    'ugovor_podizvodjac_id' => $ugovor->id,
                    'original_name' => $file->getClientOriginalName(),
                    'path' => $path,
                    'storage_disk' => $disk,
                    'user_id' => $request->user() ? $request->user()->id : null,
                ]);
                $created = $anex;
            } else {
                $created = $ugovor;
            }
        }

        $docType = ($type === 'anex') ? 'anex' : 'ugovor';
        return response()->json([
            'success' => true,
            'document_id' => $created ? $created->id : null,
            'type' => $docType,
            'path' => Storage::disk($disk)->url($path),
        ]);
    }

    public function tag(Request $request, $projectId)
    {
        $request->validate([
            'document_id' => 'required|string',
            'dinamika_ids' => 'required|array',
            'dinamika_ids.*' => 'integer'
        ]);

        if (!Schema::hasTable('podugovaranja_dinamika')) {
            return response()->json(['error' => 'Pivot table podugovaranja_dinamika does not exist. Run migrations.'], 500);
        }

        $raw = $request->input('document_id');
        $dinamikaIds = $request->input('dinamika_ids');
        $hasDocumentType = Schema::hasColumn('podugovaranja_dinamika', 'document_type');

        // parse prefixed id format 'u:123' (ugovor) or 'a:456' (anex)
        $docType = null;
        $id = null;
        if (is_string($raw) && str_contains($raw, ':')) {
            [$prefix, $val] = explode(':', $raw, 2);
            $docType = $prefix === 'a' ? 'anex' : 'ugovor';
            $id = (int) $val;
        } elseif (is_numeric($raw)) {
            $id = (int) $raw;
            $docType = 'ugovor';
        }

        $ugovor = null;
        $documentId = $id;
        if ($docType === 'anex') {
            $anex = AnexUgovorPodizvodjac::find($id);
            if (!$anex) {
                return response()->json(['error' => 'Document not found'], 404);
            }
            $ugovor = $anex->ugovor ?? UgovorPodizvodjac::find($anex->ugovor_podizvodjac_id);
        } else {
            $ugovor = UgovorPodizvodjac::find($id);
        }
        if (!$ugovor) {
            return response()->json(['error' => 'Document not found'], 404);
        }

        // Ako ugovor nema plan_ugovaranja_id, na osnovu izabranih stavki dinamike pronađi ili kreiraj plan
        if (!$ugovor->plan_ugovaranja_id && !empty($dinamikaIds)) {
            $stavke = DinamikaIzvodjenja::whereIn('id', $dinamikaIds)
                ->where('project_id', $projectId)
                ->get();
            $plan = null;
            foreach ($stavke as $s) {
                if ($s->plan_ugovaranja_id) {
                    $existing = PlanUgovaranja::where('id', $s->plan_ugovaranja_id)->where('project_id', $projectId)->first();
                    if ($existing) {
                        $plan = $existing;
                        break;
                    }
                }
            }
            if (!$plan) {
                $sifra = $stavke->map(fn ($s) => trim((string)($s->sifra_ugovaranja ?? '')))->filter()->first();
                if ($sifra !== null && $sifra !== '') {
                    $plan = PlanUgovaranja::where('project_id', $projectId)->where('sifra_ugovaranja', $sifra)->first();
                    if (!$plan) {
                        $plan = PlanUgovaranja::createIfHasSifra([
                            'project_id' => $projectId,
                            'sifra_ugovaranja' => $sifra,
                        ]);
                    }
                }
            }
            if ($plan) {
                $ugovor->update(['plan_ugovaranja_id' => $plan->id]);
            }
        }

        // Obriši stare veze za ovaj dokument
        $q = DB::table('podugovaranja_dinamika')->where('document_id', $documentId);
        if ($hasDocumentType) {
            $q->where('document_type', $docType ?? 'ugovor');
        }
        $q->delete();

        // Ubaci nove veze
        $rows = [];
        foreach ($dinamikaIds as $dinId) {
            $row = ['document_id' => $documentId, 'dinamika_stavka_id' => $dinId];
            if ($hasDocumentType) {
                $row['document_type'] = $docType ?? 'ugovor';
            }
            $rows[] = $row;
        }
        if (!empty($rows)) {
            DB::table('podugovaranja_dinamika')->insert($rows);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Panel za ažuriranje odobrene ponude i dinamike izvođenja.
     * Upload odobrene ponude sa obaveznim izborom stavki iz dinamike (ili kreiranjem novih).
     */
    public function indexOdobrenaPonuda(Request $request, $projectId)
    {
        $project = Project::findOrFail($projectId);
        $planIds = PlanUgovaranja::where('project_id', $projectId)->pluck('id')->all();
        $dinamikaStavke = \App\Http\Controllers\PlanUgovaranjaController::fetchDinamikaForProject($projectId);

        // Odobrene ponude koje imaju saglasnost (biraju se na analiza-ponuda)
        $tenderId = $project->tender_id;

        $odobrenePonudeSaSaglasnoscu = PonudaDokument::where('approved', true)
            ->whereNotNull('saglasnost_google_file_id')
            ->whereHas('ponuda', function ($q) use ($projectId, $tenderId) {
                $q->where(function ($q2) use ($projectId, $tenderId) {
                    $q2->where('project_id', $projectId);
                    if ($tenderId) {
                        $q2->orWhere('tender_id', $tenderId);
                    }
                });
            })
            ->with([
                'ponuda.poslovniPartner',
                'ponuda.grupaRadova',
                'ponuda.vrstaRadova',
                'ponuda.pozicijaRadova',
                'ponuda.grupeRadova',
            ])
            ->orderByDesc('id')
            ->get();

        // Postojeća grupisanja: plan stavke koje imaju odobren dokument (odobrena_document_id)
        $grupisaneStavkePlana = PlanUgovaranja::where('project_id', $projectId)
            ->whereNotNull('odobrena_document_id')
            ->with(['odobrenaPonuda.ponuda.poslovniPartner', 'odobrenaListaPonuda.poslovniPartner', 'dinamike'])
            ->orderByDesc('id')
            ->get();

        return view('plan.ugovaranja.azuriranje_odobrene_ponude', compact(
            'project',
            'dinamikaStavke',
            'odobrenePonudeSaSaglasnoscu',
            'grupisaneStavkePlana'
        ));
    }

    /**
     * Upari odobrenu ponudu (PonudaDokument sa saglasnošću) sa izabranim stavkama dinamike.
     * Kreira novu stavku plana (status u toku ugovaranja) i prebacuje izabrane dinamika stavke pod nju.
     * Stare 1:1 plan stavke (planirano) bez dinamike se soft-delete.
     */
    public function linkOdobrenaPonudaToDinamika(Request $request, $projectId)
    {
        $request->validate([
            'ponuda_dokument_id' => 'required|integer|exists:ponuda_dokuments,id',
            'dinamika_ids' => 'required|array|min:1',
            'dinamika_ids.*' => 'integer|exists:dinamika_izvodjenjas,id',
        ]);

        $project = Project::findOrFail($projectId);

        $doc = PonudaDokument::where('id', (int) $request->ponuda_dokument_id)
            ->where('approved', true)
            ->whereNotNull('saglasnost_google_file_id')
            ->with(['ponuda.poslovniPartner'])
            ->firstOrFail();

        $ponuda = $doc->ponuda;
        if (!$ponuda) {
            return response()->json(['error' => 'Dokument nije povezan sa ponudom.'], 422);
        }

        // Ponude mogu biti vezane direktno na projekat ili preko tendera projekta
        $ok =
            ((int) ($ponuda->project_id ?? 0) === (int) $projectId) ||
            (!empty($project->tender_id) && (int) ($ponuda->tender_id ?? 0) === (int) $project->tender_id);

        if (!$ok) {
            return response()->json(['error' => 'Ponuda nije u ovom projektu/tenderu.'], 403);
        }

        $dinamikaIds = array_values(array_unique(array_map('intval', (array) $request->input('dinamika_ids', []))));

        $dinamike = DinamikaIzvodjenja::where('project_id', $projectId)
            ->whereIn('id', $dinamikaIds)
            ->orderBy('id')
            ->get();

        if ($dinamike->isEmpty()) {
            return response()->json(['error' => 'Nema stavki dinamike.'], 422);
        }

        $listaPonudaId = (int) ($doc->lista_ponuda_id ?? 0);
        // plan stavke na kojima su ove dinamike bile pre grupisanja
        $oldPlanIds = $dinamike->pluck('plan_ugovaranja_id')->filter()->unique()->values()->all();
        $newPlanId = null;

        try {
            DB::transaction(function () use ($project, $doc, $dinamike, $oldPlanIds, $listaPonudaId, &$newPlanId) {
                $first = $dinamike->first();

                $verzija = (int) ($dinamike->max('verzija_br') ?? 1);

                $plan = PlanUgovaranja::create([
                    'project_id' => $project->id,
                    // legacy schema: user_id/parent_id are string and may be required
                    'user_id' => (string) auth()->id(),
                    'parent_id' => '0',

                    'status' => 'u toku ugovaranja',
                    'odobrena_document_id' => $doc->id,
                    'odobrena_lista_ponuda_id' => $listaPonudaId ?: null,

                    // kategorije uzimamo po PRVOJ izabranoj stavci dinamike
                    'grupa_radova_id' => $first->grupa_radova_id,
                    'vrsta_radova_id' => $first->vrsta_radova_id,
                    'pozicija_radova_id' => $first->pozicija_radova_id,
                    // podpozicija je opcionalna kolona (ne postoji u svim bazama)
                    ...(Schema::hasColumn('plan_ugovaranjas', 'podpozicija_radova_id')
                        ? ['podpozicija_radova_id' => $first->podpozicija_radova_id]
                        : []),

                    // datumi agregirano iz izbora
                    'pocetak_ir' => $dinamike->min('pocetak_ir'),
                    'kraj_ir' => $dinamike->max('kraj_ir'),
                    'verzija_dinamike_br' => $verzija,

                    // vrednost i kooperant iz ponude (ako postoji)
                    'vrednost_radova' => $doc->ponuda?->vrednost_radova,
                    'poslovni_partner_id' => $doc->ponuda?->poslovni_partner_id,
                    'kooperant' => $doc->ponuda?->poslovniPartner?->naziv ?? $doc->ponuda?->naziv_ponudjaca,
                    'opis' => $doc->filename ? ('Odobrena ponuda: ' . $doc->filename) : 'Odobrena ponuda',
                ]);

                $newPlanId = $plan->id;

                // preveži sve izabrane stavke dinamike na novi plan + označi da su u odobrenoj ponudi
                DinamikaIzvodjenja::where('project_id', $project->id)
                    ->whereIn('id', $dinamike->pluck('id')->all())
                    ->update([
                        'plan_ugovaranja_id' => $plan->id,
                        'odobrena_lista_ponuda_id' => $listaPonudaId ?: null,
                    ]);

                // Soft-delete samo "prazne" plan stavke bez ijednog linka/dokumenta.
                // Ne diramo planove koji imaju fajlove/ugovore/odobrenja ili bilo kakav poslovni sadržaj.
                foreach ($oldPlanIds as $oldId) {
                    $hasAnyDinamika = DinamikaIzvodjenja::where('project_id', $project->id)
                        ->where('plan_ugovaranja_id', $oldId)
                        ->exists();
                    if ($hasAnyDinamika) {
                        continue;
                    }

                    $oldPlan = PlanUgovaranja::where('project_id', $project->id)->where('id', $oldId)->first();
                    if (!$oldPlan) {
                        continue;
                    }

                    $hasFiles = \App\Models\PlanUgovaranjaFile::where('plan_ugovaranja_id', $oldPlan->id)->exists();
                    $hasUgovor = \App\Models\UgovorPodizvodjac::where('plan_ugovaranja_id', $oldPlan->id)->exists();

                    $hasAnyLink =
                        !empty($oldPlan->odobrena_document_id) ||
                        !empty($oldPlan->odobrena_lista_ponuda_id) ||
                        !empty($oldPlan->poslovni_partner_id) ||
                        !empty($oldPlan->kooperant) ||
                        ((float) ($oldPlan->vrednost_radova ?? 0)) > 0 ||
                        $hasFiles ||
                        $hasUgovor;

                    if (($oldPlan->status ?? '') === 'planirano' && !$hasAnyLink) {
                        $oldPlan->delete();
                    }
                }
            });
        } catch (\Throwable $e) {
            \Log::error('linkOdobrenaPonudaToDinamika failed: ' . $e->getMessage(), [
                'project_id' => $projectId,
                'ponuda_dokument_id' => $request->input('ponuda_dokument_id'),
            ]);
            return response()->json(['error' => $e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'plan_id' => $newPlanId]);
    }

    public function deleteEmptyGroupedPlan(Request $request, $projectId)
    {
        $request->validate([
            'plan_id' => 'required|integer|exists:plan_ugovaranjas,id',
        ]);

        $plan = PlanUgovaranja::where('project_id', $projectId)
            ->where('id', (int) $request->plan_id)
            ->firstOrFail();

        // only delete grouped plan rows
        if (empty($plan->odobrena_document_id)) {
            return response()->json(['error' => 'Ova stavka nije grupisanje odobrene ponude.'], 422);
        }

        $hasAnyDinamika = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('plan_ugovaranja_id', $plan->id)
            ->exists();

        if ($hasAnyDinamika) {
            return response()->json(['error' => 'Plan ima stavke dinamike i ne može se obrisati ovde.'], 422);
        }

        $plan->delete(); // soft delete
        return response()->json(['success' => true]);
    }

    /**
     * Sync stavke dinamike za POSTOJEĆU stavku plana (dodaj + ukloni).
     * Ne kreira novu stavku plana.
     */
    public function assignDinamikaToPlan(Request $request, $projectId)
    {
        $request->validate([
            'plan_id' => 'required|integer|exists:plan_ugovaranjas,id',
            'dinamika_ids' => 'required|array|min:1',
            'dinamika_ids.*' => 'integer|exists:dinamika_izvodjenjas,id',
        ]);

        $plan = PlanUgovaranja::where('project_id', $projectId)
            ->where('id', (int) $request->plan_id)
            ->firstOrFail();

        $dinamikaIds = array_values(array_unique(array_map('intval', (array) $request->input('dinamika_ids', []))));

        $dinamike = DinamikaIzvodjenja::where('project_id', $projectId)
            ->whereIn('id', $dinamikaIds)
            ->orderBy('id')
            ->get();

        if ($dinamike->isEmpty()) {
            return response()->json(['error' => 'Nema stavki dinamike.'], 422);
        }

        DB::transaction(function () use ($plan, $dinamike) {
            $desiredIds = $dinamike->pluck('id')->all();
            $currentlyAssignedIds = DinamikaIzvodjenja::where('project_id', $plan->project_id)
                ->where('plan_ugovaranja_id', $plan->id)
                ->pluck('id')
                ->all();

            $toAdd = array_values(array_diff($desiredIds, $currentlyAssignedIds));
            $toRemove = array_values(array_diff($currentlyAssignedIds, $desiredIds));

            if (!empty($toAdd)) {
                DinamikaIzvodjenja::where('project_id', $plan->project_id)
                    ->whereIn('id', $toAdd)
                    ->update([
                        'plan_ugovaranja_id' => $plan->id,
                        'odobrena_lista_ponuda_id' => $plan->odobrena_lista_ponuda_id,
                    ]);
            }

            if (!empty($toRemove)) {
                // skidamo vezu sa plana (nemamo "prethodni plan" pa vraćamo na null)
                DinamikaIzvodjenja::where('project_id', $plan->project_id)
                    ->whereIn('id', $toRemove)
                    ->update([
                        'plan_ugovaranja_id' => null,
                        'odobrena_lista_ponuda_id' => null,
                    ]);
            }

            // popuni kategorije na planu ako fale (prva izabrana dinamika)
            $first = $dinamike->first();
            if ($first) {
                if (empty($plan->grupa_radova_id)) $plan->grupa_radova_id = $first->grupa_radova_id;
                if (empty($plan->vrsta_radova_id)) $plan->vrsta_radova_id = $first->vrsta_radova_id;
                if (empty($plan->pozicija_radova_id)) $plan->pozicija_radova_id = $first->pozicija_radova_id;
                if (Schema::hasColumn('plan_ugovaranjas', 'podpozicija_radova_id') && empty($plan->podpozicija_radova_id)) {
                    $plan->podpozicija_radova_id = $first->podpozicija_radova_id;
                }
            }

            // ako plan ima odobren dokument, dopuni kooperanta/vrednost/ponudu i status
            $this->fillPlanFromApprovedDocument($plan);

            // refresh dates range based on assigned dinamika (if any)
            $remaining = DinamikaIzvodjenja::where('project_id', $plan->project_id)
                ->where('plan_ugovaranja_id', $plan->id)
                ->get(['pocetak_ir', 'kraj_ir']);
            if ($remaining->isNotEmpty()) {
                $plan->pocetak_ir = $remaining->min('pocetak_ir');
                $plan->kraj_ir = $remaining->max('kraj_ir');
            }

            $plan->save();
        });

        return response()->json(['success' => true]);
    }

    /**
     * Izmena veza postojeće odobrene ponude sa stavkama dinamike (dodaj ili zameni listu).
     */
    public function updateOdobrenaPonudaLinks(Request $request, $projectId)
    {
        $request->validate([
            'odobrena_file_id' => 'required|integer',
            'dinamika_ids' => 'required|array|min:1',
            'dinamika_ids.*' => 'integer|exists:dinamika_izvodjenjas,id',
        ]);

        $file = PlanUgovaranjaFile::where('id', $request->odobrena_file_id)
            ->where('type', 'odobrena_ponuda')
            ->with('plan')
            ->firstOrFail();

        if (!$file->plan || (int) $file->plan->project_id !== (int) $projectId) {
            return response()->json(['error' => 'Unauthorized or file not in project.'], 403);
        }

        $planId = $file->plan_ugovaranja_id;
        $dinamikaIds = $request->input('dinamika_ids');

        DB::transaction(function () use ($projectId, $dinamikaIds, $planId) {
            // grupiši izabrane stavke dinamike pod jednu plan stavku
            DinamikaIzvodjenja::where('project_id', $projectId)
                ->whereIn('id', $dinamikaIds)
                ->update(['plan_ugovaranja_id' => $planId]);

            // na plan stavku upiši kategorije po PRVOJ izabranoj dinamici (ako nisu već setovane)
            $first = DinamikaIzvodjenja::where('project_id', $projectId)
                ->whereIn('id', $dinamikaIds)
                ->orderBy('id')
                ->first();

            if ($first) {
                $plan = PlanUgovaranja::where('id', $planId)->where('project_id', $projectId)->first();
                if ($plan) {
                    if (empty($plan->grupa_radova_id)) $plan->grupa_radova_id = $first->grupa_radova_id;
                    if (empty($plan->vrsta_radova_id)) $plan->vrsta_radova_id = $first->vrsta_radova_id;
                    if (empty($plan->pozicija_radova_id)) $plan->pozicija_radova_id = $first->pozicija_radova_id;
                    if (Schema::hasColumn('plan_ugovaranjas', 'podpozicija_radova_id') && empty($plan->podpozicija_radova_id)) {
                        $plan->podpozicija_radova_id = $first->podpozicija_radova_id;
                    }

                    // dopuni podatke o odobrenoj ponudi (ako postoje) i status
                    $this->fillPlanFromApprovedDocument($plan);
                    $plan->save();
                }
            }
        });

        if (Schema::hasTable('odobrena_ponuda_dinamika')) {
            DB::table('odobrena_ponuda_dinamika')->where('plan_ugovaranja_file_id', $file->id)->delete();
            $rows = array_map(fn ($dinId) => [
                'plan_ugovaranja_file_id' => $file->id,
                'dinamika_stavka_id' => $dinId,
                'created_at' => now(),
                'updated_at' => now(),
            ], $dinamikaIds);
            DB::table('odobrena_ponuda_dinamika')->insert($rows);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true]);
        }
        return redirect()->route('plan.odobrena-ponuda.index', $projectId)->with('success', 'Veze sa stavkama dinamike su sačuvane.');
    }

    /**
     * Upload odobrene ponude sa obaveznim plan_id i obaveznim izborom stavki dinamike.
     */
    public function uploadOdobrenaPonuda(Request $request, $projectId)
    {
        $request->validate([
            'plan_id' => 'required|integer|exists:plan_ugovaranjas,id',
            'file' => 'required|file|max:10240',
            'dinamika_ids' => 'required|array|min:1',
            'dinamika_ids.*' => 'integer|exists:dinamika_izvodjenjas,id',
        ]);

        $plan = PlanUgovaranja::where('id', $request->plan_id)->where('project_id', $projectId)->firstOrFail();
        $file = $request->file('file');
        $disk = 'public';
        $path = $file->store("odobrene-ponude/{$projectId}", $disk);

        $planFile = PlanUgovaranjaFile::create([
            'plan_ugovaranja_id' => $plan->id,
            'type' => 'odobrena_ponuda',
            'filename' => $path,
            'google_file_id' => null,
        ]);

        $dinamikaIds = $request->input('dinamika_ids');

        DB::transaction(function () use ($projectId, $dinamikaIds, $plan) {
            // grupiši izabrane stavke dinamike pod jednu plan stavku
            DinamikaIzvodjenja::where('project_id', $projectId)
                ->whereIn('id', $dinamikaIds)
                ->update(['plan_ugovaranja_id' => $plan->id]);

            // na plan stavku upiši kategorije po PRVOJ izabranoj dinamici (ako nisu već setovane)
            $first = DinamikaIzvodjenja::where('project_id', $projectId)
                ->whereIn('id', $dinamikaIds)
                ->orderBy('id')
                ->first();
            if ($first) {
                if (empty($plan->grupa_radova_id)) $plan->grupa_radova_id = $first->grupa_radova_id;
                if (empty($plan->vrsta_radova_id)) $plan->vrsta_radova_id = $first->vrsta_radova_id;
                if (empty($plan->pozicija_radova_id)) $plan->pozicija_radova_id = $first->pozicija_radova_id;
                    if (Schema::hasColumn('plan_ugovaranjas', 'podpozicija_radova_id') && empty($plan->podpozicija_radova_id)) {
                        $plan->podpozicija_radova_id = $first->podpozicija_radova_id;
                    }
            }

            // status: ima odobrenu ponudu => u toku ugovaranja
            $plan->status = 'u toku ugovaranja';
            $plan->save();
        });

        if (Schema::hasTable('odobrena_ponuda_dinamika')) {
            $rows = [];
            foreach ($dinamikaIds as $dinId) {
                $rows[] = [
                    'plan_ugovaranja_file_id' => $planFile->id,
                    'dinamika_stavka_id' => $dinId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            DB::table('odobrena_ponuda_dinamika')->insert($rows);
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'file_id' => $planFile->id]);
        }
        return redirect()->route('plan.odobrena-ponuda.index', $projectId)->with('success', 'Odobrena ponuda je uploadovana i povezana sa stavkama dinamike.');
    }
}
