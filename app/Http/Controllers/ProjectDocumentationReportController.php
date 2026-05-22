<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectDocumentationStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ProjectDocumentationReportController extends Controller
{
    public function __invoke(Request $request, Project $project, ProjectDocumentationStatsService $service): JsonResponse
    {
        abort_unless($request->user(), 403);

        @set_time_limit(90);

        try {
            $mode = 'quick';
            if ($request->boolean('deep')) {
                $mode = 'deep';
            } elseif ($request->boolean('audit')) {
                $mode = 'standard';
            }

            $cacheKey = 'documentation-stats:' . $project->id . ':mode=' . $mode;
            $cacheTtl = match ($mode) {
                'deep' => 3600,
                'standard' => 1800,
                default => 600,
            };

            $payload = Cache::remember($cacheKey, $cacheTtl, function () use ($service, $project, $mode) {
                return $service->build($project, [
                    'mode' => $mode,
                    'deep' => $mode === 'deep',
                ]);
            });

            return response()->json($payload)->header('Cache-Control', 'private, max-age=60');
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
