<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\SituacijaIzlazna;
use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use App\Models\PoslovniPartner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class SituacijaIzlaznaController extends Controller
{
    public function index(Project $project, Request $request)
    {
        // Get investitor from project's ugovor investitora
        $ugovor = $project->ugovorInvestitora()->first();
        $investitor = $ugovor ? $ugovor->poslovniPartner : null;

        $query = SituacijaIzlazna::where('project_id', $project->id);

        // Fetch latest dinamika version items for this project to populate multi-select
        $latestVersion = DinamikaIzvodjenja::where('project_id', $project->id)
            ->orderBy('verzija_br', 'desc')
            ->value('verzija_br');

        $dinamikaItems = collect();
        if ($latestVersion) {
            $dinamikaItems = DinamikaIzvodjenja::where('project_id', $project->id)
                ->where('verzija_br', $latestVersion)
                ->orderBy('sifra')
                ->get(['id', 'sifra', 'sifra_ugovaranja', 'opis_radova']);
        }

        // Get kategorije samo iz ugovora
        $grupe = $ugovor ? $ugovor->grupeRadova()->get() : collect();
        
        // Izvuci unique vrste iz pivot table-a
        $vrste = [];
        $pozicije = [];
        if ($ugovor) {
            $pivot_data = DB::table('ugovor_investitor_grupa_radova')
                ->where('ugovor_investitor_id', $ugovor->id)
                ->distinct()
                ->pluck('vrsta_radova_id');
            
            if ($pivot_data->count() > 0) {
                $vrste = VrstaRadova::whereIn('id', $pivot_data)->get();
            }
            
            // Pozicije iz svih grupa u ugovoru
            $grupa_ids = $grupe->pluck('id')->toArray();
            if (count($grupa_ids) > 0) {
                // Pozicije su vezane za vrste radova, a vrste radova imaju grupu
                $vrsta_ids = VrstaRadova::whereIn('grupa_radova_id', $grupa_ids)->pluck('id')->toArray();
                if (count($vrsta_ids) > 0) {
                    $pozicije = PozicijaRadova::whereIn('vrsta_radova_id', $vrsta_ids)->get();
                }
            }
        }

        // Filter - samo po datumima od-do
        if ($request->filled('datum_od')) {
            $query->whereDate('datum', '>=', $request->datum_od);
        }

        if ($request->filled('datum_do')) {
            $query->whereDate('datum', '<=', $request->datum_do);
        }

        $situacije = $query->with(['investitor', 'grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
            ->orderBy('datum', 'desc')
            ->get();

        return view('situacija.izlazna.index', compact(
            'project',
            'situacije',
            'grupe',
            'vrste',
            'pozicije',
            'investitor',
            'dinamikaItems'
        ));
    }

    public function store(Project $project, Request $request)
    {
        // Get investitor from project's ugovor investitora
        $ugovor = $project->ugovorInvestitora()->first();
        $investitorId = $ugovor ? $ugovor->poslovni_partner_id : null;

        // Validate input
        $validated = $request->validate([
            'naziv' => 'required|string|max:255',
            'bar' => 'nullable|string|max:255',
            'datum' => 'nullable|date',
            'datum_izdavanja' => 'nullable|date',
            'datum_naplate' => 'nullable|date',
            'valuta' => 'nullable|string|max:10',
            'procenat_izvedenih_radova' => 'nullable|numeric',
            'opis' => 'nullable|string',
            'vrednost' => 'nullable|numeric',
            'grupa_radova_id' => 'nullable|integer',
            'vrsta_radova_id' => 'nullable|integer',
            'pozicija_radova_id' => 'nullable|integer',
            'dinamika_items' => 'nullable|array',
        ]);

        // Build payload from validated data
        $data = $validated;
        $data['project_id'] = $project->id;
        $data['investitor_id'] = $investitorId;

        // Remove presentation-only fields that are not DB columns
        if (array_key_exists('broj_projekta', $data)) {
            unset($data['broj_projekta']);
        }
        if (array_key_exists('dinamika_items', $data)) {
            // we'll handle linking dinamika items separately; remove from insert payload
            unset($data['dinamika_items']);
        }

        if ($request->hasFile('file')) {
            $data['file_path'] = $request->file('file')
                ->store('situacije', 'public');
        }

        SituacijaIzlazna::create($data);

        return back()->with('success', 'Izlazna situacija uspešno dodata.');
    }
}
