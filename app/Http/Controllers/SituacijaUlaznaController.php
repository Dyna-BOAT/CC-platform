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
        if ($request->all() !== []) {
            $data = $request->validate([
                'naziv' => 'required|string|max:255',
                'opis' => 'nullable|string',
                'bar' => 'nullable|string|max:255',
                'datum' => 'nullable|date',

                'kooperant_id' => [
                    'required',
                    function ($attr, $value, $fail) use ($project) {
                        $exists = PlanUgovaranja::where('project_id', $project->id)
                            ->where('kooperant', $value)
                            ->exists();

                        if (! $exists) {
                            $fail('Izabrani kooperant nije nominovan u planu ugovaranja.');
                        }
                    }
                ],

                'grupa_radova_id' => 'nullable|exists:grupe_radova,id',
                'vrsta_radova_id' => 'nullable|exists:vrste_radova,id',
                'pozicija_radova_id' => 'nullable|exists:pozicije_radova,id',
                'file' => 'nullable|file|max:10240',
            ]);
        }
        $grupe = GrupaRadova::whereIn('id', function ($q) use ($project) {
            $q->select('grupa_radova_id')
                ->from('plan_ugovaranjas')
                ->where('project_id', $project->id)
                ->whereNotNull('grupa_radova_id');
        })->get();

        $vrste = VrstaRadova::whereIn('id', function ($q) use ($project) {
            $q->select('vrsta_radova_id')
                ->from('plan_ugovaranjas')
                ->where('project_id', $project->id)
                ->whereNotNull('vrsta_radova_id');
        })->get();

        $pozicije = PozicijaRadova::whereIn('id', function ($q) use ($project) {
            $q->select('pozicija_radova_id')
                ->from('plan_ugovaranjas')
                ->where('project_id', $project->id)
                ->whereNotNull('pozicija_radova_id');
        })->get();

        $kooperantiPU = PlanUgovaranja::where('project_id', $project->id)
            ->whereNotNull('kooperant')
            ->distinct()
            ->pluck('kooperant');
        $kooperanti = PoslovniPartner::whereIn('naziv', $kooperantiPU)->get();
        // dd($kooperanti);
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

        return view('situacija.ulazna.index', compact(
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
    public function getKategorijeByKooperant(Project $project, $kooperantId)
    {
        $kooperant = PoslovniPartner::where('id', $kooperantId)->first();
        $plan = PlanUgovaranja::where('project_id', $project->id)
            ->where('kooperant', $kooperant->naziv)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
            ->get();
        
        $grupe = $plan->map(fn($p) => $p->grupaRadova)->filter()->unique('id')->values();
        dd($grupe);
        $vrste = $plan->map(fn($p) => $p->vrstaRadova)->filter()->unique('id')->values();
        dd($vrste);
        $pozicije = $plan->map(fn($p) => $p->pozicijaRadova)->filter()->unique('id')->values();
        dd($pozicije);
        return response()->json([
            'grupe' => $grupe,
            'vrste' => $vrste,
            'pozicije' => $pozicije
        ]);
    }
}
