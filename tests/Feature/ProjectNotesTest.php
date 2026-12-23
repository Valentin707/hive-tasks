<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\ProjectNotes;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\CreatesBoardFixtures;
use Tests\TestCase;

class ProjectNotesTest extends TestCase
{
    use CreatesBoardFixtures;
    use RefreshDatabase;

    public function test_owner_can_create_a_note_for_a_project(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $project = $this->createProjectFor($user);

        Livewire::actingAs($user)
            ->test(ProjectNotes::class, ['projectId' => (int) $project->getKey()])
            ->set('newNoteTitle', 'Release notes')
            ->set('newNoteContent', '<p>Ready <script>alert(1)</script><strong>to ship</strong></p>')
            ->call('createNote')
            ->assertHasNoErrors()
            ->assertDispatched('note-created');

        $note = $project->notes()->sole();

        $this->assertSame('Release notes', $note->title);
        $this->assertSame('<p>Ready <strong>to ship</strong></p>', $note->content);
        $this->assertSame((int) $note->getKey(), (int) $project->notes()->value('id'));
    }

    public function test_project_note_title_is_required(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user);

        Livewire::actingAs($user)
            ->test(ProjectNotes::class, ['projectId' => (int) $project->getKey()])
            ->set('newNoteTitle', '')
            ->call('createNote')
            ->assertHasErrors(['newNoteTitle' => 'required']);

        $this->assertDatabaseCount('notes', 0);
    }

    public function test_owner_can_edit_and_delete_a_project_note(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $project = $this->createProjectFor($user);
        $note = $project->notes()->create(['title' => 'Draft', 'content' => '<p>Old</p>']);

        Livewire::actingAs($user)
            ->test(ProjectNotes::class, ['projectId' => (int) $project->getKey()])
            ->call('editNote', (int) $note->getKey())
            ->set('noteTitle', 'Published')
            ->set('noteContent', '<p>New <script>alert(1)</script>copy</p>')
            ->call('saveNoteEdits')
            ->assertHasNoErrors()
            ->assertSet('isEditingNote', false);

        $this->assertDatabaseHas('notes', [
            'id' => $note->getKey(),
            'title' => 'Published',
            'content' => '<p>New copy</p>',
        ]);

        Livewire::actingAs($user)
            ->test(ProjectNotes::class, ['projectId' => (int) $project->getKey()])
            ->call('deleteNote', (int) $note->getKey());

        $this->assertDatabaseMissing('notes', ['id' => $note->getKey()]);
    }

    public function test_user_cannot_open_another_users_project_notes(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $project = $this->createProjectFor($owner);
        $project->notes()->create(['title' => 'Private note']);
        $visitor = User::factory()->create();

        Livewire::actingAs($visitor)
            ->test(ProjectNotes::class, ['projectId' => (int) $project->getKey()])
            ->assertStatus(404);

        $this->assertDatabaseHas('notes', ['title' => 'Private note']);
    }

    public function test_project_notes_search_stays_within_the_project(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $project = $this->createProjectFor($user);
        $project->notes()->create(['title' => 'Deploy checklist']);
        $project->notes()->create(['title' => 'Design sketch']);

        Livewire::actingAs($user)
            ->test(ProjectNotes::class, ['projectId' => (int) $project->getKey()])
            ->set('search', 'Deploy')
            ->assertSee('Deploy checklist')
            ->assertDontSee('Design sketch');
    }
}
