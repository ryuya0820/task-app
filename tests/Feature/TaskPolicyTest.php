<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 他人のタスクは、URLやリクエストを直接送っても変えられない
 */
class TaskPolicyTest extends TestCase
{
    use RefreshDatabase;

    private Task $othersTask;

    protected function setUp(): void
    {
        parent::setUp();

        $this->othersTask = Task::factory()->create(['title' => '変更前']);
        $this->actingAs(User::factory()->create());
    }

    public function test_edit_page_of_others_task_is_forbidden(): void
    {
        $this->get("/tasks/{$this->othersTask->id}/edit")->assertForbidden()->assertDontSee('変更前');
    }

    public function test_others_task_cannot_be_updated(): void
    {
        $this->put("/tasks/{$this->othersTask->id}", ['title' => '変更後'])->assertForbidden();

        $this->assertSame('変更前', $this->othersTask->refresh()->title);
    }

    public function test_permission_is_checked_before_input(): void
    {
        $this->put("/tasks/{$this->othersTask->id}", ['title' => ''])
            ->assertForbidden()
            ->assertSessionHasNoErrors();
    }

    public function test_others_task_cannot_be_taken_over(): void
    {
        $owner = $this->othersTask->user_id;

        $this->put("/tasks/{$this->othersTask->id}", ['title' => '変更後', 'user_id' => auth()->id()])->assertForbidden();

        $this->assertSame($owner, $this->othersTask->refresh()->user_id);
    }

    public function test_others_task_cannot_be_deleted(): void
    {
        $this->delete("/tasks/{$this->othersTask->id}")->assertForbidden();

        $this->assertModelExists($this->othersTask);
    }
}
