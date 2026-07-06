<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectAssistant\ProjectBriefBuilder;
use App\Services\ProjectAssistant\ProjectDeadlineAssistantService;
use App\Support\ProjectAssistantAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectDeadlineAssistantController extends Controller
{
    public function show(Project $project, ProjectDeadlineAssistantService $service): View
    {
        ProjectAssistantAccess::authorizeCurrent($project);

        $session = $service->openSession($project);
        $brief = $session['context']['brief'] ?? [];
        $briefText = app(ProjectBriefBuilder::class)->toText($brief);

        return view('projects.assistant', [
            'project' => $project,
            'context' => $session['context'],
            'contextToken' => $session['token'],
            'briefText' => $briefText,
            'assistantProvider' => config('assistant.provider'),
            'assistantModel' => config('assistant.'.config('assistant.provider').'.model'),
        ]);
    }

    public function chat(Request $request, Project $project, ProjectDeadlineAssistantService $service): JsonResponse
    {
        ProjectAssistantAccess::authorizeCurrent($project);

        $validated = $request->validate([
            'question' => 'required|string|min:2|max:2000',
            'context_token' => 'required|string|max:64',
        ]);

        try {
            $answer = $service->answer($project, $validated['question'], $validated['context_token']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage(), 'message' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'detail' => config('app.debug') ? $e->getMessage() : null,
            ], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'error' => 'Asistent trenutno nije dostupan. Proverite Ollama ili pokušajte ponovo.',
                'message' => 'Asistent trenutno nije dostupan. Proverite Ollama ili pokušajte ponovo.',
                'detail' => config('app.debug') ? $e->getMessage() : null,
            ], 503);
        }

        return response()->json(['answer' => $answer]);
    }

    public function refresh(Project $project, ProjectDeadlineAssistantService $service): JsonResponse
    {
        ProjectAssistantAccess::authorizeCurrent($project);

        $session = $service->refreshSession($project);

        return response()->json([
            'context_token' => $session['token'],
            'generisano' => $session['context']['generisano'] ?? null,
        ]);
    }

    public function driveIndexStatus(Project $project): JsonResponse
    {
        ProjectAssistantAccess::authorizeCurrent($project);

        return response()->json([
            'ready' => false,
            'count' => 0,
            'message' => 'Indeks Drive-a još nije implementiran u ovoj verziji.',
        ]);
    }
}
