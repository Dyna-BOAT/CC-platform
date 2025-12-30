<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\SituacijaUlazna;
use App\Models\Project;
use App\Models\PlanUgovaranja;
use App\Models\PoslovniPartner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SituacijaUlaznaController extends Controller
{
    public function index(Project $project, Request $request)
    {
        $grupe = GrupaRadova::all();

        $vrste = VrstaRadova::all();

        $pozicije = PozicijaRadova::all();

        // Kooperanti iz plana ugovaranja
        $kooperanti = PoslovniPartner::whereIn('id', function ($q) use ($project) {
            $q->select('kooperant')
                ->from('plan_ugovaranjas')
                ->where('project_id', $project->id);
        })->get();

        // Situacije (sa filterima)
        $query = SituacijaUlazna::where('project_id', $project->id)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'kooperant']);

        if ($request->filled('grupa')) {
            $query->where('grupa_radova_id', $request->grupa);
        }

        if ($request->filled('vrsta')) {
            $query->where('vrsta_radova_id', $request->vrsta);
        }

        if ($request->filled('pozicija')) {
            $query->where('pozicija_radova_id', $request->pozicija);
        }

        if ($request->filled('kooperant')) {
            $query->where('kooperant_id', $request->kooperant);
        }

        if ($request->filled('datum')) {
            $query->whereDate('datum', $request->datum);
        }

        // $situacije = $query->orderBy('datum', 'desc')->get();
        $situacije = $query->get();

        return view('situacije.ulazne.index', compact(
            'project',
            'situacije',
            'grupe',
            'vrste',
            'pozicije',
            'kooperanti'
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
