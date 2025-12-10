<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\UgovorInvestitor;
use Illuminate\Http\Request;

class UgovorInvestitorController extends Controller
{
    public function index($projectId)
    {
        $project = Project::with('ugovorInvestitore')->find($projectId);

        $ugovori = UgovorInvestitor::with('poslovniPartner:id,name')
            ->where('project_id', $projectId)
            ->get();

        return view('projects.investitor', compact('project', 'ugovori', 'projectId'));
    }
}
