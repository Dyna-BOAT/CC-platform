<?php

namespace App\Http\Middleware;

use App\Support\TenderTeamAccess;
use Closure;
use Illuminate\Http\Request;

class BlockTenderCommercialAccess
{
    public function handle(Request $request, Closure $next)
    {
        abort_if(
            TenderTeamAccess::isDocumentationRestrictedUser($request->user()),
            403,
            'Imate pristup ulaznoj tenderskoj dokumentaciji, ali ne i cenama, ponudama i finansijskom delu.'
        );

        return $next($request);
    }
}
