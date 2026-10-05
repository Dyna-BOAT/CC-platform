<?php

namespace Tests\Feature;

use App\Models\UiMenuTemplate;
use App\Models\User;
use App\Services\RoleAwareMenuService;
use App\Services\UiMenuTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UiMenuTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_enable_level_two_and_non_admin_cannot_manage_templates(): void
    {
        Role::create(['name' => 'admin']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $user = User::factory()->create();
        $levelTwo = UiMenuTemplate::where('code', 'level_2')->firstOrFail();

        $this->actingAs($user)->get(route('admin.menu-templates.index'))->assertForbidden();
        $this->actingAs($admin)->put(route('admin.menu-templates.update', $levelTwo), [
            'is_enabled' => true,
        ])->assertRedirect();

        $this->assertTrue($levelTwo->fresh()->is_enabled);
    }

    public function test_non_admin_cannot_change_menu_template_and_always_gets_template_two(): void
    {
        Role::create(['name' => 'admin']);
        $user = User::factory()->create(['menu_template_code' => 'template_1']);
        UiMenuTemplate::where('code', 'level_2')->update(['is_enabled' => true]);
        UiMenuTemplate::where('code', 'template_1')->update(['is_enabled' => true]);
        app(UiMenuTemplateService::class)->clearCache();

        $this->actingAs($user)->post(route('profile.menu-template'), [
            'menu_template_code' => 'template_1',
        ])->assertForbidden();

        $this->assertSame('level_2', app(UiMenuTemplateService::class)->resolveCode($user));
    }

    public function test_admin_can_select_enabled_template_for_self(): void
    {
        Role::create(['name' => 'admin']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        UiMenuTemplate::whereIn('code', ['template_1', 'level_2'])->update(['is_enabled' => true]);
        app(UiMenuTemplateService::class)->clearCache();

        $this->actingAs($admin)->post(route('profile.menu-template'), [
            'menu_template_code' => 'template_1',
        ])->assertSessionHas('success');
        $this->assertSame('template_1', $admin->fresh()->menu_template_code);
        $this->assertSame('template_1', app(UiMenuTemplateService::class)->resolveCode($admin->fresh()));
    }

    public function test_default_resolve_is_template_two(): void
    {
        UiMenuTemplate::where('code', 'level_2')->update(['is_enabled' => true]);
        app(UiMenuTemplateService::class)->clearCache();

        $user = User::factory()->create(['menu_template_code' => null]);
        $this->assertSame('level_2', app(UiMenuTemplateService::class)->resolveCode($user));
    }

    public function test_menu_visibility_follows_role_access(): void
    {
        Role::create(['name' => 'Direktor']);
        Role::create(['name' => 'Referent službe nabavke']);
        $director = User::factory()->create();
        $director->assignRole('Direktor');
        $procurement = User::factory()->create();
        $procurement->assignRole('Referent službe nabavke');
        $service = app(RoleAwareMenuService::class);

        $directorKeys = $this->itemKeys($service->sections($director));
        $procurementKeys = $this->itemKeys($service->sections($procurement));

        $this->assertContains('financial_overview', $directorKeys);
        $this->assertNotContains('financial_overview', $procurementKeys);
        $this->assertContains('paid_materials', $procurementKeys);
        $this->assertContains('import_accounts', $directorKeys);
        $this->assertContains('rfq_list', $directorKeys);
        $this->assertContains('rfq_list', $procurementKeys);
        $this->assertContains('director_assistant', $directorKeys);
        $this->assertNotContains('director_assistant', $procurementKeys);
    }

    public function test_director_can_open_global_rfq_list_from_offers_menu(): void
    {
        Role::create(['name' => 'Direktor']);
        $director = User::factory()->create();
        $director->assignRole('Direktor');

        $this->actingAs($director)
            ->get(route('lista-upita-ponuda.global'))
            ->assertOk()
            ->assertSee('Lista upita za ponudu', false);
    }

    public function test_level_two_renders_sidebar_active_route_and_mobile_toggle(): void
    {
        Role::create(['name' => 'admin']);
        $user = User::factory()->create(['menu_template_code' => null]);
        $user->assignRole('admin');
        UiMenuTemplate::where('code', 'level_2')->update(['is_enabled' => true]);
        app(UiMenuTemplateService::class)->clearCache();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="uiSidebar"', false)
            ->assertSee('id="uiSidebarToggle"', false)
            ->assertSee('class="active"', false)
            ->assertDontSee('id="templateOneNavigation"', false);
    }

    public function test_sidebar_shows_unread_notification_count(): void
    {
        Role::create(['name' => 'admin']);
        $user = User::factory()->create(['menu_template_code' => null]);
        $user->assignRole('admin');
        UiMenuTemplate::where('code', 'level_2')->update(['is_enabled' => true]);
        app(UiMenuTemplateService::class)->clearCache();
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\ProjectCommReminderNotification',
            'data' => ['message' => 'Novo'],
        ]);
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\ProjectCommReminderNotification',
            'data' => ['message' => 'Novo 2'],
        ]);
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\ProjectCommReminderNotification',
            'data' => ['message' => 'Procitano'],
            'read_at' => now(),
        ]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('ui-notif-badge', false)
            ->assertSee('Novih</span> 2', false);
    }

    private function itemKeys(array $sections): array
    {
        return collect($sections)->pluck('items')->flatten(1)->pluck('key')->all();
    }
}
