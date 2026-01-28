<?php

namespace App\Http\Controllers;

use App\Models\PlanNabavka;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\PlanNabavkaTemplateExport;
use Illuminate\Support\Facades\Storage;

class PlanNabavkaController extends Controller
{

    public function showByProject($projectId)
    {
        $plans = PlanNabavka::with('tender', 'partner')
            ->where('project_id', $projectId)
            ->orderBy('pozicija_predmera')
            ->get();

        return view('nabavke.project', compact('plans', 'projectId'));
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
        $path = $file->store("imports/plan_nabavka/{$projectId}");

        return back()->with('success', 'Fajl je primljen i sačuvan: ' . $path);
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
