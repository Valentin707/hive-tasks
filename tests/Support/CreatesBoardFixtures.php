<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Board;
use App\Models\Column;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

trait CreatesBoardFixtures
{
    /**
     * @param  array{name?: string, description?: string|null}  $attributes
     */
    protected function createProjectFor(User $user, array $attributes = []): Project
    {
        return Project::withoutEvents(
            fn (): Project => $user->projects()->create(array_merge([
                'name' => 'Test Project',
                'description' => null,
            ], $attributes)),
        );
    }

    protected function createBoardFor(Project $project, string $name = 'Main Board'): Board
    {
        return $project->boards()->create(['name' => $name]);
    }

    protected function createColumnFor(
        Board $board,
        string $name,
        int $position,
        string $color = '#6366f1',
    ): Column {
        return $board->columns()->create([
            'name' => $name,
            'position' => $position,
            'color' => $color,
        ]);
    }

    protected function createTaskFor(
        Column $column,
        string $title,
        int $position = 1,
        ?string $description = null,
    ): Task {
        return $column->tasks()->create([
            'title' => $title,
            'description' => $description,
            'position' => $position,
        ]);
    }
}
