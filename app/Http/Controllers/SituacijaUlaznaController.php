<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\SituacijaUlazna;
use App\Models\Project;
use App\Models\PlanUgovaranja;
use App\Models\PoslovniPartner;
use App\Models\SituacijaIzlazna;
use App\Models\UgovorPodizvodjac;
use App\Services\Finance\PsitUlaznaFakturaLookupService;
use App\Services\Finance\UlaznaFakturaUgovorOpcijeBuilder;
use App\Services\Finance\UlaznaFakturaUgovorPregledBuilder;
use App\Support\UlaznaFakturaUgovorRef;
use App\Models\AnexUgovorPodizvodjac;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SituacijaUlaznaController extends Controller
{
    public function index(Project $project, Request $request)
    {
        if ($request->all() !== []) {
            $data = $request;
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

        $query = SituacijaUlazna::where('project_id', $project->id)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'kooperant', 'ugovorPodizvodjac', 'anexUgovorPodizvodjac']);

        if ($request->filled('grupa')) {
            $query->where('grupa_radova_id', $request->grupa);
        }

        if ($request->filled('vrsta')) {
            $query->where('vrsta_radova_id', $request->vrsta);
        }

        if ($request->filled('pozicija')) {
            $query->where('pozicija_radova_id', $request->pozicija);
        }

        $filterKooperantId = null;
        if ($request->filled('kooperant')) {
            $filterKooperantId = (int) $request->kooperant;
        } elseif ($request->filled('kooperant_id')) {
            $filterKooperantId = (int) $request->kooperant_id;
        }

        if ($filterKooperantId && Schema::hasColumn('situacija_ulazna', 'kooperant_id')) {
            $query->where('kooperant_id', $filterKooperantId);
        } elseif ($filterKooperantId) {
            $kooperant = PoslovniPartner::find($filterKooperantId);
            if ($kooperant) {
                $query->where('kooperant', $kooperant->naziv);
            }
        }

        $filterUgovorRef = $request->filled('ugovor_ref') ? (string) $request->ugovor_ref : null;
        $parsedRef = UlaznaFakturaUgovorRef::parse($filterUgovorRef);
        if ($parsedRef !== null) {
            if ($parsedRef['type'] === 'a') {
                $query->where('anex_ugovor_podizvodjac_id', $parsedRef['id']);
            } else {
                $query->where('ugovor_podizvodjac_id', $parsedRef['id'])
                    ->whereNull('anex_ugovor_podizvodjac_id');
            }
        }

        if ($request->filled('datum')) {
            $query->whereDate('datum', $request->datum);
        }

        $situacije = $query
            ->orderByDesc('datum_izdavanja')
            ->orderByDesc('datum')
            ->orderByDesc('id')
            ->get();

        $pregledIsplata = app(UlaznaFakturaUgovorPregledBuilder::class)
            ->build($project, $filterKooperantId ?: null, $filterUgovorRef);

        $ugovorOpcije = app(UlaznaFakturaUgovorOpcijeBuilder::class)->build($project);

        $filterKooperantNaziv = null;
        if ($filterKooperantId) {
            $filterKooperantNaziv = PoslovniPartner::where('id', $filterKooperantId)->value('naziv');
        }

        return view('situacija.ulazna.index', compact(
            'project',
            'situacije',
            'grupe',
            'vrste',
            'pozicije',
            'kooperanti',
            'pregledIsplata',
            'ugovorOpcije',
            'filterKooperantId',
            'filterKooperantNaziv',
            'filterUgovorRef'
        ));
    }

    public function store(Project $project, Request $request)
    {
        $validated = $request->validate([
            'tip' => 'nullable|string|max:50',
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
            'kooperant_id' => 'nullable|integer',
            'ugovor_podizvodjac_id' => 'nullable|integer',
            'ugovor_ref' => 'nullable|string|max:32',
            'anex_ugovor_podizvodjac_id' => 'nullable|integer',
        ]);

        $data = $validated;
        unset($data['ugovor_ref']);
        $data['project_id'] = $project->id;

        $valuta = strtoupper(trim((string) ($data['valuta'] ?? '')));
        $data['valuta'] = in_array($valuta, ['RSD', 'EUR', 'USD'], true) ? $valuta : 'RSD';

        if (!empty($request->input('ugovor_ref'))) {
            $parsed = UlaznaFakturaUgovorRef::parse((string) $request->input('ugovor_ref'));
            if ($parsed !== null) {
                if ($parsed['type'] === 'a') {
                    $anex = AnexUgovorPodizvodjac::find($parsed['id']);
                    if ($anex) {
                        $data['anex_ugovor_podizvodjac_id'] = $anex->id;
                        $data['ugovor_podizvodjac_id'] = $anex->ugovor_podizvodjac_id;
                    }
                } else {
                    $data['ugovor_podizvodjac_id'] = $parsed['id'];
                    $data['anex_ugovor_podizvodjac_id'] = null;
                }
            }
        }

        // Ensure ugovor_podizvodjac matches selected kooperant (best-effort)
        if (!empty($data['ugovor_podizvodjac_id'])) {
            $q = UgovorPodizvodjac::where('id', (int) $data['ugovor_podizvodjac_id']);
            if (!empty($data['kooperant_id'])) {
                $q->where('poslovni_partner_id', (int) $data['kooperant_id']);
            }
            if (!$q->exists()) {
                $data['ugovor_podizvodjac_id'] = null;
                $data['anex_ugovor_podizvodjac_id'] = null;
            }
        }

        if (!Schema::hasColumn('situacija_ulazna', 'anex_ugovor_podizvodjac_id')) {
            unset($data['anex_ugovor_podizvodjac_id']);
        } elseif (!empty($data['anex_ugovor_podizvodjac_id'])) {
            $anex = AnexUgovorPodizvodjac::find((int) $data['anex_ugovor_podizvodjac_id']);
            if (!$anex || (int) ($data['ugovor_podizvodjac_id'] ?? 0) !== (int) $anex->ugovor_podizvodjac_id) {
                $data['anex_ugovor_podizvodjac_id'] = null;
            }
        }

        if ($request->hasFile('file')) {
            $data['file_path'] = $request->file('file')
                ->store('situacije', 'public');
        }

        SituacijaUlazna::create($data);

        return back()->with('success', 'Situacija uspešno dodata.');
    }
    public function listPsitInvoices(Project $project, Request $request, PsitUlaznaFakturaLookupService $lookup)
    {
        $validated = $request->validate([
            'kooperant_id' => 'required|integer|exists:poslovni_partners,id',
            'godina' => 'nullable|integer|min:2000|max:2100',
        ]);

        $partner = PoslovniPartner::query()->findOrFail((int) $validated['kooperant_id']);
        $godina = isset($validated['godina']) ? (int) $validated['godina'] : (int) date('Y');

        $items = [];
        $seen = [];

        $local = SituacijaUlazna::query()
            ->where('project_id', $project->id)
            ->where('kooperant_id', $partner->id)
            ->whereNotNull('bar')
            ->where('bar', '!=', '')
            ->orderByDesc('datum_izdavanja')
            ->orderByDesc('id')
            ->limit(30)
            ->get(['bar', 'naziv', 'datum_izdavanja', 'vrednost', 'valuta']);

        foreach ($local as $row) {
            $bar = trim((string) $row->bar);
            if ($bar === '' || isset($seen[$bar])) {
                continue;
            }
            $seen[$bar] = true;
            $label = $bar;
            if ($row->datum_izdavanja) {
                $label .= ' | ' . $row->datum_izdavanja->format('d.m.Y');
            }
            if ($row->vrednost !== null) {
                $label .= ' | ' . number_format((float) $row->vrednost, 2, ',', '.') . ' ' . ($row->valuta ?: 'RSD');
            }
            $label .= ' | portal';
            $items[] = ['bar' => $bar, 'label' => $label, 'source' => 'portal'];
        }

        $psit = $lookup->listExisting((string) $partner->naziv, $godina, (string) ($partner->pib ?? ''));
        if ($psit['ok'] ?? false) {
            foreach ($psit['items'] ?? [] as $item) {
                $bar = trim((string) ($item['bar'] ?? ''));
                if ($bar === '' || isset($seen[$bar])) {
                    continue;
                }
                $seen[$bar] = true;
                $items[] = $item;
            }
        }

        if ($items === [] && ! ($psit['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'message' => $psit['message'] ?? 'Nema faktura za prikaz.',
                'items' => [],
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'items' => $items,
            'godina' => $godina,
            'message' => $items === [] ? 'Nema postojećih faktura za ovog kooperanta i godinu.' : null,
        ]);
    }

    public function lookupPsit(Project $project, Request $request, PsitUlaznaFakturaLookupService $lookup)
    {
        $validated = $request->validate([
            'bar' => 'required|string|max:255',
            'kooperant_id' => 'required|integer|exists:poslovni_partners,id',
            'godina' => 'nullable|integer|min:2000|max:2100',
        ]);

        $partner = PoslovniPartner::query()->findOrFail((int) $validated['kooperant_id']);

        $result = $lookup->lookup(
            $project,
            (string) $validated['bar'],
            (string) $partner->naziv,
            isset($validated['godina']) ? (int) $validated['godina'] : null,
            (string) ($partner->pib ?? ''),
            (int) $partner->id
        );

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'message' => $result['message'] ?? 'Pretraga nije uspela.',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'data' => $result['data'] ?? [],
            'psit' => $result['psit'] ?? [],
        ]);
    }

    public function getKategorijeByKooperant(Project $project, $kooperantId)
    {
        $kooperant = PoslovniPartner::where('id', $kooperantId)->first();
        $plan = PlanUgovaranja::where('project_id', $project->id)
            ->where('kooperant', $kooperant->naziv)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
            ->get();
        
        $grupe = $plan->map(fn($p) => $p->grupaRadova)->filter()->unique('id')->values();
    
        $vrste = $plan->map(fn($p) => $p->vrstaRadova)->filter()->unique('id')->values();
    
        $pozicije = $plan->map(fn($p) => $p->pozicijaRadova)->filter()->unique('id')->values();
  
        return response()->json([
            'grupe' => $grupe,
            'vrste' => $vrste,
            'pozicije' => $pozicije
        ]);
    }

    /**
     * Return related situacija records (both ulazna and izlazna) by broj_projekta, tip and datum_izdavanja
     */
    public function related(Project $project, Request $request)
    {
        $request->validate([
            'broj_projekta' => 'required|string',
            'tip' => 'nullable|string',
            'datum_izdavanja' => 'nullable|date',
        ]);

        $broj = $request->input('broj_projekta');
        $tip = $request->input('tip');
        $datum = $request->input('datum_izdavanja');

        $ulaz = SituacijaUlazna::where('project_id', $project->id)
            ->related($broj, $tip, $datum)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'kooperant'])
            ->get();

        $izlaz = SituacijaIzlazna::where('project_id', $project->id)
            ->related($broj, $tip, $datum)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'investitor'])
            ->get();

         $merged = $ulaz->merge($izlaz)->sortBy('datum_izdavanja')->values();

        return response()->json($merged);
    }
}
