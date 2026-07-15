<?php

namespace App\Services\Ponude;

use App\Models\ListaPonuda;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ListaPonudaSearchService
{
    /**
     * @param  Builder<ListaPonuda>|ListaPonuda  $query
     */
    public function apply(Builder $query, Request $request): Builder
    {
        if ($request->filled('partner')) {
            $term = $request->partner;
            $query->where(function ($qq) use ($term) {
                $qq->whereHas('poslovniPartner', function ($q) use ($term) {
                    $q->where('naziv', 'like', '%' . $term . '%');
                })->orWhere('naziv_ponudjaca', 'like', '%' . $term . '%');
            });
        }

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

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }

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

        if ($request->filled('email_status')) {
            if ($request->input('email_status') === 'nepoznato') {
                $query->whereNull('email_status');
            } else {
                $query->where('email_status', $request->input('email_status'));
            }
        }

        return $query;
    }
}
