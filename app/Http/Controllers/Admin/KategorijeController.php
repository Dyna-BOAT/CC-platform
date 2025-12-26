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

    VrstaRadova::create([
        'grupa_radova_id' => 7,
        'naziv' => 'Projekat Arhitektura',
        'sifra' => '1.0.',
        'opis' => null
    ]);
            // $data = $request->validate([
        //     'grupa_radova_id' => 'required',
        //     'naziv' => 'required',
        //     'opis' => 'nullable',
        //     'sifra' => 'required',
        // ]);
 
        // VrstaRadova::create($data);
        return back();
    }

    public function storePozicija(Request $request)
    {
        PozicijaRadova::create($request->validate([
            'vrsta_radova_id' => 'required',
            'sifra' => 'nullable',
            'opis' => 'required',
            'jedinica_mere' => 'required',
        ]));

        return back();
    }

    public function storePodpozicija(Request $request)
    {
        PodpozicijaRadova::create($request->validate([
            'vrsta_radova_id' => 'required',
            'pozicija_radova_id' => 'required',
            'sifra' => 'nullable',
            'naziv' => 'required',
        ]));

        return back();
    }
}
