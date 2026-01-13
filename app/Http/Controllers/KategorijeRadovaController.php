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

    public function searchPozicije($vrstaId, Request $request)
    {
        $pozicije = PozicijaRadova::where('vrsta_radova_id', $vrstaId)
            ->orderBy('naziv')
            ->get();

        return response()->json($pozicije);
    }

    public function searchPodpozicije($pozicijaId, Request $request)
    {
        $podpozicije = PodpozicijaRadova::where('pozicija_radova_id', $pozicijaId)
            ->orderBy('naziv')
            ->get();

        return response()->json($podpozicije);
    }
}
