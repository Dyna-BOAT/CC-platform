<?php

namespace App\Http\Controllers;

use App\Models\PoslovniPartner;
use Illuminate\Http\Request;

class PoslovniPartnerController extends Controller
{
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
