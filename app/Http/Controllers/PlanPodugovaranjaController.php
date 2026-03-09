<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\PlanUgovaranja;
use App\Models\UgovorPodizvodjac;
use App\Models\AnexUgovorPodizvodjac;
use App\Models\PlanUgovaranjaFile;
use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PlanPodugovaranjaController extends Controller
{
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

        return view('plan.ugovaranja.azuriranje', compact('project', 'documents', 'dinamikaStavke'));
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
        $planStavke = PlanUgovaranja::where('project_id', $projectId)->with('grupaRadova')->orderBy('sifra_ugovaranja')->get();
        $dinamikaStavke = \App\Http\Controllers\PlanUgovaranjaController::fetchDinamikaForProject($projectId);

        $odobrenaFiles = PlanUgovaranjaFile::where('type', 'odobrena_ponuda')
            ->whereIn('plan_ugovaranja_id', $planIds)
            ->with('plan:id,project_id,sifra_ugovaranja')
            ->orderBy('id', 'desc')
            ->get();

        $linkedDinamikaByFile = [];
        $linkedDinamikaDetailsByFile = [];
        foreach ($odobrenaFiles as $of) {
            $linkedDinamikaByFile[$of->id] = [];
            $linkedDinamikaDetailsByFile[$of->id] = collect();
        }
        if (Schema::hasTable('odobrena_ponuda_dinamika')) {
            foreach ($odobrenaFiles as $of) {
                $ids = DB::table('odobrena_ponuda_dinamika')
                    ->where('plan_ugovaranja_file_id', $of->id)
                    ->pluck('dinamika_stavka_id')
                    ->all();
                $linkedDinamikaByFile[$of->id] = $ids;
                $linkedDinamikaDetailsByFile[$of->id] = !empty($ids)
                    ? DinamikaIzvodjenja::whereIn('id', $ids)->get(['id', 'sifra_ugovaranja', 'sifra', 'opis_radova'])
                    : collect();
            }
        }

        return view('plan.ugovaranja.azuriranje_odobrene_ponude', compact(
            'project', 'planStavke', 'dinamikaStavke', 'odobrenaFiles', 'linkedDinamikaByFile', 'linkedDinamikaDetailsByFile'
        ));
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

        DinamikaIzvodjenja::where('project_id', $projectId)
            ->whereIn('id', $dinamikaIds)
            ->update(['plan_ugovaranja_id' => $planId]);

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
     * Fajl se šalje na Google Drive (ako je projekat autorizovan), inače se čuva lokalno.
     */
    public function uploadOdobrenaPonuda(Request $request, $projectId)
    {
        $request->validate([
            'plan_id' => 'required|integer|exists:plan_ugovaranjas,id',
            'file' => 'required|file|max:10240',
            'dinamika_ids' => 'required|array|min:1',
            'dinamika_ids.*' => 'integer|exists:dinamika_izvodjenjas,id',
        ]);

        $project = Project::findOrFail($projectId);
        $plan = PlanUgovaranja::where('id', $request->plan_id)->where('project_id', $projectId)->firstOrFail();
        $file = $request->file('file');
        $originalName = $file->getClientOriginalName();
        $googleFileId = null;

        if ($project->google_refresh_token) {
            try {
                $googleAuth = new GoogleAuthController();
                $uploadPath = '1.0 Administracija/1.10 Ponude/1.10.1 Odobrene ponude/Podizvođači';
                $driveRes = $googleAuth->upload($project, new Request(), $file, $originalName, null, $uploadPath);
                if (is_array($driveRes) && !empty($driveRes['id'])) {
                    $googleFileId = $driveRes['id'];
                } elseif (is_object($driveRes) && isset($driveRes->id)) {
                    $googleFileId = $driveRes->id;
                }
            } catch (\Throwable $e) {
                \Log::warning('Odobrena ponuda: upload na Drive nije uspeo, čuvam lokalno: ' . $e->getMessage());
            }
        }

        $filename = $googleFileId ? $originalName : $file->store("odobrene-ponude/{$projectId}", 'public');

        $planFile = PlanUgovaranjaFile::create([
            'plan_ugovaranja_id' => $plan->id,
            'type' => 'odobrena_ponuda',
            'filename' => $filename,
            'google_file_id' => $googleFileId,
        ]);

        $dinamikaIds = $request->input('dinamika_ids');

        DinamikaIzvodjenja::where('project_id', $projectId)
            ->whereIn('id', $dinamikaIds)
            ->update(['plan_ugovaranja_id' => $plan->id]);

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
