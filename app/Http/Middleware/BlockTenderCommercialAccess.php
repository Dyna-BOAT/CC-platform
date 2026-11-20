<?php

namespace App\Http\Middleware;

use App\Models\ListaPonuda;
use App\Models\PonudaDokument;
use App\Support\TenderTeamAccess;
use App\Support\WorksSiteRoles;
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

        $limitedOfferRoute = $request->route()
            && in_array($request->route()->getName(), [
                'sendUpitPage',
                'upit.resend',
                'upit.drive-list',
                'upit.sendMail',
                'upit-ponuda.global',
                'upit-ponuda.global.form',
                'upit-ponuda.global.form.tender',
                'lista-upita-ponuda.global',
                'projects.sendUpitPonuda',
            ], true);

        abort_if(
            TenderTeamAccess::isDocumentationRestrictedUser($request->user())
                && ! $isTechnicalAnalysisRoute
                && ! (WorksSiteRoles::limitsOfferView($request->user()) && $limitedOfferRoute)
                && ! self::worksLeadProcessesThisOffer($request),
            403,
            'Imate pristup ulaznoj tenderskoj dokumentaciji, ali ne i cenama, ponudama i finansijskom delu.'
        );

        return $next($request);
    }

    private static function worksLeadProcessesThisOffer(Request $request): bool
    {
        $user = $request->user();
        if (! WorksSiteRoles::limitsOfferView($user)) {
            return false;
        }

        $routeName = (string) ($request->route()?->getName() ?? '');
        $ponuda = self::routeParameter($request, 'ponuda');
        if (! $ponuda instanceof ListaPonuda && str_starts_with($routeName, 'ponude.')) {
            $id = is_numeric($ponuda) ? (int) $ponuda : (int) $request->input('lista_ponuda_id', 0);
            $ponuda = $id > 0 ? ListaPonuda::query()->find($id) : null;
        }
        if (! $ponuda instanceof ListaPonuda) {
            $document = self::routeParameter($request, 'ponudaDokument');
            if ($document instanceof PonudaDokument) {
                $document->loadMissing('ponuda');
                $ponuda = $document->ponuda;
            }
        }

        return WorksSiteRoles::seesOwnOfferDetails($user, $ponuda instanceof ListaPonuda ? $ponuda : null);
    }

    private static function routeParameter(Request $request, string $name): mixed
    {
        $route = $request->route();
        if (! $route) {
            return null;
        }

        try {
            return $route->parameter($name);
        } catch (\LogicException) {
            return null;
        }
    }
}
