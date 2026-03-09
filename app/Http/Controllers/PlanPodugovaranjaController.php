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
            ->with(['partner', 'aneksi', 'planUgovaranja.grupaRadova'])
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
            $ugovor = UgovorPodizvodjac::create([
                'plan_ugovaranja_id' => null,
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

        // parse prefixed id format 'u:123' (ugovor) or 'a:456' (anex)
        $type = null; $id = null;
        if (is_string($raw) && str_contains($raw, ':')) {
            [$prefix, $val] = explode(':', $raw, 2);
            $type = $prefix;
            $id = intval($val);
        } elseif (is_numeric($raw)) {
            $id = intval($raw);
        }

        if ($type === 'u' || $type === null) {
            $ugovor = UgovorPodizvodjac::find($id);
            if ($ugovor) {
                DB::table('podugovaranja_dinamika')->where('document_id', $ugovor->id)->delete();
                foreach ($request->input('dinamika_ids') as $dinId) {
                    DB::table('podugovaranja_dinamika')->insert(['document_id' => $ugovor->id, 'dinamika_stavka_id' => $dinId]);
                }
                return response()->json(['success' => true]);
            }
        }

        if ($type === 'a' || $type === null) {
            $anex = AnexUgovorPodizvodjac::find($id);
            if ($anex) {
                DB::table('podugovaranja_dinamika')->where('document_id', $anex->id)->delete();
                foreach ($request->input('dinamika_ids') as $dinId) {
                    DB::table('podugovaranja_dinamika')->insert(['document_id' => $anex->id, 'dinamika_stavka_id' => $dinId]);
                }
                return response()->json(['success' => true]);
            }
        }

        return response()->json(['error' => 'Document not found'], 404);
    }
}
