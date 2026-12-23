<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_open_profile_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('profile.index'))
            ->assertOk()
            ->assertSee('Profile');
    }

    public function test_guest_is_redirected_to_login_from_profile_settings(): void
    {
        $this->get(route('profile.index'))
            ->assertRedirectToRoute('login');
    }

    public function test_user_can_update_their_theme_preference(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('profile.theme.update'), ['theme' => 'hive'])
            ->assertOk()
            ->assertExactJson(['theme' => 'hive']);

        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'theme_preference' => 'hive',
        ]);
    }

    public function test_invalid_theme_preference_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('profile.theme.update'), ['theme' => 'solarized'])
            ->assertUnprocessable()
            ->assertInvalid(['theme']);

        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'theme_preference' => 'light',
        ]);
    }
}
