<?php

namespace Tests\Feature;

use App\Models\ListaPonuda;
use App\Models\User;
use App\Http\Middleware\BlockTenderCommercialAccess;
use App\Support\TenderTeamAccess;
use App\Support\WorksSiteRoles;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TenderDocumentationAccessTest extends TestCase
{
    public function test_coordinator_is_blocked_from_commercial_routes(): void
    {
        $coordinator = $this->userWithRoles(['Koordinator projekta']);
        $request = Request::create('/ponude');
        $request->setUserResolver(fn () => $coordinator);

        $this->assertTrue(TenderTeamAccess::isDocumentationRestrictedUser($coordinator));

        try {
            (new BlockTenderCommercialAccess)->handle($request, fn () => response('ok'));
            $this->fail('Koordinator nije blokiran.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_director_with_coordinator_role_keeps_commercial_access(): void
    {
        $director = $this->userWithRoles(['Koordinator projekta', 'Direktor']);

        $this->assertFalse(TenderTeamAccess::isDocumentationRestrictedUser($director));
    }

    public function test_site_manager_is_a_documentation_reviewer_role(): void
    {
        $siteManager = $this->userWithRoles(['Rukovodilac radova na gradilištu AG']);

        $this->assertTrue(TenderTeamAccess::isDocumentationRestrictedUser($siteManager));
    }

    public function test_coordinator_can_enter_only_named_technical_analysis_routes(): void
    {
        $coordinator = $this->userWithRoles(['Koordinator projekta']);
        $request = Request::create('/poredjenje-ponuda');
        $request->setUserResolver(fn () => $coordinator);
        $route = (new Route(['GET'], '/poredjenje-ponuda', fn () => null))
            ->name('offer-comparison.index');
        $request->setRouteResolver(fn () => $route);

        $response = (new BlockTenderCommercialAccess)->handle($request, fn () => response('ok'));

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_works_lead_can_open_upit_but_not_priced_offer_routes(): void
    {
        $siteManager = $this->userWithRoles(['Rukovodilac radova na gradilištu AG']);
        $this->assertTrue(WorksSiteRoles::limitsOfferView($siteManager));

        $send = Request::create('/posalji-upit/1');
        $send->setUserResolver(fn () => $siteManager);
        $send->setRouteResolver(fn () => (new Route(['GET'], '/posalji-upit/1', fn () => null))->name('sendUpitPage'));
        $allowed = (new BlockTenderCommercialAccess)->handle($send, fn () => response('ok'));
        $this->assertSame(200, $allowed->getStatusCode());

        $priced = Request::create('/tender/ponuda/1');
        $priced->setUserResolver(fn () => $siteManager);
        $priced->setRouteResolver(fn () => (new Route(['GET'], '/tender/ponuda/1', fn () => null))->name('tender-ponuda'));
        try {
            (new BlockTenderCommercialAccess)->handle($priced, fn () => response('ok'));
            $this->fail('Rukovodilac radova ne sme na cene izlazne ponude.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_works_lead_opens_only_the_offer_they_sent(): void
    {
        $lead = $this->userWithRoles(['Rukovodilac radova na gradilištu AG']);
        $lead->id = 15;
        $own = new ListaPonuda(['user_id' => 15]);
        $foreign = new ListaPonuda(['user_id' => 99]);

        $this->assertTrue(WorksSiteRoles::seesOwnOfferDetails($lead, $own));
        $this->assertFalse(WorksSiteRoles::seesOwnOfferDetails($lead, $foreign));

        $request = Request::create('/ponude/9', 'PUT');
        $request->setUserResolver(fn () => $lead);
        $route = (new Route(['PUT'], '/ponude/{ponuda}', fn () => null))->name('ponude.update');
        $this->bindRouteParameter($route, 'ponuda', $own);
        $request->setRouteResolver(fn () => $route);

        $response = (new BlockTenderCommercialAccess)->handle($request, fn () => response('ok'));
        $this->assertSame(200, $response->getStatusCode());

        $blocked = Request::create('/ponude/8', 'PUT');
        $blocked->setUserResolver(fn () => $lead);
        $foreignRoute = (new Route(['PUT'], '/ponude/{ponuda}', fn () => null))->name('ponude.update');
        $this->bindRouteParameter($foreignRoute, 'ponuda', $foreign);
        $blocked->setRouteResolver(fn () => $foreignRoute);
        try {
            (new BlockTenderCommercialAccess)->handle($blocked, fn () => response('ok'));
            $this->fail('Tuđa ponuda mora ostati zatvorena.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_koordinator_radova_matches_works_lead_and_projekta_does_not(): void
    {
        $this->assertTrue(WorksSiteRoles::matches($this->userWithRoles(['Koordinator radova za elektro'])));
        $this->assertTrue(WorksSiteRoles::matches($this->userWithRoles(['Koordinator radova za HVAC'])));
        $this->assertFalse(WorksSiteRoles::matches($this->userWithRoles(['Koordinator projekta'])));
    }

    public function test_tp_referent_needs_documentation_team_for_tender_access(): void
    {
        $referent = $this->userWithRoles(['Referent tehnicke pripreme']);
        $referent->id = 42;

        $this->assertTrue(TenderTeamAccess::requiresDocumentationTeamForTenderAccess($referent));

        $own = new \App\Models\Tender(['created_by' => 42]);
        $this->assertTrue(TenderTeamAccess::canAccessAssignedTender($referent, $own));
        $this->assertTrue(TenderTeamAccess::canManageDocsAndOffersUi($referent, $own));

        $rukovodilac = $this->userWithRoles(['Rukovodilac službe tehnicke pripreme']);
        $this->assertFalse(TenderTeamAccess::requiresDocumentationTeamForTenderAccess($rukovodilac));
    }

    /**
     * @param  list<string>  $assignedRoles
     */
    private function bindRouteParameter(Route $route, string $name, mixed $value): void
    {
        $property = new \ReflectionProperty($route, 'parameters');
        $property->setValue($route, [$name => $value]);
    }

    private function userWithRoles(array $assignedRoles): User
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->email = 'test-'.md5(implode('|', $assignedRoles)).'@example.invalid';
        $user->shouldReceive('hasAnyRole')
            ->andReturnUsing(
                fn (array $roles): bool => array_intersect($assignedRoles, $roles) !== []
            );
        $user->shouldReceive('getRoleNames')->andReturn(collect($assignedRoles));

        return $user;
    }
}
