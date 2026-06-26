<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\Finance\PsitPlaceniMaterijaliReportService;
use Illuminate\Http\Request;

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

    public function index(Request $request, PsitPlaceniMaterijaliReportService $service)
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

        $result = $service->report(array_merge($data, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]));

        return view('nabavke.placeni-materijali', [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'error' => $result['error'],
            'connected' => $result['connected'],
            'filters' => $data,
            'project' => $project,
            'projects' => $projects,
        ]);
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
