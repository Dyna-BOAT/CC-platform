<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectDocumentationStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectDocumentationReportController extends Controller
{
    public function __invoke(Request $request, Project $project, ProjectDocumentationStatsService $service): JsonResponse
    {
        abort_unless($request->user(), 403);

        @set_time_limit(180);

        $payload = $service->build($project);

        return response()->json($payload);
    }
}
