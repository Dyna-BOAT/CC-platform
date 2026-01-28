<?php

namespace App\Http\Controllers;

use App\Models\PlanNabavka;
use App\Models\Project;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\PlanNabavkaTemplateExport;
use App\Imports\PlanNabavkaImport;
use Illuminate\Support\Facades\Storage;

class PlanNabavkaController extends Controller
{

    public function showByProject($projectId)
    {
        $project = Project::findOrFail($projectId);
        // Do not load full rows here; the frontend will fetch minimal data for the first tab via AJAX
        $plans = PlanNabavka::where('project_id', $projectId)
        ->select([
            'id',
            'grupa_radova',
            'pozicija_predmera',
            'pozicija',
            'jedinica_mere',
            'proverene_kolicine',
            'kolicina',
            'datum_isporuke',
            'datum_ugovaranja',
            'status',
            'napomena',
            'poslovni_partner_id',
        ])
        ->with(['partner:id,name'])
        ->orderBy('pozicija_predmera')
        ->get();

        return view('nabavke.project', compact('plans', 'project', 'projectId'));
    }

    /**
     * Return minimal plan items for the given project (used by the first tab via AJAX)
     */
    public function items($projectId)
    {
        $items = PlanNabavka::where('project_id', $projectId)
            ->select([
                'id',
                'grupa_radova',
                'pozicija_predmera',
                'pozicija',
                'jedinica_mere',
                'proverene_kolicine',
                'kolicina',
                'datum_isporuke',
                'datum_ugovaranja',
                'status',
                'napomena',
                'poslovni_partner_id',
            ])
            ->with(['partner:id,name'])
            ->orderBy('pozicija_predmera')
            ->get()
            ->map(function ($item) {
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
                    'poslovni_partner_name' => $item->partner?->name,
                ];
            });

        return response()->json($items);
    }

    public function downloadTemplate($projectId)
    {
        $fileName = 'plan_nabavka_template_' . $projectId . '.xlsx';
        return Excel::download(new PlanNabavkaTemplateExport(), $fileName);
    }

    /**
     * Accept uploaded template file and store it for later import processing.
     */
    public function import(Request $request, $projectId)
    {
        $request->validate([
            'file' => 'required|file',
        ]);
        
        $file = $request->file('file');
        // dd($file);

        // store original upload
        // $path = $file->store("imports/plan_nabavka/{$projectId}");

        // import rows into DB
        try {
            $import = new PlanNabavkaImport($projectId);
            // pass the UploadedFile directly so the reader type can be detected
            Excel::import($import, $file);
        } catch (\Exception $e) {
            dd($e);
            return back()->with('error', 'Greška pri importu: ' . $e->getMessage());
        }

        return back()->with('success', 'Fajl je importovan.');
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

    public function update(Request $request, PlanNabavka $planNabavka)
    {
        //
    }

    public function destroy(PlanNabavka $planNabavka)
    {
        //
    }
}
