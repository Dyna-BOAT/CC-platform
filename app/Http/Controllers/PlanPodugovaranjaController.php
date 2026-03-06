<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\PodugovaranjeDocument;
use App\Models\PlanUgovaranja;
use App\Models\PlanUgovaranjaFile;
use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class PlanPodugovaranjaController extends Controller
{
    public function index(Request $request, $projectId)
    {
        $project = Project::findOrFail($projectId);
        $documents = PodugovaranjeDocument::where('project_id', $projectId)->orderBy('created_at', 'desc')->get();

        // find latest dinamika version
        $latestVersion = DinamikaIzvodjenja::where('project_id', $projectId)->max('verzija_br');
        if ($latestVersion && $latestVersion > 0) {
            $query = DinamikaIzvodjenja::where('project_id', $projectId)->where('verzija_br', $latestVersion)->orderBy('pocetak_ir');
        } else {
            $query = DinamikaIzvodjenja::where('project_id', $projectId)->orderBy('pocetak_ir');
        }

        // exclude already linked dinamika stavke for this project's uploaded documents
        $linkedIds = DB::table('podugovaranja_dinamika')
            ->join('podugovaranja_documents', 'podugovaranja_dinamika.document_id', '=', 'podugovaranja_documents.id')
            ->where('podugovaranja_documents.project_id', $projectId)
            ->pluck('podugovaranja_dinamika.dinamika_stavka_id')
            ->unique()
            ->filter()
            ->values()
            ->all();

        if (!empty($linkedIds)) {
            $query->whereNotIn('id', $linkedIds);
        }

        $dinamikaStavke = $query->get();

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

        $doc = PodugovaranjeDocument::create([
            'project_id' => $projectId,
            'supplier_id' => $request->input('supplier_id'),
            'user_id' => $request->user() ? $request->user()->id : null,
            'type' => $request->input('type'),
            'original_name' => $file->getClientOriginalName(),
            'path' => $path,
            'storage_disk' => $disk,
            'version' => $request->input('version', 1),
        ]);

        // attach to PlanUgovaranja if plan_id provided
        $planId = $request->input('plan_id');
        if ($planId) {
            try {
                $plan = PlanUgovaranja::find($planId);
                if ($plan) {
                    PlanUgovaranjaFile::create([
                        'plan_ugovaranja_id' => $plan->id,
                        'type' => $request->input('type') ?? 'ugovor',
                        'filename' => $path,
                        'google_file_id' => null,
                    ]);
                }
            } catch (\Throwable $e) {
                // ignore non-fatal
            }
        }

        return response()->json(['success' => true, 'document_id' => $doc->id, 'path' => Storage::disk($disk)->url($path)]);
    }

    public function tag(Request $request, $projectId)
    {
        $request->validate([
            'document_id' => 'required|integer|exists:podugovaranja_documents,id',
            'dinamika_ids' => 'required|array',
            'dinamika_ids.*' => 'integer'
        ]);

        $doc = PodugovaranjeDocument::findOrFail($request->input('document_id'));
        $doc->dinamika()->sync($request->input('dinamika_ids'));

        return response()->json(['success' => true]);
    }
}
