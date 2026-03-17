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
            ->with('project', 'poslovniPartner', 'user', 'planUgovaranja', 'grupaRadova', 'grupeRadova');

        if ($request->filled('partner')) {
            $term = $request->partner;
            $query->where(function ($qq) use ($term) {
                $qq->whereHas('poslovniPartner', function ($q) use ($term) {
                    $q->where('naziv', 'like', '%' . $term . '%');
                })->orWhere('naziv_ponudjaca', 'like', '%' . $term . '%');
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

        // Filter by type (materijal / rad i materijal / rad)
        if ($request->filled('filter_type')) {
            $type = $request->filter_type;
            if ($type === 'materijal') {
                $query->where('materijal', true);
            } elseif ($type === 'radimaterijal') {
                $query->where('radimaterijal', true);
            } elseif ($type === 'rad') {
                $query->where('rad', true);
            }
        }

        $ponude = $query->orderBy('created_at', 'desc') // sortiranje od najnovijih
            ->paginate(10);

        // Preserve filters in pagination links
        $ponude->appends($request->except('page'));

        $poslovniPartneri = PoslovniPartner::all();
        $tender = Tender::where('id', $tenderID)->first();
        
        return view('ponuda.lista', compact('tender', 'ponude', 'poslovniPartneri'));
    }
}
