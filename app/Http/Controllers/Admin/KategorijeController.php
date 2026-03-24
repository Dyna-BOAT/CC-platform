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

    /**
     * Return next available `sifra` for a given category level.
     * Query params: level=grupa|vrsta|pozicija|podpozicija and parent id(s): grupa_id, vrsta_id, pozicija_id
     */
    public function nextSifra(Request $request)
    {
        $level = $request->query('level');

        if (!in_array($level, ['grupa', 'vrsta', 'pozicija', 'podpozicija'])) {
            return response()->json(['error' => 'Invalid level'], 400);
        }

        if ($level === 'grupa') {
            $sifre = GrupaRadova::pluck('sifra')->filter()->values()->all();
            $max = 0;
            foreach ($sifre as $s) {
                if (preg_match('/^(\d+)/', $s, $m)) {
                    $max = max($max, intval($m[1]));
                }
            }
            // return group as three-segment code to match other categories, e.g. "5.0.0."
            return response()->json(['sifra' => ($max + 1) . '.0.0.']);
        }

        if ($level === 'vrsta') {
            $grupaId = $request->query('grupa_id');
            if (!$grupaId) return response()->json(['error' => 'grupa_id required'], 400);
            $grupa = GrupaRadova::find($grupaId);
            if (!$grupa) return response()->json(['error' => 'grupa not found'], 404);
            $g = 0; if (preg_match('/^(\d+)/', $grupa->sifra, $m)) $g = intval($m[1]);

            $sifre = VrstaRadova::where('grupa_radova_id', $grupaId)->pluck('sifra')->filter()->values()->all();
            $max = 0;
            foreach ($sifre as $s) {
                if (preg_match('/^(?:\d+)\.(\d+)/', $s, $m)) {
                    $max = max($max, intval($m[1]));
                }
            }
            $next = $max + 1;
            return response()->json(['sifra' => "{$g}.{$next}.0."]);
        }

        if ($level === 'pozicija') {
            $vrstaId = $request->query('vrsta_id');
            if (!$vrstaId) return response()->json(['error' => 'vrsta_id required'], 400);
            $vrsta = VrstaRadova::find($vrstaId);
            if (!$vrsta) return response()->json(['error' => 'vrsta not found'], 404);
            $g = 0; $v = 0;
            if (preg_match('/^(\d+)\.(\d+)/', $vrsta->sifra, $m)) { $g = intval($m[1]); $v = intval($m[2]); }

            $sifre = PozicijaRadova::where('vrsta_radova_id', $vrstaId)->pluck('sifra')->filter()->values()->all();
            $max = 0;
            foreach ($sifre as $s) {
                if (preg_match('/^(?:\d+)\.(?:\d+)\.(\d+)/', $s, $m)) {
                    $max = max($max, intval($m[1]));
                }
            }
            $next = $max + 1;
            return response()->json(['sifra' => "{$g}.{$v}.{$next}."]);
        }

        // podpozicija
        $pozicijaId = $request->query('pozicija_id');
        if (!$pozicijaId) return response()->json(['error' => 'pozicija_id required'], 400);
        $poz = PozicijaRadova::find($pozicijaId);
        if (!$poz) return response()->json(['error' => 'pozicija not found'], 404);

        // derive base segments
        $parts = preg_split('/\./', trim($poz->sifra, '.'));
        $g = isset($parts[0]) ? intval($parts[0]) : 0;
        $v = isset($parts[1]) ? intval($parts[1]) : 0;
        $p = isset($parts[2]) ? intval($parts[2]) : 0;

        $sifre = PodpozicijaRadova::where('pozicija_radova_id', $pozicijaId)->pluck('sifra')->filter()->values()->all();
        $max = 0;
        foreach ($sifre as $s) {
            $pParts = preg_split('/\./', trim($s, '.'));
            if (isset($pParts[3]) && is_numeric($pParts[3])) {
                $max = max($max, intval($pParts[3]));
            }
        }
        $next = $max + 1;
        return response()->json(['sifra' => "{$g}.{$v}.{$p}.{$next}"]);
    }
}
