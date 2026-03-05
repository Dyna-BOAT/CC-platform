<?php

namespace App\Http;

use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\NalogExport;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\PlanNabavka;

class NabavkeController extends Controller
{

    public function nalogForm()
    {
        $projects = Project::orderBy('name')->get();
        $categories = [
            'Mobilizacija gradilista',
            'Kancelarijski materijal',
            'Sredstva za higijenu',
            'LaFantana',
            'WC mobilne kabine',
            'Sanitarni kontejner',
            'Stampaci',
            'Odnosenje suta',
            'HTZ oprema',
            'Obroci',
            'Transport',
            'Mehanizacija',
        ];

        return view('nabavke.nalog', compact('projects', 'categories'));
    }

    public function exportNalog(Request $request)
    {
        $request->validate([
            'project_id' => 'required|integer|exists:projects,id',
            'category' => 'required|string',
            'items' => 'required|array',
            'items.*.naziv' => 'required|string',
            'items.*.jedinica' => 'nullable|string',
            'items.*.kolicina' => 'nullable',
            'items.*.napomena' => 'nullable|string',
        ]);

        $project = Project::find($request->project_id);
        $items = $request->input('items', []);

        $rows = [];
        $i = 1;
        foreach ($items as $it) {
            $rows[] = [
                $i++,
                $it['naziv'] ?? '',
                $it['jedinica'] ?? '',
                $it['kolicina'] ?? '',
                $it['napomena'] ?? '',
            ];
        }

        $fileName = 'nalog_' . ($project->id ?? 'project') . '_' . now()->format('Ymd_His') . '.xlsx';
        
        return Excel::download(new NalogExport($rows), $fileName);
    }
}
