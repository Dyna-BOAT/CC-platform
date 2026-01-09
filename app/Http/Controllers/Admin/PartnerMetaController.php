<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\KadrovskiPotencijal;
use App\Models\InostranstvoOpcija;
use App\Models\FleksibilnostPlacanjaOpcija;
use App\Models\PoslovniPartnerSubcategory;

class PartnerMetaController extends Controller
{
    public function index()
    {
        $kadrovski = KadrovskiPotencijal::orderBy('naziv')->get();
        $inostranstvo = InostranstvoOpcija::orderBy('naziv')->get();
        $fleksibilnost = FleksibilnostPlacanjaOpcija::orderBy('naziv')->get();
        $subcategories = PoslovniPartnerSubcategory::orderBy('naziv')->get();
        return view('admin.partners.meta', compact('kadrovski','inostranstvo','fleksibilnost','subcategories'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:kadrovski,inostranstvo,fleksibilnost,subcategory',
            'naziv' => 'required|string|max:255',
            'opis' => 'nullable|string|max:1000',
        ]);

        switch ($data['type']) {
            case 'kadrovski':
                KadrovskiPotencijal::create(['naziv' => $data['naziv'], 'opis' => $data['opis'] ?? null]);
                break;
            case 'inostranstvo':
                InostranstvoOpcija::create(['naziv' => $data['naziv'], 'opis' => $data['opis'] ?? null]);
                break;
            case 'fleksibilnost':
                FleksibilnostPlacanjaOpcija::create(['naziv' => $data['naziv'], 'opis' => $data['opis'] ?? null]);
                break;
            case 'subcategory':
                PoslovniPartnerSubcategory::create(['naziv' => $data['naziv'], 'opis' => $data['opis'] ?? null]);
                break;
        }

        return redirect()->route('admin.partners.meta.index')->with('status', 'Opcija dodata.');
    }

    public function destroy(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:kadrovski,inostranstvo,fleksibilnost,subcategory',
            'id' => 'required|integer',
        ]);

        $deleted = false;
        switch ($data['type']) {
            case 'kadrovski':
                $deleted = (bool) KadrovskiPotencijal::where('id', $data['id'])->delete();
                break;
            case 'inostranstvo':
                $deleted = (bool) InostranstvoOpcija::where('id', $data['id'])->delete();
                break;
            case 'fleksibilnost':
                $deleted = (bool) FleksibilnostPlacanjaOpcija::where('id', $data['id'])->delete();
                break;
            case 'subcategory':
                $deleted = (bool) PoslovniPartnerSubcategory::where('id', $data['id'])->delete();
                break;
        }

        return redirect()->route('admin.partners.meta.index')->with('status', $deleted ? 'Opcija obrisana.' : 'Opcija nije pronađena.');
    }
}
