<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectAssistant\ProjectDeadlineAssistantService;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectDeadlineAssistantController extends Controller
{
    public function show(Project $project, ProjectDeadlineAssistantService $service): View
    {
        ProjectAccess::authorize(auth()->user(), $project);

        $context = $service->context($project);

        return view('projects.assistant', [
            'project' => $project,
            'context' => $context,
            'assistantProvider' => config('assistant.provider'),
            'assistantModel' => config('assistant.'.config('assistant.provider').'.model'),
        ]);
    }

    public function chat(Request $request, Project $project, ProjectDeadlineAssistantService $service): JsonResponse
    {
        ProjectAccess::authorize(auth()->user(), $project);

        $validated = $request->validate([
            'question' => 'required|string|min:2|max:2000',
        ]);

        try {
            $answer = $service->answer($project, $validated['question']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'error' => 'Asistent trenutno nije dostupan. Proverite da li Ollama radi (ollama serve) i da je model preuzet.',
                'detail' => config('app.debug') ? $e->getMessage() : null,
            ], 503);
        }

        return response()->json(['answer' => $answer]);
    }
}
