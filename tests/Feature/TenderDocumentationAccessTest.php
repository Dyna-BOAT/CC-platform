<?php

namespace Tests\Feature;

use App\Models\User;
use App\Http\Middleware\BlockTenderCommercialAccess;
use App\Support\TenderTeamAccess;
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

    /**
     * @param  list<string>  $assignedRoles
     */
    private function userWithRoles(array $assignedRoles): User
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->email = 'test-'.md5(implode('|', $assignedRoles)).'@example.invalid';
        $user->shouldReceive('hasAnyRole')
            ->andReturnUsing(
                fn (array $roles): bool => array_intersect($assignedRoles, $roles) !== []
            );

        return $user;
    }
}
