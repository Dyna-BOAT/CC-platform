<?php

namespace App\Http\Controllers;

use App\Models\SituacijaUlazna;
use App\Models\Project;
use App\Models\PlanUgovaranja;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SituacijaUlaznaController extends Controller
{
    public function index(Project $project)
    {
        $situacije = SituacijaUlazna::where('project_id', $project->id)
            ->with('project', 'grupaRadova', 'vrstaRadova', 'pozicijaRadova')->get();
        $projects = Project::all();

        $planUgovaranja = PlanUgovaranja::where('project_id', $project->id)
            ->with('grupaRadova', 'vrstaRadova', 'pozicijaRadova')->get();

        return view('situacija.ulazna.index', compact(
            'situacije',
            'projects',
            'planUgovaranja'
        ));
    }

    public function store(Project $project, Request $request)
    {
        $data = $request->validate([
            'naziv' => 'required|string|max:255',
            'opis' => 'nullable|string',
            'bar' => 'nullable|string|max:255',
            'grupa_radova_id' => 'nullable|exists:grupe_radova,id',
            'vrsta_radova_id' => 'nullable|exists:vrste_radova,id',
            'pozicija_radova_id' => 'nullable|exists:pozicije_radova,id',
            'file' => 'nullable|file|max:10240',
        ]);

        $data['project_id'] = $project->id;

        if ($request->hasFile('file')) {
            $data['file_path'] = $request->file('file')
                ->store('situacije', 'public');
        }

        SituacijaUlazna::create($data);

        return back()->with('success', 'Situacija uspešno dodata.');
    }
}
