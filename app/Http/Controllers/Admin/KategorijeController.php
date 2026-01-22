<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use Illuminate\Http\Request;
use App\Exports\KategorijeRadovaExport;
use Maatwebsite\Excel\Facades\Excel;

class KategorijeController extends Controller
{
    public function index()
    {
        return view('admin.kategorije.index_new', [
            'grupe' => GrupaRadova::orderBy('sifra')->get(),
            'vrste' => VrstaRadova::with('grupa')->orderBy('sifra')->get(),
            'pozicije' => PozicijaRadova::with('vrsta')->orderBy('sifra')->get(),
            'podpozicije' => PodpozicijaRadova::with(['vrsta', 'pozicija'])->orderBy('sifra')->get(),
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
        // dd($request);
        $data = $request->validate([
            'pozicija_radova_id' => 'required|exists:pozicija_radovas,id',
            'sifra' => 'nullable|string|max:10',
            'naziv' => 'required|string|max:255',
        ]);

        PodpozicijaRadova::create($data);

        return back()->with('success', 'Podpozicija radova je uspešno sačuvana.');
    }
    public function updateGrupa(Request $request, GrupaRadova $grupa)
    {
        $grupa->update($request->only(['sifra', 'naziv']));
        return back()->with('success', 'Grupa radova je ažurirana.');
    }

    public function updateVrsta(Request $request, VrstaRadova $vrsta)
    {
        $vrsta->update($request->only(['sifra', 'naziv', 'grupa_radova_id']));
        return back()->with('success', 'Vrsta radova je ažurirana.');
    }

    public function updatePozicija(Request $request, PozicijaRadova $pozicija)
    {
        $pozicija->update($request->only(['sifra', 'naziv', 'opis', 'vrsta_radova_id']));
        return back()->with('success', 'Pozicija radova je ažurirana.');
    }

    public function updatePodpozicija(Request $request, PodpozicijaRadova $podpozicija)
    {
        $podpozicija->update($request->only(['sifra', 'naziv', 'pozicija_radova_id']));
        return back()->with('success', 'Podpozicija radova je ažurirana.');
    }

    public function deleteGrupa(GrupaRadova $grupa)
    {
        $grupa->delete();
        return back()->with('success', 'Grupa radova je obrisana.');
    }

    public function deleteVrsta(VrstaRadova $vrsta)
    {
        $vrsta->delete();
        return back()->with('success', 'Vrsta radova je obrisana.');
    }

    public function deletePozicija(PozicijaRadova $pozicija)
    {
        $pozicija->delete();
        return back()->with('success', 'Pozicija radova je obrisana.');
    }

    public function deletePodpozicija(PodpozicijaRadova $podpozicija)
    {
        $podpozicija->delete();
        return back()->with('success', 'Podpozicija radova je obrisana.');
    }

    public function export()
    {
        return Excel::download(new KategorijeRadovaExport, 'kategorije_radova_' . date('Y-m-d') . '.xlsx');
    }
}
