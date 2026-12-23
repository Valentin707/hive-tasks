<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\NotesWorkspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\CreatesBoardFixtures;
use Tests\TestCase;

class NotesWorkspaceTest extends TestCase
{
    use CreatesBoardFixtures;
    use RefreshDatabase;

    public function test_user_can_create_a_sanitized_personal_note(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(NotesWorkspace::class)
            ->set('newNoteTitle', 'Daily log')
            ->set('newNoteContent', '<p>Useful <script>alert(1)</script><em>details</em></p>')
            ->call('createNote')
            ->assertHasNoErrors()
            ->assertDispatched('note-created');

        $note = $user->notes()->sole();

        $this->assertSame('Daily log', $note->title);
        $this->assertSame('<p>Useful <em>details</em></p>', $note->content);
        $this->assertNull($note->project_id);
    }

    public function test_user_can_edit_and_delete_the_selected_note(): void
    {
        $user = User::factory()->create();
        $note = $user->notes()->create(['title' => 'Draft', 'content' => 'Old copy']);

        Livewire::actingAs($user)
            ->test(NotesWorkspace::class)
            ->call('editNote', (int) $note->getKey())
            ->set('noteTitle', 'Final copy')
            ->set('noteContent', '<p>Saved <script>alert(1)</script> safely</p>')
            ->call('saveNoteEdits')
            ->assertHasNoErrors()
            ->assertSet('isEditingNote', false);

        $this->assertDatabaseHas('notes', [
            'id' => $note->getKey(),
            'title' => 'Final copy',
            'content' => '<p>Saved  safely</p>',
        ]);

        Livewire::actingAs($user)
            ->test(NotesWorkspace::class)
            ->call('selectNote', (int) $note->getKey())
            ->call('deleteNote', (int) $note->getKey())
            ->assertSet('selectedNoteId', null)
            ->assertSet('noteTitle', '');

        $this->assertDatabaseMissing('notes', ['id' => $note->getKey()]);
    }

    public function test_user_can_assign_a_note_to_an_owned_project(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user, ['name' => 'Roadmap']);
        $note = $user->notes()->create(['title' => 'Milestones']);

        Livewire::actingAs($user)
            ->test(NotesWorkspace::class)
            ->call('selectNote', (int) $note->getKey())
            ->call('updateNoteProject', (int) $project->getKey())
            ->assertHasNoErrors();

        $this->assertDatabaseHas('notes', [
            'id' => $note->getKey(),
            'project_id' => $project->getKey(),
        ]);
    }

    public function test_user_cannot_assign_a_note_to_another_users_project(): void
    {
        $user = User::factory()->create();
        $note = $user->notes()->create(['title' => 'Private note']);
        $otherUser = User::factory()->create();
        $otherProject = $this->createProjectFor($otherUser, ['name' => 'Private project']);

        Livewire::actingAs($user)
            ->test(NotesWorkspace::class)
            ->call('selectNote', (int) $note->getKey())
            ->call('updateNoteProject', (int) $otherProject->getKey())
            ->assertHasErrors('projectId');

        $this->assertDatabaseHas('notes', [
            'id' => $note->getKey(),
            'project_id' => null,
        ]);
    }

    public function test_user_cannot_select_another_users_note(): void
    {
        $owner = User::factory()->create();
        $note = $owner->notes()->create(['title' => 'Private note']);
        $visitor = User::factory()->create();

        Livewire::actingAs($visitor)
            ->test(NotesWorkspace::class)
            ->call('selectNote', (int) $note->getKey())
            ->assertStatus(404);

        $this->assertDatabaseHas('notes', ['id' => $note->getKey()]);
    }
}
