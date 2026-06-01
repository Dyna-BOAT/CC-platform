<?php

namespace App\Http\Middleware;

use App\Support\UserRoleAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFolderPermissionsAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(UserRoleAccess::canManageFolderPermissions($request->user()), 403);

        return $next($request);
    }
}
