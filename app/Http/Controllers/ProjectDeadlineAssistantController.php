<?php

namespace App\Http\Controllers;

use App\Models\AiDocument;
use App\Models\AiProcessingLog;
use App\Models\Project;
use App\Models\RiskEvent;
use App\Services\AI\Qdrant\QdrantCollectionManager;
use App\Services\AI\Qdrant\QdrantService;
use App\Support\ProjectAssistantAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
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

    public function chat(Request $request, Project $project): JsonResponse
    {
        $this->authorizeOpen($project);

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:4000'],
            'agent' => ['nullable', 'string', 'in:risk,auto'],
        ]);

        $force = ($validated['agent'] ?? 'auto') === 'risk' ? 'risk' : null;
        $jobKey = (string) Str::uuid();

        // Async — Ollama traje > nginx timeout; UI poll-uje status.
        \App\Jobs\ProcessProjectAiChatJob::dispatch(
            $jobKey,
            (int) $project->id,
            $validated['message'],
            $force,
        );

        Cache::put('ai_chat_job:'.$jobKey, [
            'status' => 'queued',
            'ok' => true,
            'queued_at' => now()->toIso8601String(),
        ], now()->addHour());

        return response()->json([
            'ok' => true,
            'async' => true,
            'job_id' => $jobKey,
            'status_url' => route('projects.assistant.chat.status', [$project, $jobKey]),
            'message' => 'Obrada pokrenuta (Ollama može trajati 1–3 min).',
        ]);
    }

    public function chatStatus(Project $project, string $jobId): JsonResponse
    {
        $this->authorizeOpen($project);

        $payload = Cache::get('ai_chat_job:'.$jobId);
        if (! is_array($payload)) {
            return response()->json([
                'ok' => false,
                'status' => 'missing',
                'error' => 'Job nije pronađen (istekao ili pogrešan ID).',
            ], 404);
        }

        return response()->json(array_merge(['ok' => ($payload['ok'] ?? true)], $payload, [
            'job_id' => $jobId,
        ]));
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
