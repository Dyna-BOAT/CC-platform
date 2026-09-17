<?php

namespace App\Http\Middleware;

use App\Models\Project;
use App\Services\RoleAwareMenuService;
use App\Services\UiMenuTemplateService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class ShareUiMenuContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user) {
            $project = $request->route('project')
                ?? $request->route('projectID')
                ?? $request->route('project_id')
                ?? $request->query('project_id');

            if (is_numeric($project)) {
                $project = Project::find((int) $project);
            }
            if (! $project instanceof Project) {
                $project = null;
            }

            View::share([
                'uiMenuTemplateCode' => app(UiMenuTemplateService::class)->resolveCode($user),
                'uiMenuSections' => app(RoleAwareMenuService::class)->sections($user, $project),
                'uiMenuProject' => $project,
            ]);
        }

        return $next($request);
    }
}
