<?php

namespace App\Http\Controllers\Ponude;

use App\Http\Controllers\Controller;
use App\Models\Kategorije\GrupaRadova;
use App\Models\ListaPonuda;
use App\Models\PoslovniPartner;
use App\Models\Tender;
use App\Services\Ponude\UlaznePonudeListaSyncService;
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

        // Prefer ID filters (from JS autocomplete) over text filters
        if ($request->filled('grupa_radova_id')) {
            $gid = $request->input('grupa_radova_id');
            $query->where(function ($qq) use ($gid) {
                $qq->where('grupa_radova_id', $gid)
                    ->orWhereHas('grupeRadova', function ($q) use ($gid) {
                        $q->where('grupa_radovas.id', $gid);
                    });
            });
        } elseif ($request->filled('grupa')) {
            $query->whereHas('grupaRadova', function ($q) use ($request) {
                $q->where('naziv', 'like', '%' . $request->grupa . '%')
                    ->orWhere('sifra', 'like', '%' . $request->grupa . '%');
            });
        }

        if ($request->filled('vrsta_radova_id')) {
            $vid = $request->input('vrsta_radova_id');
            $query->whereHas('vrstaRadova', function ($q) use ($vid) {
                $q->where('vrsta_radovas.id', $vid);
            });
        }

        if ($request->filled('pozicija_radova_id')) {
            $pid = $request->input('pozicija_radova_id');
            $query->whereHas('pozicijaRadova', function ($q) use ($pid) {
                $q->where('pozicija_radovas.id', $pid);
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

        // Filter po korisniku koji je poslao upit
        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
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
        $grupeRadova = GrupaRadova::all();
        $tender = Tender::where('id', $tenderID)->first();

        // Korisnici koji su slali upite za ovaj tender (za filter "Poslao")
        $posiljaoci = \App\Models\User::whereIn('id', function ($q) use ($tenderID) {
                $q->select('user_id')
                    ->from('lista_ponudas')
                    ->where('tender_id', $tenderID)
                    ->whereNotNull('user_id');
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $importPreview = null;
        try {
            $importPreview = app(UlaznePonudeListaSyncService::class)->preview($tender);
        } catch (\Throwable $e) {
            \Log::warning('Ulazne ponude preview failed', ['tender_id' => $tenderID, 'error' => $e->getMessage()]);
        }

        return view('ponuda.lista', compact('tender', 'ponude', 'poslovniPartneri', 'grupeRadova', 'posiljaoci', 'importPreview'));
    }
}
