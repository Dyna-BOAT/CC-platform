<?php

namespace App\Http\Controllers;

use App\Models\SituacijaUlazna;
use App\Models\Project;
use App\Models\PlanUgovaranja;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SituacijaUlaznaController extends Controller
{
    public function index()
    {
        $situacije = SituacijaUlazna::with('project', 'grupaRadova', 'vrstaRadova', 'pozicijaRadova')->get();
        $projects = Project::all();
        $planUgovaranja = PlanUgovaranja::with('grupaRadova', 'vrstaRadova', 'pozicijaRadova')->get();

        return view('situacija.ulazna.index', compact('situacije', 'projects', 'planUgovaranja'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'naziv' => 'required|string|max:255',
            'opis' => 'nullable|string',
            'bar' => 'nullable|string|max:255',
            'project_id' => 'required|exists:projects,id',
            'grupa_radova_id' => 'nullable|exists:grupe_radova,id',
            'vrsta_radova_id' => 'nullable|exists:vrste_radova,id',
            'pozicija_radova_id' => 'nullable|exists:pozicije_radova,id',
            'file' => 'nullable|file|max:10240', // 10MB max
        ]);

        if($request->hasFile('file')) {
            $file = $request->file('file');
            $path = $file->store('situacije', 'public');
            $data['file_path'] = $path;
        }

        SituacijaUlazna::create($data);

        return redirect()->back()->with('success', 'Situacija uspešno dodata!');
    }
}
