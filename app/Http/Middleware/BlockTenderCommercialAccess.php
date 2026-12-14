<?php

namespace App\Http\Middleware;

use App\Models\ListaPonuda;
use App\Models\OfferComparison;
use App\Models\PonudaDokument;
use App\Models\Tender;
use App\Support\TenderTeamAccess;
use App\Support\WorksSiteRoles;
use Illuminate\Support\Facades\Schema;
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
                && ! self::worksLeadProcessesThisOffer($request)
                && ! self::userIsOnRouteTender($request),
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

    private static function userIsOnRouteTender(Request $request): bool
    {
        $user = $request->user();
        $tender = self::routeTender($request);
        if (! $user || ! $tender instanceof Tender) {
            return false;
        }

        try {
            return TenderTeamAccess::userInTenderTeam($user, $tender);
        } catch (\Throwable) {
            return false;
        }
    }

    private static function routeTender(Request $request): ?Tender
    {
        foreach (['tender', 'tenderId'] as $name) {
            $value = self::routeParameter($request, $name);
            if ($value instanceof Tender) {
                return $value;
            }
            if (! is_numeric($value) || (int) $value < 1 || ! Schema::hasTable('tenders')) {
                continue;
            }
            $tender = Tender::query()->find((int) $value);
            if ($tender instanceof Tender) {
                return $tender;
            }
        }

        $comparison = self::routeParameter($request, 'comparison');
        if ($comparison instanceof OfferComparison) {
            $comparison->loadMissing('tender');

            return $comparison->tender instanceof Tender ? $comparison->tender : null;
        }
        if (is_numeric($comparison) && (int) $comparison > 0 && Schema::hasTable('offer_comparisons')) {
            $comparison = OfferComparison::query()->find((int) $comparison);
            if ($comparison instanceof OfferComparison) {
                $comparison->loadMissing('tender');

                return $comparison->tender instanceof Tender ? $comparison->tender : null;
            }
        }

        return null;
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
