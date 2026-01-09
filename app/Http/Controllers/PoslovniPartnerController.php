<?php

namespace App\Http\Controllers;

use App\Models\PoslovniPartner;
use Illuminate\Http\Request;

class PoslovniPartnerController extends Controller
{
    public function index(Request $request)
    {
        $query = PoslovniPartner::with('updatedBy');

        // Search by name
        if ($request->filled('search')) {
            $query->where('naziv', 'like', '%' . $request->search . '%');
        }

        // Filter by type
        if ($request->filled('tip')) {
            $query->where('tip', $request->tip);
        }

        $partners = $query->orderBy('naziv', 'asc')->get();
        
        return view('partners.index', compact('partners'));
    }

    public function create()
    {
        return view('partners.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'naziv' => 'required|string|max:255|unique:poslovni_partners,naziv',
            'email' => 'nullable|email|max:255',
            'pib' => 'nullable|string|max:255',
            'identifikacioni_broj' => 'nullable|string|max:255',
            'mesto' => 'nullable|string|max:255',
            'drzava' => 'nullable|string|max:255',
            'tip' => 'required|in:investitor,podizvodjac,dobavljac',
        ]);

        $data = $request->all();
        $data['user_id'] = auth()->id();

        PoslovniPartner::create($data);

        return redirect()->route('partners.index')->with('success', 'Poslovni partner uspešno dodat!');
    }

    public function edit(PoslovniPartner $partner)
    {
        return view('partners.edit', compact('partner'));
    }

    public function update(Request $request, PoslovniPartner $partner)
    {
        $request->validate([
            'naziv' => 'required|string|max:255|unique:poslovni_partners,naziv,' . $partner->id,
            'email' => 'nullable|email|max:255',
            'pib' => 'nullable|string|max:255',
            'identifikacioni_broj' => 'nullable|string|max:255',
            'mesto' => 'nullable|string|max:255',
            'drzava' => 'nullable|string|max:255',
            'tip' => 'required|in:investitor,podizvodjac,dobavljac',
        ]);

        $data = $request->all();
        $data['user_id'] = auth()->id();

        $partner->update($data);

        return redirect()->route('partners.index')->with('success', 'Poslovni partner uspešno ažuriran!');
    }
    public function panel(PoslovniPartner $partner)
    {
        $partner->load([
            'kategorijeRadova.grupaRadova', 
            'kategorijeRadova.vrstaRadova', 
            'kategorijeRadova.pozicijaRadova', 
            'kategorijeRadova.podpozicijaRadova',
            'planUgovaranja',
            'ugovoriKooperant.planUgovaranja.project',
            'kontakti'
        ]);

        $ponudeStats = $partner->ponudeStatistika();
        $ugovoreniPeriod = $partner->ugovoreniPeriod();
        $ugovoriKooperanta = $partner->ugovoriKooperant()->with('planUgovaranja.project')->get();

        return view('partner.kartica', compact('partner', 'ponudeStats', 'ugovoreniPeriod', 'ugovoriKooperanta'));
    }


    public function dodajKontakt(Request $request, PoslovniPartner $partner)
    {
        $request->validate([
            'ime' => 'required|string|max:255',
            'prezime' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'telefon' => 'nullable|string|max:50',
            'pozicija' => 'nullable|string|max:255',
        ]);

        $partner->kontakti()->create($request->all());

        return redirect()->back()->with('success', 'Kontakt osoba uspešno dodata!');
    }
}
