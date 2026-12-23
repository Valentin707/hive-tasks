<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\KanbanBoard;
use App\Models\Label;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\CreatesBoardFixtures;
use Tests\TestCase;

class KanbanBoardBehaviorTest extends TestCase
{
    use CreatesBoardFixtures;
    use RefreshDatabase;

    public function test_user_can_create_a_task_with_owned_labels_and_sanitized_description(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user);
        $board = $this->createBoardFor($project);
        $column = $this->createColumnFor($board, 'Todo', 1);
        $label = Label::factory()->for($user)->create(['name' => 'Feature']);

        Livewire::actingAs($user)
            ->test(KanbanBoard::class, [
                'projectId' => (int) $project->getKey(),
                'boardId' => (int) $board->getKey(),
            ])
            ->call('openTaskModal', (int) $column->getKey())
            ->set('taskTitle', 'Prepare release')
            ->set('taskDescription', '<p>Safe <script>alert(1)</script><strong>details</strong></p>')
            ->set('taskLabelIds', [(int) $label->getKey()])
            ->call('createTask')
            ->assertHasNoErrors()
            ->assertDispatched('task-created')
            ->assertSet('taskColumnId', null);

        $task = $column->tasks()->sole();

        $this->assertSame('Prepare release', $task->title);
        $this->assertSame('<p>Safe <strong>details</strong></p>', $task->description);
        $this->assertSame(1, (int) $task->position);
        $this->assertDatabaseHas('label_task', [
            'task_id' => $task->getKey(),
            'label_id' => $label->getKey(),
        ]);
    }

    public function test_user_cannot_create_a_task_with_another_users_label(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user);
        $board = $this->createBoardFor($project);
        $column = $this->createColumnFor($board, 'Todo', 1);
        $otherUser = User::factory()->create();
        $foreignLabel = Label::factory()->for($otherUser)->create();

        Livewire::actingAs($user)
            ->test(KanbanBoard::class, ['projectId' => (int) $project->getKey()])
            ->call('openTaskModal', (int) $column->getKey())
            ->set('taskTitle', 'Should not save')
            ->set('taskLabelIds', [(int) $foreignLabel->getKey()])
            ->call('createTask')
            ->assertHasErrors('taskLabelIds');

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_user_can_update_and_delete_a_task(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user);
        $board = $this->createBoardFor($project);
        $column = $this->createColumnFor($board, 'Todo', 1);
        $task = $this->createTaskFor($column, 'Old title', description: 'Old description');
        $label = Label::factory()->for($user)->create(['name' => 'Urgent']);

        Livewire::actingAs($user)
            ->test(KanbanBoard::class, ['projectId' => (int) $project->getKey()])
            ->call('openTaskEditModal', (int) $task->getKey())
            ->set('editTaskTitle', 'New title')
            ->set('editTaskDescription', '<p>New <script>alert(1)</script>description</p>')
            ->set('editTaskLabelIds', [(int) $label->getKey()])
            ->call('updateTask')
            ->assertHasNoErrors()
            ->assertDispatched('task-updated')
            ->assertSet('editingTaskId', null);

        $this->assertDatabaseHas('tasks', [
            'id' => $task->getKey(),
            'title' => 'New title',
            'description' => '<p>New description</p>',
        ]);
        $this->assertDatabaseHas('label_task', [
            'task_id' => $task->getKey(),
            'label_id' => $label->getKey(),
        ]);

        Livewire::actingAs($user)
            ->test(KanbanBoard::class, ['projectId' => (int) $project->getKey()])
            ->call('deleteTask', (int) $task->getKey())
            ->assertDispatched('task-deleted');

        $this->assertDatabaseMissing('tasks', ['id' => $task->getKey()]);
    }

    public function test_user_can_add_edit_toggle_and_delete_checklist_items(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user);
        $board = $this->createBoardFor($project);
        $column = $this->createColumnFor($board, 'Todo', 1);
        $task = $this->createTaskFor($column, 'Prepare release');

        $component = Livewire::actingAs($user)
            ->test(KanbanBoard::class, ['projectId' => (int) $project->getKey()])
            ->call('addChecklistItem', (int) $task->getKey());

        $item = $task->checklists()->sole();

        $component->call('toggleChecklistState', (int) $item->getKey())
            ->call('updateChecklistItemTitle', (int) $item->getKey(), 'Confirm rollout')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('checklist_items', [
            'id' => $item->getKey(),
            'title' => 'Confirm rollout',
            'is_completed' => true,
        ]);

        $component->call('deleteChecklistItem', (int) $item->getKey());

        $this->assertDatabaseMissing('checklist_items', ['id' => $item->getKey()]);
    }

    public function test_user_can_create_update_and_confirm_column_deletion(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user);
        $board = $this->createBoardFor($project);
        $firstColumn = $this->createColumnFor($board, 'Todo', 1);
        $task = $this->createTaskFor($firstColumn, 'Remove with column');

        $component = Livewire::actingAs($user)
            ->test(KanbanBoard::class, ['projectId' => (int) $project->getKey()])
            ->call('openCreateColumnModal', (int) $board->getKey())
            ->set('newColumnName', 'Review')
            ->call('createColumn')
            ->assertHasNoErrors()
            ->assertDispatched('column-created');

        $column = $board->columns()->where('name', 'Review')->firstOrFail();
        $this->assertSame(2, (int) $column->position);

        $component->call('openEditColumnModal', (int) $column->getKey())
            ->set('editColumnName', 'Quality Review')
            ->set('editColumnColor', 'blue')
            ->call('updateColumn')
            ->assertHasErrors('editColumnColor');

        $component->set('editColumnColor', '#123abc')
            ->call('updateColumn')
            ->assertHasNoErrors()
            ->assertDispatched('column-updated');

        $this->assertDatabaseHas('columns', [
            'id' => $column->getKey(),
            'name' => 'Quality Review',
            'color' => '#123abc',
        ]);

        $component->call('openDeleteColumnConfirmation', (int) $firstColumn->getKey())
            ->set('columnDeleteConfirmation', 'DELETE')
            ->call('deleteColumn')
            ->assertHasErrors('columnDeleteConfirmation');

        $this->assertDatabaseHas('columns', ['id' => $firstColumn->getKey()]);

        $component->set('columnDeleteConfirmation', 'confirm')
            ->call('deleteColumn')
            ->assertHasNoErrors()
            ->assertDispatched('column-deleted');

        $this->assertDatabaseMissing('columns', ['id' => $firstColumn->getKey()]);
        $this->assertDatabaseMissing('tasks', ['id' => $task->getKey()]);
    }

    public function test_user_can_move_a_task_between_columns_and_positions_are_compacted(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user);
        $board = $this->createBoardFor($project);
        $todo = $this->createColumnFor($board, 'Todo', 1);
        $doing = $this->createColumnFor($board, 'In Progress', 2);
        $firstTask = $this->createTaskFor($todo, 'First');
        $secondTask = $this->createTaskFor($todo, 'Second', 2);
        $existingTask = $this->createTaskFor($doing, 'Already here');

        Livewire::actingAs($user)
            ->test(KanbanBoard::class, ['projectId' => (int) $project->getKey()])
            ->call('updateCardOrder', (int) $secondTask->getKey(), (int) $doing->getKey(), 0)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('tasks', [
            'id' => $secondTask->getKey(),
            'column_id' => $doing->getKey(),
            'position' => 1,
        ]);
        $this->assertDatabaseHas('tasks', [
            'id' => $existingTask->getKey(),
            'position' => 2,
        ]);
        $this->assertDatabaseHas('tasks', [
            'id' => $firstTask->getKey(),
            'position' => 1,
        ]);
    }

    public function test_user_cannot_modify_a_task_on_another_users_board(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProjectFor($owner);
        $board = $this->createBoardFor($project);
        $column = $this->createColumnFor($board, 'Todo', 1);
        $task = $this->createTaskFor($column, 'Private task');
        $visitor = User::factory()->create();
        $visitorProject = $this->createProjectFor($visitor, ['name' => 'Visitor project']);

        Livewire::actingAs($visitor)
            ->test(KanbanBoard::class, ['projectId' => (int) $visitorProject->getKey()])
            ->call('deleteTask', (int) $task->getKey())
            ->assertStatus(404);

        $this->assertDatabaseHas('tasks', ['id' => $task->getKey()]);
    }
}
