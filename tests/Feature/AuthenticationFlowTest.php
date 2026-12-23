<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Label;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class AuthenticationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_identity_provider_error_returns_to_the_logged_out_page(): void
    {
        $this->get(route('auth.callback', ['error' => 'access_denied']))
            ->assertRedirectToRoute('logout.complete')
            ->assertSessionHas('auth-error', 'Hive Hub sign-in was not completed.');
    }

    public function test_login_redirects_to_the_hive_identity_provider(): void
    {
        $provider = Mockery::mock();
        $provider->shouldReceive('redirect')
            ->once()
            ->andReturn(redirect()->away('https://identity.example.test/oauth/authorize'));
        Socialite::shouldReceive('driver')
            ->once()
            ->with('hive')
            ->andReturn($provider);

        $this->get(route('login'))
            ->assertRedirect('https://identity.example.test/oauth/authorize');
    }

    public function test_first_hive_sign_in_creates_an_administrator_with_default_labels(): void
    {
        $this->createRoles();
        config(['services.hive.initial_admin_email' => 'admin@example.test']);
        $this->mockHiveUser('723e4567-e89b-12d3-a456-426614174000', '  Hive Admin  ', 'ADMIN@example.test');

        $this->get(route('auth.callback'))
            ->assertRedirectToRoute('dashboard');

        $user = User::query()->where('email', 'admin@example.test')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('Hive Admin', $user->name);
        $this->assertTrue($user->isAdmin());
        $this->assertSame(5, Label::query()->where('user_id', $user->getKey())->count());
        $this->assertDatabaseHas('labels', [
            'user_id' => $user->getKey(),
            'name' => 'support',
            'color_code' => '#3b82f6',
        ]);
    }

    public function test_existing_identity_user_is_updated_without_losing_roles(): void
    {
        $role = Role::query()->firstOrCreate(
            ['slug' => Role::PROJECT_OWNER_SLUG],
            ['name' => 'Project Owner'],
        );
        $user = User::factory()->create([
            'id' => '723e4567-e89b-12d3-a456-426614174000',
            'name' => 'Old Name',
            'email' => 'old@example.test',
        ]);
        $user->roles()->attach($role->getKey());
        $this->mockHiveUser((string) $user->getKey(), 'Updated Name', 'new@example.test');

        $this->get(route('auth.callback'))
            ->assertRedirectToRoute('dashboard');

        $user->refresh();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('Updated Name', $user->name);
        $this->assertSame('new@example.test', $user->email);
        $this->assertTrue($user->hasRole(Role::PROJECT_OWNER_SLUG));
    }

    public function test_existing_email_account_is_migrated_to_the_hive_uuid(): void
    {
        $existingUser = User::factory()->create([
            'name' => 'Local Account',
            'email' => 'migrated@example.test',
        ]);
        $project = $existingUser->projects()->create(['name' => 'Keep this project']);
        $hiveId = '923e4567-e89b-12d3-a456-426614174000';
        config(['services.hive.initial_admin_email' => 'migrated@example.test']);
        $this->mockHiveUser($hiveId, 'Hive Account', 'migrated@example.test');

        $this->get(route('auth.callback'))
            ->assertRedirectToRoute('dashboard');

        $migratedUser = User::query()->findOrFail($hiveId);

        $this->assertSame('Hive Account', $migratedUser->name);
        $this->assertTrue($migratedUser->isAdmin());
        $this->assertDatabaseHas('projects', [
            'id' => $project->getKey(),
            'user_id' => $hiveId,
        ]);
        $this->assertDatabaseMissing('users', ['id' => $existingUser->getKey()]);
    }

    public function test_hive_email_linked_to_another_identity_is_rejected(): void
    {
        $linkedUser = User::factory()->create([
            'id' => '723e4567-e89b-12d3-a456-426614174000',
            'name' => 'Linked Account',
            'email' => 'linked@example.test',
        ]);
        User::factory()->create([
            'id' => '823e4567-e89b-12d3-a456-426614174000',
            'email' => 'claimed@example.test',
        ]);
        $this->mockHiveUser((string) $linkedUser->getKey(), 'Linked Account', 'claimed@example.test');

        $this->get(route('auth.callback'))
            ->assertRedirect()
            ->assertSessionHasErrors('email');

        $this->assertDatabaseHas('users', [
            'id' => $linkedUser->getKey(),
            'email' => 'linked@example.test',
        ]);
        $this->assertGuest();
    }

    public function test_invalid_hive_identity_is_rejected(): void
    {
        $this->mockHiveUser('not-a-uuid', 'Hive User', 'person@example.test');

        $this->get(route('auth.callback'))
            ->assertRedirect()
            ->assertSessionHasErrors('id');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_logout_invalidates_the_authenticated_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirectToRoute('logout.complete');

        $this->assertGuest();
    }

    private function createRoles(): void
    {
        Role::query()->firstOrCreate(
            ['slug' => Role::ADMIN_SLUG],
            ['name' => 'Administrator'],
        );
        Role::query()->firstOrCreate(
            ['slug' => Role::PROJECT_OWNER_SLUG],
            ['name' => 'Project Owner'],
        );
    }

    private function mockHiveUser(string $id, string $name, string $email): void
    {
        $socialiteUser = new SocialiteUser;
        $socialiteUser->id = $id;
        $socialiteUser->name = $name;
        $socialiteUser->email = $email;

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')
            ->once()
            ->with('hive')
            ->andReturn($provider);
    }
}
