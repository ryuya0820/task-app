<?php

namespace Tests\Feature;

use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskDestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_specified_task_is_deleted(): void
    {
        $task = Task::factory()->create();
        $other = Task::factory()->create();

        $this->delete("/tasks/{$task->id}")->assertRedirect('/tasks');

        $this->assertModelMissing($task);
        $this->assertModelExists($other);
    }

    public function test_deleting_missing_task_returns_404(): void
    {
        $this->delete('/tasks/999')->assertNotFound();
    }
}
