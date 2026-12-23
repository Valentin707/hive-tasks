<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\ProjectDescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\CreatesBoardFixtures;
use Tests\TestCase;

class ProjectDescriptionTest extends TestCase
{
    use CreatesBoardFixtures;
    use RefreshDatabase;

    public function test_owner_can_save_a_sanitized_project_description(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user, ['description' => '<p>Old copy</p>']);

        Livewire::actingAs($user)
            ->test(ProjectDescription::class, ['projectId' => (int) $project->getKey()])
            ->call('startEditing')
            ->set('description', '<p>Useful <a href="javascript:alert(1)">link</a></p><script>alert(1)</script>')
            ->call('saveDescription')
            ->assertHasNoErrors()
            ->assertSet('isEditing', false);

        $this->assertSame('<p>Useful link</p>', $project->fresh()->description);
    }

    public function test_empty_project_description_is_saved_as_null(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user, ['description' => '<p>Old copy</p>']);

        Livewire::actingAs($user)
            ->test(ProjectDescription::class, ['projectId' => (int) $project->getKey()])
            ->set('description', '')
            ->call('saveDescription')
            ->assertHasNoErrors();

        $this->assertNull($project->fresh()->description);
    }

    public function test_project_description_is_hidden_from_another_user(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProjectFor($owner, ['description' => '<p>Private copy</p>']);
        $visitor = User::factory()->create();

        Livewire::actingAs($visitor)
            ->test(ProjectDescription::class, ['projectId' => (int) $project->getKey()])
            ->assertStatus(404);

        $this->assertSame('<p>Private copy</p>', $project->fresh()->description);
    }
}
