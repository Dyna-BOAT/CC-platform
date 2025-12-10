<?php

namespace App\Http\Controllers;

use App\Models\Konto;
use App\Models\Project;

class FinanceController extends Controller
{
    public function finansije()
    {
        $projects = Project::all();
        $konto = Konto::all();

        $projectsCollection = $projects->map(function ($project) {
            $relatedKonto = Konto::where('projekat', '!=', null)
                ->where('projekat', 'LIKE', '%' . $project->name . '%')
                ->get();

            return (object)[
                'poject_id' => $project->id,
                'naziv_projekta' => $project->name,
                'konto'          => $relatedKonto,
                'ukupno_potrazuje' => $relatedKonto->sum('potrazuje'),
                'ukupno_duguje'    => $relatedKonto->sum('duguje'),

            ];
        });
        return view('finances.finansije', compact('projects', 'projectsCollection'));
    }

    public function finansijskiPresek(Project $project)
    {
        $relatedKonto = Konto::whereNotNull('projekat')
            ->where('projekat', 'LIKE', '%' . $project->name . '%')
            ->get()
            ->groupBy('poslovni_partner');
        //  dd($relatedKonto);

        $projectData = (object)[
            'naziv_projekta'   => $project->name,
            'konto'            => $relatedKonto,
            'ukupno_potrazuje' => $relatedKonto->flatten()->sum('potrazuje'),
            'ukupno_duguje'    => $relatedKonto->flatten()->sum('duguje'),
        ];
        // dd($projectData);

        return view('finances.finansijskiPresek', compact('projectData'));
    }
}
