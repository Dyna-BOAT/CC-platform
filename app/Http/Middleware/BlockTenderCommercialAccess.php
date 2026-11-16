<?php

namespace App\Http\Middleware;

use App\Support\TenderTeamAccess;
use Closure;
use Illuminate\Http\Request;

class BlockTenderCommercialAccess
{
    public function handle(Request $request, Closure $next)
    {
        $technicalAnalysisRoutes = [
            'offer-comparison.index',
            'offer-comparison.show',
            'offer-comparison.cell-note',
            'offer-comparison.cell-history',
        ];
        $isTechnicalAnalysisRoute = $request->route()
            && in_array($request->route()->getName(), $technicalAnalysisRoutes, true);

        abort_if(
            TenderTeamAccess::isDocumentationRestrictedUser($request->user())
                && ! $isTechnicalAnalysisRoute,
            403,
            'Imate pristup ulaznoj tenderskoj dokumentaciji, ali ne i cenama, ponudama i finansijskom delu.'
        );

        return $next($request);
    }
}
