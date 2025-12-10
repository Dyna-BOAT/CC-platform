<?php

namespace App\Http\Controllers;

use App\Models\PlanNabavka;
use Illuminate\Http\Request;

class PlanNabavkaController extends Controller
{

    public function showByProject($projectId)
    {
        $plans = PlanNabavka::with('tender', 'partner')
            ->where('project_id', $projectId)
            ->orderBy('pozicija_predmera')
            ->get();

        return view('nabavke.project', compact('plans', 'projectId'));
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
        //
    }
}
