<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Livewire\Admin\UserManagement;
use App\Models\Label;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_administrator_cannot_open_user_management(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UserManagement::class)
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('admin.users.index'))
            ->assertForbidden();
    }

    public function test_administrator_can_open_user_management_route(): void
    {
        [$administrator] = $this->createRolesAndAdministrator();

        $this->actingAs($administrator)
            ->get(route('admin.users.index'))
            ->assertOk();
    }

    public function test_administrator_can_create_a_user_with_default_role_labels_and_workspace(): void
    {
        [$administrator, $ownerRole] = $this->createRolesAndAdministrator();

        Livewire::actingAs($administrator)
            ->test(UserManagement::class)
            ->set('newName', '  New Teammate  ')
            ->set('newEmail', 'TEAMMATE@example.test')
            ->call('createUserAccount')
            ->assertHasNoErrors()
            ->assertDispatched('user-account-created');

        $user = User::query()->where('email', 'teammate@example.test')->firstOrFail();

        $this->assertSame('New Teammate', $user->name);
        $this->assertTrue($user->roles()->whereKey($ownerRole->getKey())->exists());
        $this->assertSame(5, Label::withoutGlobalScopes()->where('user_id', $user->getKey())->count());
        $project = Project::withoutGlobalScopes()->where('user_id', $user->getKey())->sole();
        $this->assertSame('My First Project', $project->name);
        $boardId = DB::table('boards')->where('project_id', $project->getKey())->value('id');

        $this->assertSame(4, DB::table('columns')->where('board_id', $boardId)->count());
    }

    public function test_administrator_cannot_create_a_duplicate_email_address(): void
    {
        [$administrator] = $this->createRolesAndAdministrator();
        User::factory()->create(['email' => 'taken@example.test']);

        Livewire::actingAs($administrator)
            ->test(UserManagement::class)
            ->set('newName', 'Another User')
            ->set('newEmail', 'TAKEN@example.test')
            ->call('createUserAccount')
            ->assertHasErrors('newEmail');

        $this->assertSame(2, User::query()->count());
    }

    public function test_administrator_can_change_another_users_role(): void
    {
        [$administrator, $ownerRole] = $this->createRolesAndAdministrator();
        $target = User::factory()->create();
        $adminRole = Role::query()->where('slug', Role::ADMIN_SLUG)->firstOrFail();

        Livewire::actingAs($administrator)
            ->test(UserManagement::class)
            ->call('updateUserRole', (string) $target->getKey(), (int) $adminRole->getKey())
            ->assertHasNoErrors()
            ->assertDispatched('user-role-updated');

        $this->assertTrue($target->fresh()->roles()->whereKey($adminRole->getKey())->exists());

        Livewire::actingAs($administrator)
            ->test(UserManagement::class)
            ->call('updateUserRole', (string) $target->getKey(), (int) $ownerRole->getKey())
            ->assertHasNoErrors();

        $this->assertTrue($target->fresh()->roles()->whereKey($ownerRole->getKey())->exists());
    }

    public function test_administrator_cannot_remove_their_own_admin_role_or_delete_their_account(): void
    {
        [$administrator, $ownerRole] = $this->createRolesAndAdministrator();

        Livewire::actingAs($administrator)
            ->test(UserManagement::class)
            ->call('updateUserRole', (string) $administrator->getKey(), (int) $ownerRole->getKey())
            ->assertHasErrors('roleId');

        Livewire::actingAs($administrator)
            ->test(UserManagement::class)
            ->call('deleteUserAccount', (string) $administrator->getKey(), $administrator->name)
            ->assertHasErrors('deleteUser');

        $this->assertModelExists($administrator);
        $this->assertTrue($administrator->fresh()->isAdmin());
    }

    public function test_administrator_can_delete_another_user_after_name_confirmation(): void
    {
        [$administrator] = $this->createRolesAndAdministrator();
        $target = User::factory()->create(['name' => 'Remove Me']);
        $project = $target->projects()->create(['name' => 'Target project']);

        Livewire::actingAs($administrator)
            ->test(UserManagement::class)
            ->call('deleteUserAccount', (string) $target->getKey(), 'Wrong name')
            ->assertHasErrors('confirmationInput');

        $this->assertModelExists($target);

        Livewire::actingAs($administrator)
            ->test(UserManagement::class)
            ->call('deleteUserAccount', (string) $target->getKey(), 'Remove Me')
            ->assertHasNoErrors()
            ->assertDispatched('user-account-deleted');

        $this->assertDatabaseMissing('users', ['id' => $target->getKey()]);
        $this->assertDatabaseMissing('projects', ['id' => $project->getKey()]);
    }

    /**
     * @return array{User, Role}
     */
    private function createRolesAndAdministrator(): array
    {
        $adminRole = Role::query()->firstOrCreate(
            ['slug' => Role::ADMIN_SLUG],
            ['name' => 'Administrator'],
        );
        $ownerRole = Role::query()->firstOrCreate(
            ['slug' => Role::PROJECT_OWNER_SLUG],
            ['name' => 'Project Owner'],
        );
        $administrator = User::factory()->create();
        $administrator->roles()->attach($adminRole->getKey());

        return [$administrator, $ownerRole];
    }
}
