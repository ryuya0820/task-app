<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskDestroyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_only_the_specified_task_is_deleted(): void
    {
        $task = Task::factory()->for($this->user)->create();
        $other = Task::factory()->for($this->user)->create();

        $this->delete("/tasks/{$task->id}")->assertRedirect('/tasks');

        $this->assertModelMissing($task);
        $this->assertModelExists($other);
    }

    public function test_deleting_missing_task_returns_404(): void
    {
        $this->delete('/tasks/999')->assertNotFound();
    }
}
