<?php

namespace Tests\Feature;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TaskIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_index_shows_title_status_priority_and_due_date(): void
    {
        $task = Task::factory()->create([
            'title' => '買い物',
            'status' => TaskStatus::InProgress,
            'priority' => TaskPriority::High,
            'due_date' => '2026-01-02',
        ]);

        $this->get('/tasks')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tasks/Index')
                ->has('tasks', 1)
                ->where('tasks.0.id', $task->id)
                ->where('tasks.0.title', '買い物')
                ->where('tasks.0.status', 'in_progress')
                ->where('tasks.0.priority', 'high')
                ->where('tasks.0.due_date', '2026-01-02')
                ->where('statuses', [
                    ['value' => 'todo', 'label' => '未着手'],
                    ['value' => 'in_progress', 'label' => '進行中'],
                    ['value' => 'done', 'label' => '完了'],
                ])
                ->where('priorities', [
                    ['value' => 'high', 'label' => '高'],
                    ['value' => 'medium', 'label' => '中'],
                    ['value' => 'low', 'label' => '低'],
                ]));
    }

    public function test_index_orders_tasks_by_newest_first(): void
    {
        // IDの順番と作成日時の順番をずらし、作成日時で並ぶことを確かめる
        $newest = Task::factory()->create(['created_at' => '2026-01-03 00:00:00']);
        $oldest = Task::factory()->create(['created_at' => '2026-01-01 00:00:00']);
        $middle = Task::factory()->create(['created_at' => '2026-01-02 00:00:00']);

        $this->get('/tasks')->assertInertia(fn (Assert $page) => $page
            ->where('tasks.0.id', $newest->id)
            ->where('tasks.1.id', $middle->id)
            ->where('tasks.2.id', $oldest->id));
    }

    public function test_index_puts_later_task_first_when_created_at_the_same_time(): void
    {
        $this->freezeSecond();
        $first = Task::factory()->create();
        $second = Task::factory()->create();

        $this->get('/tasks')->assertInertia(fn (Assert $page) => $page
            ->where('tasks.0.id', $second->id)
            ->where('tasks.1.id', $first->id));
    }

    public function test_index_shows_all_tasks_but_only_own_tasks_can_be_changed(): void
    {
        $user = User::factory()->create();
        $own = Task::factory()->for($user)->create(['created_at' => '2026-01-02 00:00:00']);
        $others = Task::factory()->create(['created_at' => '2026-01-01 00:00:00']);

        $this->actingAs($user)->get('/tasks')->assertInertia(fn (Assert $page) => $page
            ->has('tasks', 2)
            ->where('tasks.0.id', $own->id)
            ->where('tasks.0.can', ['update' => true, 'delete' => true])
            ->where('tasks.1.id', $others->id)
            ->where('tasks.1.can', ['update' => false, 'delete' => false]));
    }

    public function test_index_does_not_send_information_about_other_users(): void
    {
        $task = Task::factory()->create();

        $this->get('/tasks')
            ->assertInertia(fn (Assert $page) => $page->where(
                'tasks.0',
                fn ($task) => collect($task)->keys()->all() === ['id', 'title', 'status', 'priority', 'due_date', 'can'],
            ))
            ->assertDontSee($task->user->email);
    }

    public function test_index_can_be_displayed_without_tasks(): void
    {
        $this->get('/tasks')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tasks/Index')
                ->has('tasks', 0));
    }
}
