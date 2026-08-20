<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserFaksimilTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_hides_faksimil_for_users_without_director_role(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertDontSee('Faksimil / potpis za dokumente');
    }

    public function test_regular_user_cannot_upload_faksimil(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('profile.faksimil.update'), [
                'faksimil' => UploadedFile::fake()->image('potpis.png'),
            ])
            ->assertForbidden();
    }

    public function test_director_can_save_and_remove_faksimil_on_profile(): void
    {
        Storage::fake('public');
        Role::create(['name' => 'Direktor']);
        $user = User::factory()->create();
        $user->assignRole('Direktor');

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertSee('Faksimil / potpis za dokumente');

        $this->actingAs($user)
            ->put(route('profile.faksimil.update'), [
                'faksimil' => UploadedFile::fake()->image('potpis.png'),
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'faksimil-updated');

        $user->refresh();
        $this->assertTrue($user->hasFaksimil());
        Storage::disk('public')->assertExists($user->faksimil_path);

        $this->actingAs($user)
            ->delete(route('profile.faksimil.destroy'))
            ->assertRedirect()
            ->assertSessionHas('status', 'faksimil-deleted');

        $user->refresh();
        $this->assertFalse($user->hasFaksimil());
        $this->assertNull($user->faksimil_path);
    }
}
