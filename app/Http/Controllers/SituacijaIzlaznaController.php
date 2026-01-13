<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\SituacijaIzlazna;
use App\Models\Project;
use App\Models\PoslovniPartner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SituacijaIzlaznaController extends Controller
{
    public function index(Project $project, Request $request)
    {
        $query = SituacijaIzlazna::where('project_id', $project->id);

        $grupe = GrupaRadova::all();
        $vrste = VrstaRadova::all();
        $pozicije = PozicijaRadova::all();
        
        // Investitori iz poslovnih partnera
        $investitori = PoslovniPartner::all();

        // Filter
        if ($request->filled('grupa')) {
            $query->where('grupa_radova_id', $request->grupa);
        }

        if ($request->filled('vrsta')) {
            $query->where('vrsta_radova_id', $request->vrsta);
        }

        if ($request->filled('pozicija')) {
            $query->where('pozicija_radova_id', $request->pozicija);
        }

        if ($request->filled('investitor')) {
            $query->where('investitor_id', $request->investitor);
        }

        if ($request->filled('datum')) {
            $query->whereDate('datum', $request->datum);
        }

        $situacije = $query->with(['investitor', 'grupaRadova', 'vrstaRadova', 'pozicijaRadova'])->get();

        return view('situacija.izlazna.index', compact(
            'project',
            'situacije',
            'grupe',
            'vrste',
            'pozicije',
            'investitori'
        ));
    }

    public function store(Project $project, Request $request)
    {
        $data = $request->all();

        $data['project_id'] = $project->id;

        if ($request->hasFile('file')) {
            $data['file_path'] = $request->file('file')
                ->store('situacije', 'public');
        }

        SituacijaIzlazna::create($data);

        return back()->with('success', 'Izlazna situacija uspešno dodata.');
    }
}
