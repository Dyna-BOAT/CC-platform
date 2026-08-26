<?php

namespace App\Http\Controllers\Document;

use App\Exports\IzabraniIzvodjaciExport;
use App\Http\Controllers\Controller;
use App\Models\PoslovniPartner;
use App\Models\SubcontractorList;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class PoslovniPartneriController extends Controller
{
    public function index()
    {
        $partneri = PoslovniPartner::query()->visibleInLists()->get();

        return view('documents.nominovani_pi', compact('partneri'));
    }

    public function izabraniIzvodjaciExport(Request $request)
    {
        // SubcontractorList::create($request->all());
        $tip_projekta = $request->input('tip_projekta');
        $naziv_projekta = $request->input('naziv_projekta');
        $logo = $request->input('logo');

        $items = $request->input('items', []);
        $data = [];

        foreach ($items as $item) {
            $data[] = [
                $item['rednibroj'] ?? '',
                $item['name'] ?? '',
                $item['company'] ?? ''
            ];
        }
        // dd($data);
        return Excel::download(new IzabraniIzvodjaciExport(
            $data,
            $naziv_projekta,
            $tip_projekta,
            $logo
        ), 'izvodjaci.xlsx');
    }

    public function search(Request $request)
    {
        $query = $request->input('q', '');

        $partners = PoslovniPartner::query()
            ->with('kontakti')
            ->searchTermAutocomplete($query)
            ->select('id', 'naziv', 'email', 'drzava', 'pib', 'primarna_delatnost', 'tip')
            ->limit(5)
            ->get()
            ->map(function ($partner) {
                $emails = [];
                if ($partner->email) {
                    $emails[] = $partner->email;
                }
                foreach ($partner->kontakti as $kontakt) {
                    if ($kontakt->email) {
                        $emails[] = $kontakt->email;
                    }
                }
                // array_values: array_unique keeps gaps (e.g. partner email == kontakt email),
                // which JSON-encodes as an object — sendUpit JS then skips To/Cc (.length / .forEach).
                $partner->emails = array_values(array_unique(array_filter($emails)));
                return $partner;
            });
        return response()->json($partners);
    }
}
