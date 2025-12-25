<?php

namespace App\Http\Controllers\Ponude;

use App\Http\Controllers\Controller;
use App\Models\ListaPonuda;
use App\Models\PoslovniPartner;
use App\Models\Tender;
use Illuminate\Http\Request;

class PretragaPonudaController extends Controller
{
    public function pretrazi(Request $request, $tenderID)
    {
        $query = ListaPonuda::where('tender_id', $tenderID)
            ->with('project', 'poslovniPartner', 'user', 'planUgovaranja', 'grupaRadova');

        if ($request->filled('partner')) {
            $query->whereHas('poslovniPartner', function ($q) use ($request) {
                $q->where('naziv', 'like', '%' . $request->partner . '%');
            });
        }

        if ($request->filled('grupa')) {
            $query->whereHas('grupaRadova', function ($q) use ($request) {
                $q->where('naziv', 'like', '%' . $request->grupa . '%')
                    ->orWhere('sifra', 'like', '%' . $request->grupa . '%');
            });
        }

        if ($request->filled('status')) {
            if ($request->status == 'prihvacen') {
                $query->where('finalna', 'yes');
            } elseif ($request->status == 'odbijen') {
                $query->where('ponuda_odbijena', 'da');
            }
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $ponude = $query->orderBy('created_at', 'desc') // sortiranje od najnovijih
            ->paginate(10);

        $poslovniPartneri = PoslovniPartner::all();
        $tender = Tender::where('id', $tenderID)->first();
        
        return view('ponuda.lista', compact('tender', 'ponude', 'poslovniPartneri'));
    }
}
