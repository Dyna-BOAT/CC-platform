<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectPonudeIzvestajService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class ProjectPonudeIzvestajController extends Controller
{
    public function show(Request $request, Project $project, ProjectPonudeIzvestajService $service): View
    {
        abort_unless($request->user(), 403);

        $payload = Cache::remember(
            'project_ponude_izvestaj_'.$project->id,
            120,
            fn () => $service->build($project)
        );

        return view('projects.ponude-izvestaj', [
            'project' => $project,
            'payload' => $payload,
        ]);
    }
}
