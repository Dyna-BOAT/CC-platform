<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use Illuminate\Http\Request;

class KategorijeController extends Controller
{
    public function index()
    {
        return view('admin.kategorije.index', [
            'grupe' => GrupaRadova::all(),
            'vrste' => VrstaRadova::with('grupa')->get(),
            'pozicije' => PozicijaRadova::with('vrsta')->get(),
            'podpozicije' => PodpozicijaRadova::with(['vrsta', 'pozicija'])->get(),
        ]);
    }

    public function storeGrupa(Request $request)
    {
        GrupaRadova::create($request->validate([
            'naziv' => 'required',
            'sifra' => 'required',
            'opis' => 'nullable',
        ]));

        return back();
    }

    public function storeVrsta(Request $request)
    {
        $data = $request->validate([
            'grupa_radova_id' => 'required',
            'naziv' => 'required',
            'sifra' => 'required',
            'opis' => 'nullable',
        ]);

        VrstaRadova::create($data);

        return back();
    }
    public function storePozicija(Request $request)
    {
        // dd($request);
        $data = $request->validate([
            'vrsta_radova_id' => 'required|exists:vrsta_radovas,id',
            'sifra' => 'nullable|string|max:10',
            'naziv' => 'required|string|max:255',
            'opis' => 'nullable|string',
            'jedinica_mere' => 'nullable|string|max:50', // po potrebi required
        ]);

        // dd($data);

        PozicijaRadova::create($data);

        return back()->with('success', 'Pozicija radova je uspešno sačuvana.');
    }

    public function storePodpozicija(Request $request)
    {
        dd($request);
        $data = $request->validate([
            'vrsta_radova_id' => 'required|exists:vrsta_radovas,id',
            'pozicija_radova_id' => 'required|exists:pozicija_radovas,id',
            'sifra' => 'nullable|string|max:10',
            'naziv' => 'required|string|max:255',
        ]);

        PodpozicijaRadova::create($data);

        return back()->with('success', 'Podpozicija radova je uspešno sačuvana.');
    }
}
