<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use Illuminate\Http\Request;
use App\Exports\KategorijeRadovaExport;
use App\Services\Kategorije\KategorijaNextSifraService;
use Maatwebsite\Excel\Facades\Excel;

class KategorijeController extends Controller
{
    public function spisak()
    {
        $grupe = GrupaRadova::orderBy('sifra')->orderBy('naziv')->get();
        $vrsteByGrupa = VrstaRadova::orderBy('sifra')->orderBy('naziv')->get()->groupBy('grupa_radova_id');
        $pozicijeByVrsta = PozicijaRadova::orderBy('sifra')->orderBy('naziv')->get()->groupBy('vrsta_radova_id');
        $podpozicijeByPozicija = PodpozicijaRadova::orderBy('sifra')->orderBy('naziv')->get()->groupBy('pozicija_radova_id');

        return view('admin.kategorije.spisak', compact(
            'grupe',
            'vrsteByGrupa',
            'pozicijeByVrsta',
            'podpozicijeByPozicija'
        ));
    }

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
        $data = $request->validate([
            'naziv' => 'required|string',
            'sifra' => 'required|string',
            'opis' => 'nullable',
        ]);

        // Normalize sifra (remove trailing dots)
        $data['sifra'] = rtrim($data['sifra'], '.');

        // Prevent duplicate `sifra` at application level
        if (GrupaRadova::where('sifra', $data['sifra'])->exists()) {
            return back()->withErrors(['sifra' => 'Šifra već postoji.'])->withInput();
        }

        try {
            GrupaRadova::create($data);
        } catch (\Illuminate\Database\QueryException $e) {
            // 1062 = duplicate entry
            if (isset($e->errorInfo[1]) && $e->errorInfo[1] == 1062) {
                return back()->withErrors(['db' => 'Neuspeh: duplikat šifre (already exists).'])->withInput();
            }
            throw $e;
        }

        return back()->with('success', 'Grupa radova je uspešno sačuvana.');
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

        $pozicija = PozicijaRadova::query()->findOrFail($data['pozicija_radova_id']);
        $data['vrsta_radova_id'] = $pozicija->vrsta_radova_id;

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
        try {
            $grupa->delete();
        } catch (\Throwable $e) {
            return back()->with('error', 'Grupa se ne može obrisati (postoje vezane vrste ili drugi zapisi).');
        }

        return back()->with('success', 'Grupa radova je obrisana.');
    }

    public function deleteVrsta(VrstaRadova $vrsta)
    {
        try {
            $vrsta->delete();
        } catch (\Throwable $e) {
            return back()->with('error', 'Vrsta se ne može obrisati (postoje vezane pozicije ili drugi zapisi).');
        }

        return back()->with('success', 'Vrsta radova je obrisana.');
    }

    public function deletePozicija(PozicijaRadova $pozicija)
    {
        try {
            $pozicija->delete();
        } catch (\Throwable $e) {
            return back()->with('error', 'Pozicija se ne može obrisati (postoje vezani zapisi).');
        }

        return back()->with('success', 'Pozicija radova je obrisana.');
    }

    public function deletePodpozicija(PodpozicijaRadova $podpozicija)
    {
        try {
            $podpozicija->delete();
        } catch (\Throwable $e) {
            return back()->with('error', 'Podpozicija se ne može obrisati (postoje vezani zapisi).');
        }

        return back()->with('success', 'Podpozicija radova je obrisana.');
    }

    public function export()
    {
        return Excel::download(new KategorijeRadovaExport, 'kategorije_radova_' . date('Y-m-d') . '.xlsx');
    }

    /**
     * Return next available `sifra` for a given category level.
     * Query params: level=grupa|vrsta|pozicija|podpozicija and parent id(s): grupa_id, vrsta_id, pozicija_id
     */
    public function nextSifra(Request $request, KategorijaNextSifraService $nextSifra)
    {
        $level = (string) $request->query('level');

        if (! in_array($level, ['grupa', 'vrsta', 'pozicija', 'podpozicija'], true)) {
            return response()->json(['error' => 'Invalid level'], 400);
        }

        try {
            $sifra = $nextSifra->next(
                $level,
                $request->query('grupa_id') ? (int) $request->query('grupa_id') : null,
                $request->query('vrsta_id') ? (int) $request->query('vrsta_id') : null,
                $request->query('pozicija_id') ? (int) $request->query('pozicija_id') : null,
            );
        } catch (\InvalidArgumentException $e) {
            $msg = $e->getMessage();
            $status = str_contains($msg, 'required') ? 400 : 404;

            return response()->json(['error' => $msg], $status);
        }

        return response()->json(['sifra' => $sifra]);
    }
}
