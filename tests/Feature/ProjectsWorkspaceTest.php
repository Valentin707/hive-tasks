<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\ProjectsWorkspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\CreatesBoardFixtures;
use Tests\TestCase;

class ProjectsWorkspaceTest extends TestCase
{
    use CreatesBoardFixtures;
    use RefreshDatabase;

    public function test_user_can_create_a_project_with_a_starter_board_and_safe_description(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ProjectsWorkspace::class)
            ->set('name', 'Launch Plan')
            ->set('description', '<p>Ready <script>alert(1)</script><strong>now</strong></p>')
            ->call('createProject')
            ->assertHasNoErrors()
            ->assertDispatched('project-created')
            ->assertSet('name', '')
            ->assertSet('description', '');

        $project = $user->projects()->where('name', 'Launch Plan')->firstOrFail();

        $this->assertSame('<p>Ready <strong>now</strong></p>', $project->description);
        $this->assertSame('Main Board', $project->boards()->sole()->name);
        $this->assertSame(
            ['Todo', 'In Progress', 'Done', 'Deployed'],
            $project->boards()->firstOrFail()->columns()->orderBy('position')->pluck('name')->all(),
        );
    }

    public function test_project_creation_requires_a_name_and_limits_description_length(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ProjectsWorkspace::class)
            ->set('name', '')
            ->call('createProject')
            ->assertHasErrors(['name' => 'required']);

        Livewire::actingAs($user)
            ->test(ProjectsWorkspace::class)
            ->set('name', 'Launch Plan')
            ->set('description', str_repeat('a', 20001))
            ->call('createProject')
            ->assertHasErrors(['description' => 'max']);

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_project_search_only_shows_matching_owned_projects(): void
    {
        $user = User::factory()->create();
        $this->createProjectFor($user, ['name' => 'Mobile Release']);
        $this->createProjectFor($user, ['name' => 'Internal Tools']);

        Livewire::actingAs($user)
            ->test(ProjectsWorkspace::class)
            ->set('search', 'Mobile')
            ->assertSee('Mobile Release')
            ->assertDontSee('Internal Tools');

    }

    public function test_project_deletion_requires_the_exact_name_and_removes_its_workspace(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user, ['name' => 'Archive This']);
        $board = $this->createBoardFor($project);
        $column = $this->createColumnFor($board, 'Todo', 1);
        $task = $this->createTaskFor($column, 'Clean up');

        $component = Livewire::actingAs($user)
            ->test(ProjectsWorkspace::class)
            ->call('openDeleteProjectConfirmation', (int) $project->getKey())
            ->assertDispatched('project-delete-opened');

        $component->set('projectDeleteConfirmation', 'Wrong Name')
            ->call('deleteProject')
            ->assertHasErrors('projectDeleteConfirmation');

        $this->assertDatabaseHas('projects', ['id' => $project->getKey()]);
        $this->assertDatabaseHas('tasks', ['id' => $task->getKey()]);

        $component->set('projectDeleteConfirmation', 'Archive This')
            ->call('deleteProject')
            ->assertHasNoErrors()
            ->assertDispatched('project-deleted');

        $this->assertDatabaseMissing('projects', ['id' => $project->getKey()]);
        $this->assertDatabaseMissing('tasks', ['id' => $task->getKey()]);
    }

    public function test_user_cannot_open_another_users_project_delete_confirmation(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProjectFor($owner, ['name' => 'Private Project']);
        $visitor = User::factory()->create();

        Livewire::actingAs($visitor)
            ->test(ProjectsWorkspace::class)
            ->call('openDeleteProjectConfirmation', (int) $project->getKey())
            ->assertStatus(404);

        $this->assertDatabaseHas('projects', ['id' => $project->getKey()]);
    }
}
