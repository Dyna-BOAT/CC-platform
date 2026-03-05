<?php

namespace App\Http\Controllers;

use App\Models\PlanNabavka;
use App\Models\Project;
use App\Models\PlanNabavkaOffer;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\PlanNabavkaTemplateExport;
use App\Imports\PlanNabavkaImport;
use App\Models\PoslovniPartner;
use Illuminate\Support\Facades\Storage;

class PlanNabavkaController extends Controller
{

    public function showByProject(Request $request, $projectId)
    {
        $project = Project::findOrFail($projectId);
        // Do not load full rows here; the frontend will fetch minimal data for the first tab via AJAX
        $query = PlanNabavka::where('project_id', $projectId)
            ->select([
                'id',
                'grupa_radova',
                'pozicija',
                'jedinica_mere',
                'kolicina',
                'datum_isporuke',
                'datum_ugovaranja',
                'status',
                'napomena',
                'poslovni_partner_id',
            ]);
            // ->with(['partner:id,name']);
        // ->orderBy('pozicija')
        // ->paginate(10);
        // Optional filter: grupa radova (partial match)
        if ($request->filled('grupa')) {
            $query->where('grupa_radova', 'like', '%' . $request->input('grupa') . '%');
        }

        if ($request->filled('datum_isporuke_od')) {
            $query->whereDate('datum_isporuke', '>=', $request->input('datum_isporuke_od'));
        }
        if ($request->filled('datum_isporuke_do')) {
            $query->whereDate('datum_isporuke', '<=', $request->input('datum_isporuke_do'));
        }


        // Optional filter: status (exact match)
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $plans = $query
            ->orderBy('pozicija')
            ->paginate(10)
            ->appends($request->only(['grupa', 'status']));

        return view('nabavke.project', compact('plans', 'project', 'projectId'));
    }

    /**
     * Return minimal plan items for the given project (used by the first tab via AJAX)
     */
    public function items($projectId)
    {
        $items = PlanNabavka::where('project_id', $projectId)
            ->select([
                'id',
                'grupa_radova',
                'pozicija',
                'jedinica_mere',
                'kolicina',
                'datum_isporuke',
                'datum_ugovaranja',
                'status',
                'napomena',
                'poslovni_partner_id',
            ])
            // ->with(['partner:id,naziv'])
            // ->orderBy('pozicija_predmera')
            ->paginate(10);

        // transform paginated collection to minimal shape
        $items->getCollection()->transform(function ($item) {
            return [
                'id' => $item->id,
                'grupa_radova' => $item->grupa_radova,
                'pozicija' => $item->pozicija_predmera ?? $item->pozicija,
                'jedinica_mere' => $item->jedinica_mere,
                'kolicina' => $item->proverene_kolicine ?? $item->kolicina,
                'datum_isporuke' => $item->datum_isporuke,
                'datum_ugovaranja' => $item->datum_ugovaranja,
                'status' => $item->status,
                'napomena' => $item->napomena ?? $item->opis_materijala,
                'poslovni_partner_id' => $item->poslovni_partner_id,
                'poslovni_partner_name' => $item->poslovni_partner_id ? PoslovniPartner::find($item->poslovni_partner_id)->naziv : null,
            ];
        });

        return response()->json($items);
    }

    public function downloadTemplate($projectId)
    {
        $fileName = 'plan_nabavka_template_' . $projectId . '.xlsx';
        return Excel::download(new PlanNabavkaTemplateExport(), $fileName);
    }

    /**
     * Accept uploaded template file and store it for later import processing.
     */
    public function import(Request $request, $projectId)
    {
        $request->validate([
            'file' => 'required|file',
        ]);

        $file = $request->file('file');
        // dd($file);

        // store original upload
        // $path = $file->store("imports/plan_nabavka/{$projectId}");

        // import rows into DB
        try {
            $import = new PlanNabavkaImport($projectId);
            // pass the UploadedFile directly so the reader type can be detected
            Excel::import($import, $file);
        } catch (\Exception $e) {
            dd($e);
            return back()->with('error', 'Greška pri importu: ' . $e->getMessage());
        }

        return back()->with('success', 'Fajl je importovan.');
    }

    /**
     * Approve a plan item by assigning an already-approved offer to it and updating status.
     */
    public function approve(Request $request, PlanNabavka $plan)
    {
        // find an offer for this plan that is marked as approved (case-insensitive)
        $offer = PlanNabavkaOffer::where('plan_nabavka_id', $plan->id)
            ->whereRaw('LOWER(status) LIKE ?', ['%odobren%'])
            ->orderBy('id')
            ->first();

        if (! $offer) {
            return back()->with('error', 'Nema odobrene ponude za ovu stavku.');
        }

        // assign supplier/partner from the approved offer and update status
        $plan->poslovni_partner_id = $offer->poslovni_partner_id;
        $plan->status = 'Poruceno';
        $plan->save();

        return back()->with('success', 'Stavka je odobrena i dobavljač je dodeljen.');
    }
    public function updateItem(Request $request, PlanNabavka $plan)
    {
        $data = $request->validate([
            'grupa_radova'         => 'nullable|string|max:255',
            'pozicija'             => 'nullable|string|max:255',
            'pozicija_predmera'    => 'nullable|string|max:255',
            'jedinica_mere'        => 'nullable|string|max:50',
            'proverene_kolicine'   => 'nullable',
            'datum_isporuke'       => 'nullable|date',
            'datum_ugovaranja'     => 'nullable|date',
            'status'               => 'nullable|string|max:100',
            'napomena'             => 'nullable|string',
            'poslovni_partner_id'  => 'nullable|integer|exists:poslovni_partners,id',
        ]);

        // Normalize localized number strings (e.g. "1.234,56" -> "1234.56")
        if (!empty($data['proverene_kolicine']) && is_string($data['proverene_kolicine'])) {
            $v = $data['proverene_kolicine'];
            $v = str_replace("\xc2\xa0", '', $v); // non-breaking space
            $v = str_replace(' ', '', $v);
            $v = str_replace('.', '', $v);
            $v = str_replace(',', '.', $v);
            $data['proverene_kolicine'] = is_numeric($v) ? $v : null;
        }

        $plan->update($data);

        return response()->json([
            'success' => true,
            'plan'    => $plan->fresh(),
        ]);
    }
    public function index()
    {
        //
    }

    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        //
    }

    public function show(PlanNabavka $planNabavka)
    {
        //
    }

    public function edit(PlanNabavka $planNabavka)
    {
        //
    }

    public function update(Request $request, PlanNabavka $planNabavka)
    {
        //
    }

    public function destroy(PlanNabavka $planNabavka)
    {
        // Authorize: only admin role may delete (route also protected)
        $planNabavka->delete();

        return back()->with('success', 'Stavka je obrisana.');
    }
}
