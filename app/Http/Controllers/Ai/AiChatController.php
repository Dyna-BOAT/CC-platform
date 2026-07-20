<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\AI\Gateway\AiGateway;
use App\Support\ProjectAssistantAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiChatController extends Controller
{
    public function __invoke(Request $request, AiGateway $gateway): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'message' => ['required', 'string', 'min:2', 'max:4000'],
            'agent' => ['nullable', 'string', 'in:risk,auto'],
            'history' => ['nullable', 'array', 'max:20'],
            'history.*.role' => ['required_with:history', 'string', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:12000'],
            'history.*.agent' => ['nullable', 'string', 'max:32'],
        ]);

        $project = Project::query()->findOrFail($validated['project_id']);
        abort_unless(ProjectAssistantAccess::canOpen($request->user(), $project), 403);

        $force = ($validated['agent'] ?? 'auto') === 'risk' ? 'risk' : null;
        $history = is_array($validated['history'] ?? null) ? $validated['history'] : [];

        try {
            $result = $gateway->chat($project, $validated['message'], $force, $history);

            return response()->json([
                'ok' => true,
                'agent' => $result['agent'] ?? 'general',
                'answer' => $result['answer'],
                'sources' => $result['sources'] ?? [],
                'risks' => $result['risks'] ?? [],
                'context_used' => $result['context_used'] ?? false,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => $e->getMessage(),
            ], 422);
        }
    }
}
