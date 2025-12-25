<?php

namespace App\Http\Controllers;

use App\Models\PoslovniPartner;
use Illuminate\Http\Request;

class PoslovniPartnerController extends Controller
{
    public function index()
    {
        $partners = PoslovniPartner::all();
        return view('partners.index', compact('partners'));
    }

    public function create()
    {
        return view('partners.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'naziv' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'pib' => 'nullable|string|max:255',
            'identifikacioni_broj' => 'nullable|string|max:255',
            'mesto' => 'nullable|string|max:255',
            'drzava' => 'nullable|string|max:255',
            'tip' => 'required|in:investitor,podizvodjac,dobavljac',
        ]);

        PoslovniPartner::create($request->all());

        return redirect()->route('partners.index')->with('success', 'Poslovni partner uspešno dodat!');
    }
    public function panel(PoslovniPartner $partner)
    {
        $partner->load([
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
