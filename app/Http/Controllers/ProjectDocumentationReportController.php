<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectDocumentationStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ProjectDocumentationReportController extends Controller
{
    public function __invoke(Request $request, Project $project, ProjectDocumentationStatsService $service): JsonResponse
    {
        abort_unless($request->user(), 403);

        @set_time_limit(180);

        try {
            $payload = $service->build($project);
            return response()->json($payload);
        } catch (\Throwable $e) {
            $rid = bin2hex(random_bytes(6));
            Log::error('documentation-stats failed', [
                'rid' => $rid,
                'project_id' => $project->id,
                'user_id' => $request->user()?->id,
                'error' => $e->getMessage(),
            ]);
            return response()->json([
                'ok' => false,
                'rid' => $rid,
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
