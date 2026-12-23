<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\ProjectHub;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\CreatesBoardFixtures;
use Tests\TestCase;

class ProjectHubTest extends TestCase
{
    use CreatesBoardFixtures;
    use RefreshDatabase;

    public function test_project_hub_shows_owned_workspace_counts_and_completion(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user, ['name' => 'Roadmap']);
        $board = $this->createBoardFor($project);
        $todo = $this->createColumnFor($board, 'Todo', 1);
        $done = $this->createColumnFor($board, 'Done', 2);
        $this->createTaskFor($todo, 'Write plan');
        $this->createTaskFor($done, 'Ship update', 1);
        $this->createTaskFor($done, 'Review release', 2);
        $user->notes()->create(['title' => 'Release notes']);

        $otherUser = User::factory()->create();
        $otherProject = $this->createProjectFor($otherUser, ['name' => 'Other roadmap']);
        $otherBoard = $this->createBoardFor($otherProject);
        $otherColumn = $this->createColumnFor($otherBoard, 'Done', 1);
        $this->createTaskFor($otherColumn, 'Private task');
        $otherUser->notes()->create(['title' => 'Private note']);

        Livewire::actingAs($user)
            ->test(ProjectHub::class)
            ->assertSee('Roadmap')
            ->assertSee('2 of 3 tasks complete')
            ->assertSee('67%')
            ->assertSee('Write plan')
            ->assertDontSee('Private task')
            ->assertDontSee('Private note');
    }

    public function test_project_hub_shows_zero_completion_for_empty_workspaces(): void
    {
        $user = User::factory()->create();
        $this->createProjectFor($user, ['name' => 'Empty project']);

        Livewire::actingAs($user)
            ->test(ProjectHub::class)
            ->assertSee('Empty project')
            ->assertSee('0%')
            ->assertSee('0 of 0 tasks complete');
    }

    public function test_dashboard_route_requires_authentication(): void
    {
        $this->get(route('dashboard'))
            ->assertRedirectToRoute('login');
    }

    public function test_authenticated_user_can_open_dashboard_projects_and_notes_routes(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('home'))
            ->assertRedirectToRoute('dashboard');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Project Hub');

        $this->get(route('projects.index'))
            ->assertOk();

        $this->get(route('notes.index'))
            ->assertOk()
            ->assertSee('Notes');
    }

    public function test_board_route_rejects_a_board_from_a_different_project(): void
    {
        $user = User::factory()->create();
        $firstProject = $this->createProjectFor($user, ['name' => 'First project']);
        $secondProject = $this->createProjectFor($user, ['name' => 'Second project']);
        $board = $this->createBoardFor($secondProject);

        $this->actingAs($user)
            ->get(route('projects.board', ['project' => $firstProject, 'board' => $board]))
            ->assertNotFound();
    }

    public function test_board_route_hides_another_users_project(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProjectFor($owner);
        $board = $this->createBoardFor($project);
        $visitor = User::factory()->create();

        $this->actingAs($visitor)
            ->get(route('projects.board', ['project' => $project, 'board' => $board]))
            ->assertNotFound();
    }
}
