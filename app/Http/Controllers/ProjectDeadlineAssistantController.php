<?php

namespace App\Http\Controllers;

use App\Models\AiDocument;
use App\Models\AiProcessingLog;
use App\Models\Project;
use App\Models\RiskEvent;
use App\Services\AI\Gateway\AiGateway;
use App\Services\AI\Qdrant\QdrantCollectionManager;
use App\Services\AI\Qdrant\QdrantService;
use App\Support\ProjectAssistantAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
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

        $openRisks = Schema::hasTable('risk_events')
            ? RiskEvent::query()->where('project_id', $project->id)->where('status', 'open')->count()
            : 0;

        return view('projects.assistant', [
            'project' => $project,
            'indexedCount' => $indexed,
            'qdrantOk' => $healthOk,
            'collections' => $collections->definitions(),
            'openRisks' => $openRisks,
        ]);
    }

    public function chat(Request $request, Project $project, AiGateway $gateway): JsonResponse
    {
        $this->authorizeOpen($project);

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:4000'],
            'agent' => ['nullable', 'string', 'in:risk,auto'],
        ]);

        $force = ($validated['agent'] ?? 'auto') === 'risk' ? 'risk' : null;

        // Sync (bez Docker queue). Risk / duga Ollama pitanja: CLI
        //   php artisan ai:risk-analyze {id}
        try {
            set_time_limit(300);
            $result = $gateway->chat($project, $validated['message'], $force);

            return response()->json([
                'ok' => true,
                'async' => false,
                'agent' => $result['agent'] ?? 'general',
                'answer' => $result['answer'] ?? '',
                'sources' => $result['sources'] ?? [],
                'risks' => $result['risks'] ?? [],
                'context_used' => $result['context_used'] ?? false,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => $e->getMessage(),
                'hint' => 'Za risk izveštaj koristi: php artisan ai:risk-analyze '.$project->id,
            ], 500);
        }
    }

    public function chatStatus(Project $project, string $jobId): JsonResponse
    {
        $this->authorizeOpen($project);

        return response()->json([
            'ok' => false,
            'status' => 'disabled',
            'error' => 'Async queue je isključen. Koristi sync chat ili: php artisan ai:risk-analyze '.$project->id,
        ], 410);
    }

    public function refresh(Project $project): JsonResponse
    {
        $this->authorizeOpen($project);

        return response()->json([
            'ok' => true,
            'message' => 'php artisan ai:index-documents --seed-from-mysql --sync --project='.$project->id
                .' && php artisan ai:risk-analyze '.$project->id,
            'project_id' => $project->id,
            'documents' => AiDocument::query()->where('project_id', $project->id)->count(),
            'open_risks' => Schema::hasTable('risk_events')
                ? RiskEvent::query()->where('project_id', $project->id)->where('status', 'open')->count()
                : 0,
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
            'note' => 'Drive OCR još nije. Risk Agent koristi MySQL + Qdrant tekst.',
            'indexed_documents' => AiDocument::query()->where('project_id', $project->id)->where('status', 'active')->count(),
            'open_risks' => Schema::hasTable('risk_events')
                ? RiskEvent::query()->where('project_id', $project->id)->where('status', 'open')->count()
                : 0,
        ]);
    }

    private function authorizeOpen(Project $project): void
    {
        abort_unless(ProjectAssistantAccess::canOpen(auth()->user(), $project), 403);
    }
}
