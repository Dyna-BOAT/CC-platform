<?php

namespace App\Http\Controllers\Document;

use App\Exports\IzabraniIzvodjaciExport;
use App\Http\Controllers\Controller;
use App\Models\PoslovniPartner;
use App\Models\SubcontractorList;
use App\Services\Partners\PartnerContactSearch;
use App\Services\Ponude\PredlozeniPartneriService;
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

    public function search(Request $request, PartnerContactSearch $search)
    {
        return response()->json($search->forMail((string) $request->input('q', ''), 5));
    }

    public function suggestions(Request $request, PredlozeniPartneriService $service)
    {
        $grupaId = $request->filled('grupa_radova_id')
            ? (int) $request->input('grupa_radova_id')
            : null;
        $vrstaIds = (array) $request->input('vrste_radova_id', []);
        $pozicijaIds = (array) $request->input('pozicije_radova_id', []);
        $limit = (int) $request->input('limit', PredlozeniPartneriService::LIMIT_DEFAULT);
        $drzava = trim((string) $request->input('drzava', ''));

        return response()->json(
            $service->suggestionPayload(
                $grupaId,
                $vrstaIds,
                $pozicijaIds,
                $limit,
                $drzava !== '' ? $drzava : null
            )
        );
    }
}
