<?php

namespace App\Http\Controllers;

use App\Imports\PlaceniMaterijaliImport;
use App\Models\PlaceniMaterijalImport as PlaceniMaterijalImportModel;
use App\Models\PlaceniMaterijalStavka;
use App\Models\Project;
use App\Services\Nabavke\PlaceniMaterijalAnalitikaService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class PlaceniMaterijaliController extends Controller
{
    private const ALLOWED_ROLES = [
        'admin',
        'superadmin',
        'Direktor',
        'direktor',
        'Koordinator projekta',
        'Rukovodilac službe nabavke',
        'Rukovodilac sluzbe nabavke',
        'Referent službe nabavke',
        'Referent sluzbe nabavke',
        'Menadžer gradilišne dokumentacije',
        'Menadzer gradilisne dokumentacije',
    ];

    public function index(Request $request)
    {
        $this->authorizeAccess();

        $data = $request->validate([
            'project_id' => 'nullable|integer|exists:projects,id',
            'datum_od' => 'nullable|date',
            'datum_do' => 'nullable|date',
            'partner' => 'nullable|string|max:120',
            'sifra_partnera' => 'nullable|string|max:50',
            'broj_dokumenta' => 'nullable|string|max:60',
            'sifra_artikla' => 'nullable|string|max:100',
            'naziv_artikla' => 'nullable|string|max:200',
            'prikaz' => 'nullable|in:grupisano,stavke',
            'per_page' => 'nullable|integer|min:10|max:200',
            'page' => 'nullable|integer|min:1',
        ]);

        $project = ! empty($data['project_id'])
            ? Project::query()->find((int) $data['project_id'])
            : null;

        $projects = Project::query()
            ->where('status', 'aktivan')
            ->orderBy('name')
            ->get(['id', 'name', 'zavodni_broj']);

        $query = PlaceniMaterijalStavka::query()->orderByDesc('datum_izdavanja')->orderBy('broj_dokumenta');

        if (! empty($data['project_id'])) {
            $query->where('project_id', (int) $data['project_id']);
        }
        if (! empty($data['datum_od'])) {
            $query->whereDate('datum_izdavanja', '>=', $data['datum_od']);
        }
        if (! empty($data['datum_do'])) {
            $query->whereDate('datum_izdavanja', '<=', $data['datum_do']);
        }
        if (! empty($data['partner'])) {
            $query->where('naziv_partnera', 'like', '%' . $data['partner'] . '%');
        }
        if (! empty($data['sifra_partnera'])) {
            $query->where('sifra_partnera', 'like', '%' . $data['sifra_partnera'] . '%');
        }
        if (! empty($data['broj_dokumenta'])) {
            $query->where('broj_dokumenta', 'like', '%' . $data['broj_dokumenta'] . '%');
        }
        if (! empty($data['sifra_artikla'])) {
            $query->where('sifra_artikla', 'like', '%' . $data['sifra_artikla'] . '%');
        }
        if (! empty($data['naziv_artikla'])) {
            $query->where('naziv_artikla', 'like', '%' . $data['naziv_artikla'] . '%');
        }

        $totalsQuery = (clone $query);
        $totals = [
            'kolicina' => (float) ($totalsQuery->sum('kolicina') ?? 0),
            'bez_pdv' => (float) ($totalsQuery->sum('iznos_bez_pdv') ?? 0),
            'sa_pdv' => (float) ($totalsQuery->sum('iznos_sa_pdv') ?? 0),
        ];

        $perPage = max(10, min(200, (int) ($data['per_page'] ?? 50)));
        $rows = $query->paginate($perPage)->withQueryString();

        $lastImport = PlaceniMaterijalImportModel::query()
            ->when(! empty($data['project_id']), fn ($q) => $q->where('project_id', (int) $data['project_id']))
            ->when(empty($data['project_id']), fn ($q) => $q->whereNull('project_id'))
            ->latest('id')
            ->first();

        $analitikaService = app(PlaceniMaterijalAnalitikaService::class);
        $prikaz = ($data['prikaz'] ?? 'grupisano') === 'stavke' ? 'stavke' : 'grupisano';
        $data['prikaz'] = $prikaz;

        $groupedArticles = $analitikaService->groupedArticles($data);
        $analitika = $analitikaService->build($data);

        return view('nabavke.placeni-materijali', [
            'rows' => $rows,
            'total' => $rows->total(),
            'totals' => $totals,
            'filters' => $data,
            'project' => $project,
            'projects' => $projects,
            'lastImport' => $lastImport,
            'analitika' => $analitika,
            'groupedArticles' => $groupedArticles,
            'prikaz' => $prikaz,
        ]);
    }

    public function suggest(Request $request, PlaceniMaterijalAnalitikaService $analitikaService)
    {
        $this->authorizeAccess();

        $data = $request->validate([
            'q' => 'required|string|min:2|max:120',
            'project_id' => 'nullable|integer|exists:projects,id',
        ]);

        $items = $analitikaService->suggestMaterials($data);

        return response()->json($items->map(fn ($row) => [
            'sifra' => $row->sifra_artikla,
            'naziv' => $row->naziv_artikla,
            'label' => trim(($row->sifra_artikla ? $row->sifra_artikla . ' — ' : '') . ($row->naziv_artikla ?? '')),
        ]));
    }

    public function import(Request $request)
    {
        $this->authorizeAccess();

        $data = $request->validate([
            'project_id' => 'nullable|integer|exists:projects,id',
            'file' => 'required|file|mimes:xlsx,xls,csv|max:20480',
        ]);

        $projectId = ! empty($data['project_id']) ? (int) $data['project_id'] : null;
        $file = $request->file('file');
        $filename = $file?->getClientOriginalName();

        try {
            $importer = new PlaceniMaterijaliImport($projectId, auth()->id(), $filename);
            Excel::import($importer, $file);
        } catch (\Throwable $e) {
            return redirect()
                ->route('nabavke.placeni-materijali', array_filter(['project_id' => $projectId]))
                ->with('error', 'Uvoz nije uspeo: ' . $e->getMessage());
        }

        return redirect()
            ->route('nabavke.placeni-materijali', array_filter(['project_id' => $projectId]))
            ->with('success', 'Uvezeno je ' . number_format($importer->importedCount(), 0, ',', '.') . ' stavki iz Excel fajla.');
    }

    private function authorizeAccess(): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(403);
        }

        if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(self::ALLOWED_ROLES)) {
            return;
        }

        $roles = $user->roles?->pluck('name')->toArray() ?? [];
        if (array_intersect($roles, self::ALLOWED_ROLES) !== []) {
            return;
        }

        abort(403, 'Nemate pristup listi plaćenih materijala.');
    }
}
