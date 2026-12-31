<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\TaskServer;
use App\Mcp\Tools\ListTasks;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListTasksTest extends TestCase
{
    use RefreshDatabase;

    public function test_tasks_are_listed_by_newest_first(): void
    {
        $old = Task::factory()->create([
            'title' => '古い', 'description' => null, 'status' => 'done', 'priority' => null, 'due_date' => null,
            'created_at' => '2026-01-01 00:00:00',
        ]);
        $newest = Task::factory()->create([
            'title' => '新しい', 'description' => '説明', 'status' => 'todo', 'priority' => 'high', 'due_date' => '2026-02-03',
            'created_at' => '2026-01-03 00:00:00',
        ]);
        // 作成日時が同じなら、後から登録したものを先にする
        $newestLater = Task::factory()->create([
            'title' => '後から', 'description' => null, 'status' => 'in_progress', 'priority' => 'low', 'due_date' => null,
            'created_at' => '2026-01-03 00:00:00',
        ]);

        TaskServer::tool(ListTasks::class)->assertOk()->assertExactStructuredContent([
            'total' => 3,
            'tasks' => [
                ['id' => $newestLater->id, 'title' => '後から', 'description' => null, 'status' => 'in_progress', 'priority' => 'low', 'due_date' => null],
                ['id' => $newest->id, 'title' => '新しい', 'description' => '説明', 'status' => 'todo', 'priority' => 'high', 'due_date' => '2026-02-03'],
                ['id' => $old->id, 'title' => '古い', 'description' => null, 'status' => 'done', 'priority' => null, 'due_date' => null],
            ],
        ]);
    }

    public function test_empty_list_is_not_an_error(): void
    {
        TaskServer::tool(ListTasks::class)->assertOk()->assertExactStructuredContent(['total' => 0, 'tasks' => []]);
    }

    public function test_tasks_can_be_filtered_by_status(): void
    {
        $todo = Task::factory()->create(['status' => 'todo']);
        Task::factory()->create(['status' => 'done']);

        TaskServer::tool(ListTasks::class, ['status' => 'todo'])
            ->assertOk()
            ->assertStructuredContentPath('total', 1)
            ->assertStructuredContentCount(1, 'tasks')
            ->assertStructuredContentPath('tasks.0.id', $todo->id);
    }

    public function test_unknown_status_is_an_error(): void
    {
        TaskServer::tool(ListTasks::class, ['status' => 'unknown'])
            ->assertHasErrors(['状態の値が正しくありません。']);
    }

    public function test_blank_status_lists_all_tasks(): void
    {
        Task::factory()->create(['status' => 'done']);

        foreach (['', ' '] as $status) {
            TaskServer::tool(ListTasks::class, ['status' => $status])->assertOk()->assertStructuredContentPath('total', 1);
        }
    }

    public function test_only_the_newest_100_tasks_are_listed_with_the_total(): void
    {
        $tasks = Task::factory()->count(101)->create(['created_at' => '2026-01-01 00:00:00']);

        TaskServer::tool(ListTasks::class)
            ->assertOk()
            ->assertStructuredContentPath('total', 101)
            ->assertStructuredContentCount(100, 'tasks')
            ->assertStructuredContentPath('tasks.0.id', $tasks->last()->id)
            ->assertStructuredContentPath('tasks.99.id', $tasks[1]->id);
    }
}
