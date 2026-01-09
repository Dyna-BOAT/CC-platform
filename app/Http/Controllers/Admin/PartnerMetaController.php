<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\KadrovskiPotencijal;
use App\Models\InostranstvoOpcija;
use App\Models\FleksibilnostPlacanjaOpcija;

class PartnerMetaController extends Controller
{
    public function index()
    {
        $kadrovski = KadrovskiPotencijal::orderBy('naziv')->get();
        $inostranstvo = InostranstvoOpcija::orderBy('naziv')->get();
        $fleksibilnost = FleksibilnostPlacanjaOpcija::orderBy('naziv')->get();
        return view('admin.partners.meta', compact('kadrovski','inostranstvo','fleksibilnost'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:kadrovski,inostranstvo,fleksibilnost',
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
        }

        return redirect()->route('admin.partners.meta.index')->with('status', 'Opcija dodata.');
    }

    public function destroy(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:kadrovski,inostranstvo,fleksibilnost',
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
        }

        return redirect()->route('admin.partners.meta.index')->with('status', $deleted ? 'Opcija obrisana.' : 'Opcija nije pronađena.');
    }
}
