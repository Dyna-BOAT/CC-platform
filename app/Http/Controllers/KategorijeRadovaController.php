<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use Illuminate\Http\Request;

class KategorijeRadovaController extends Controller
{
    public function searchGrupa(Request $request)
    {
        $q = $request->query('q');
        $grupe = GrupaRadova::where('naziv', 'like', "%$q%")->get();
        return response()->json($grupe);
    }

    public function searchVrsteByGrupa($grupaId, Request $request)
    {
        $q = $request->query('q');
        $vrste = VrstaRadova::where('grupa_radova_id', $grupaId)
            ->where('naziv', 'like', "%$q%")
            ->get();
        return response()->json($vrste);
    }

    public function searchPozicije(Request $request)
    {
        $q = $request->query('q');
        $vrste = $request->query('vrste'); // ids, npr. "3,4"
        $vrsteIds = explode(',', $vrste);

        $pozicije = PozicijaRadova::whereIn('vrsta_radova_id', $vrsteIds)
            ->where(function ($query) use ($q) {
                $query->where('opis', 'like', "%$q%")
                    ->orWhere('sifra', 'like', "%$q%");
            })->get();

        return response()->json($pozicije);
    }

    public function searchPodpozicije(Request $request)
    {
        $pozicijaId = $request->query('pozicija_id');
        
        $podpozicije = PodpozicijaRadova::where('pozicija_radova_id', $pozicijaId)->get();

        return response()->json($podpozicije);
    }
}
