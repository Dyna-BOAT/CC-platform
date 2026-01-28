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

        $plans = PlanNabavka::with('tender', 'partner')
            ->where('project_id', $projectId)
            // ->orderBy('pozicija_predmera')
            ->get();

        return view('nabavke.project', compact('plans', 'project', 'projectId'));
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
