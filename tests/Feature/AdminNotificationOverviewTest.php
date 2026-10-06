<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminNotificationOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_notifications_sent_only_to_others(): void
    {
        Role::create(['name' => 'admin']);
        $admin = User::factory()->create(['name' => 'Admin Pregled']);
        $admin->assignRole('admin');
        $other = User::factory()->create(['name' => 'Koordinator Marko']);
        $also = User::factory()->create(['name' => 'Direktor Ana']);

        $onlyOthers = [
            'title' => 'Podsetnik RFI samo drugima',
            'message' => 'Status nije potvrđen.',
            'url' => '/projekat/1/komunikacija',
        ];
        $shared = [
            'title' => 'Kašnjenje koje je i admin dobio',
            'message' => 'Admin je primalac.',
        ];

        $this->store($other, $onlyOthers);
        $this->store($also, $onlyOthers);
        $this->store($other, $shared);
        $this->store($admin, $shared);

        $this->actingAs($admin)
            ->get(route('admin.notifications.overview'))
            ->assertOk()
            ->assertSee('Podsetnik RFI samo drugima')
            ->assertSee('Koordinator Marko')
            ->assertSee('Direktor Ana')
            ->assertDontSee('Kašnjenje koje je i admin dobio');

        $this->assertNull($other->notifications()->first()->read_at);
    }

    public function test_non_admin_cannot_open_others_overview(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.notifications.overview'))
            ->assertForbidden();
    }

    private function store(User $user, array $data): void
    {
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\ProjectCommReminderNotification',
            'data' => $data,
        ]);
    }
}
