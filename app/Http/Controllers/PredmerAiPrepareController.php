<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\Predmer\PredmerPrepareForAiService;
use Illuminate\Http\Request;

class PredmerAiPrepareController extends Controller
{
    public function show(Project $project)
    {
        $project->load('tender');
        return view('dinamika.predmer-prepare', compact('project'));
    }

    public function run(Request $request, Project $project, PredmerPrepareForAiService $service)
    {
        try {
            $payload = $service->prepare($project, $request->boolean('run_ai', true));
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        if ($request->wantsJson()) {
            return response()->json($payload);
        }
        return view('dinamika.predmer-prepare', [
            'project' => $project->load('tender'),
            'payload' => $payload,
        ]);
    }
}
