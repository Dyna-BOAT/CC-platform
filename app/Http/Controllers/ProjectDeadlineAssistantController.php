<?php

namespace App\Http\Controllers;

use App\Models\AiDocument;
use App\Models\AiProcessingLog;
use App\Models\Project;
use App\Services\AI\Chat\ProjectAssistantChatService;
use App\Services\AI\Qdrant\QdrantCollectionManager;
use App\Services\AI\Qdrant\QdrantService;
use App\Support\ProjectAssistantAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectDeadlineAssistantController extends Controller
{
    public function show(Project $project, QdrantService $qdrant, QdrantCollectionManager $collections): View
    {
        $this->authorizeOpen($project);

        $indexed = AiDocument::query()
            ->where('project_id', $project->id)
            ->where('status', 'active')
            ->count();

        $healthOk = false;
        try {
            $healthOk = (bool) ($qdrant->health()['ok'] ?? false);
        } catch (\Throwable) {
            $healthOk = false;
        }

        return view('projects.assistant', [
            'project' => $project,
            'indexedCount' => $indexed,
            'qdrantOk' => $healthOk,
            'collections' => $collections->definitions(),
        ]);
    }

    public function chat(Request $request, Project $project, ProjectAssistantChatService $chat): JsonResponse
    {
        $this->authorizeOpen($project);

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:4000'],
        ]);

        try {
            $result = $chat->ask($project, $validated['message']);

            return response()->json([
                'ok' => true,
                'answer' => $result['answer'],
                'sources' => $result['sources'],
                'context_used' => $result['context_used'],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    public function refresh(Project $project): JsonResponse
    {
        $this->authorizeOpen($project);

        return response()->json([
            'ok' => true,
            'message' => 'Za osvežavanje indeksa pokreni na serveru: php artisan ai:index-documents --seed-from-mysql --sync --project='.$project->id,
            'project_id' => $project->id,
            'documents' => AiDocument::query()->where('project_id', $project->id)->count(),
            'last_log' => AiProcessingLog::query()
                ->where('project_id', $project->id)
                ->orderByDesc('id')
                ->first(),
        ]);
    }

    public function driveIndexStatus(Project $project): JsonResponse
    {
        $this->authorizeOpen($project);

        return response()->json([
            'ok' => true,
            'drive_ocr' => false,
            'note' => 'Drive OCR još nije u Sprint 1. Indeksira se MySQL tekst (mail, ugovori, dinamika, PU, nabavka, tenderi).',
            'indexed_documents' => AiDocument::query()->where('project_id', $project->id)->where('status', 'active')->count(),
        ]);
    }

    private function authorizeOpen(Project $project): void
    {
        abort_unless(ProjectAssistantAccess::canOpen(auth()->user(), $project), 403);
    }
}
