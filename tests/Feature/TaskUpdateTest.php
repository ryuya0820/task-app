<?php

namespace Tests\Feature;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TaskUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_edit_page_has_current_values(): void
    {
        $task = Task::factory()->for($this->user)->create([
            'title' => '買い物',
            'description' => '牛乳を買う',
            'status' => TaskStatus::InProgress,
            'priority' => TaskPriority::Low,
            'due_date' => '2026-01-02',
        ]);

        $this->get("/tasks/{$task->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tasks/Edit')
                ->where('task', [
                    'id' => $task->id,
                    'title' => '買い物',
                    'description' => '牛乳を買う',
                    'status' => 'in_progress',
                    'priority' => 'low',
                    'due_date' => '2026-01-02',
                ])
                ->has('statuses', 3)
                ->has('priorities', 3));
    }

    public function test_edit_page_can_be_displayed_without_due_date(): void
    {
        $task = Task::factory()->for($this->user)->create(['due_date' => null]);

        $this->get("/tasks/{$task->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('task.due_date', null));
    }

    public function test_only_the_specified_task_is_updated(): void
    {
        $task = Task::factory()->for($this->user)->create(['priority' => null]);
        $other = Task::factory()->for($this->user)->create(['title' => '別のタスク']);

        $this->put("/tasks/{$task->id}", [
            'title' => '変更後',
            'description' => '変更後の説明',
            'status' => 'done',
            'priority' => 'medium',
            'due_date' => '2026-03-04',
        ])->assertRedirect('/tasks');

        $task->refresh();
        $this->assertSame('変更後', $task->title);
        $this->assertSame('変更後の説明', $task->description);
        $this->assertSame(TaskStatus::Done, $task->status);
        $this->assertSame(TaskPriority::Medium, $task->priority);
        $this->assertSame('2026-03-04', $task->due_date->toDateString());
        $this->assertSame('別のタスク', $other->refresh()->title);
    }

    public function test_optional_fields_can_be_cleared(): void
    {
        $task = Task::factory()->for($this->user)->create(['description' => '説明', 'priority' => 'high', 'due_date' => '2026-01-02']);

        $this->put("/tasks/{$task->id}", [
            'title' => '買い物',
            'description' => '',
            'status' => 'todo',
            'priority' => '',
            'due_date' => '',
        ])->assertRedirect('/tasks');

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'description' => null, 'priority' => null, 'due_date' => null]);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidInputs')]
    public function test_task_cannot_be_updated_with_invalid_input(array $input, string $field): void
    {
        $task = Task::factory()->for($this->user)->create(['title' => '変更前']);

        $this->from("/tasks/{$task->id}/edit")
            ->put("/tasks/{$task->id}", [...['title' => '変更後'], ...$input])
            ->assertRedirect("/tasks/{$task->id}/edit")
            ->assertSessionHasErrors($field);

        $this->assertSame('変更前', $task->refresh()->title);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'title is empty' => [['title' => ''], 'title'],
            'title is too long' => [['title' => str_repeat('あ', 256)], 'title'],
            'description is too long' => [['description' => str_repeat('あ', 1001)], 'description'],
            'status is unknown' => [['status' => 'unknown'], 'status'],
            'priority is unknown' => [['priority' => 'unknown'], 'priority'],
            'due date is not a date' => [['due_date' => 'abc'], 'due_date'],
        ];
    }

    public function test_owner_cannot_be_changed(): void
    {
        $task = Task::factory()->for($this->user)->create();

        $this->put("/tasks/{$task->id}", ['title' => '変更後', 'user_id' => User::factory()->create()->id])
            ->assertRedirect('/tasks');

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'title' => '変更後', 'user_id' => $this->user->id]);
    }

    public function test_edit_page_of_missing_task_returns_404(): void
    {
        $this->get('/tasks/999/edit')->assertNotFound();
    }

    public function test_updating_missing_task_returns_404(): void
    {
        $this->put('/tasks/999', ['title' => '買い物'])->assertNotFound();
    }
}
