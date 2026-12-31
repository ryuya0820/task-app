<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\TaskServer;
use App\Mcp\Tools\CreateTask;
use App\Mcp\Tools\ListTasks;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreateTaskTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // 最初のユーザーではない人を指定し、指定した人が作成者になることを確かめる
        User::factory()->create();
        $this->user = User::factory()->create();
        config(['services.task_mcp.user_email' => $this->user->email]);
    }

    public function test_task_is_created_and_shown_on_the_index_page(): void
    {
        $input = ['title' => '買い物', 'description' => '牛乳を買う', 'status' => 'in_progress', 'priority' => 'high', 'due_date' => '2026-02-03'];

        $response = TaskServer::tool(CreateTask::class, $input)->assertOk();

        $task = Task::sole();
        $response->assertExactStructuredContent(['task' => ['id' => $task->id, ...$input]]);
        $this->assertDatabaseHas('tasks', ['title' => '買い物', 'description' => '牛乳を買う', 'status' => 'in_progress', 'priority' => 'high']);
        $this->assertSame('2026-02-03', $task->due_date->toDateString());

        $this->actingAs($this->user)->get('/tasks')->assertInertia(fn (Assert $page) => $page
            ->has('tasks', 1)
            ->where('tasks.0.title', '買い物')
            ->where('tasks.0.can', ['update' => true, 'delete' => true]));
    }

    public function test_task_created_with_only_title_has_the_same_defaults_as_the_screen(): void
    {
        TaskServer::tool(CreateTask::class, ['title' => '買い物'])->assertOk()->assertExactStructuredContent(['task' => [
            'id' => Task::sole()->id, 'title' => '買い物', 'description' => null, 'status' => 'todo', 'priority' => null, 'due_date' => null,
        ]]);
    }

    public function test_spaces_and_empty_strings_are_handled_like_the_screen(): void
    {
        TaskServer::tool(CreateTask::class, ['title' => " 買い物\n", 'description' => '0', 'priority' => '', 'due_date' => ' '])->assertOk();

        $this->assertDatabaseHas('tasks', ['title' => '買い物', 'description' => '0', 'priority' => null, 'due_date' => null]);
    }

    #[DataProvider('missingUsers')]
    public function test_task_is_not_created_without_the_configured_user(?string $email): void
    {
        config(['services.task_mcp.user_email' => $email]);

        $response = TaskServer::tool(CreateTask::class, ['title' => '買い物']);

        $response->assertHasErrors()->assertSee('MCP_USER_EMAIL');
        $this->assertDatabaseEmpty('tasks');
        TaskServer::tool(ListTasks::class)->assertOk();
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function missingUsers(): array
    {
        return ['not set' => [null], 'empty' => [''], 'not registered' => ['nobody@example.com']];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidInputs')]
    public function test_task_is_not_created_with_invalid_input(array $input, string $message): void
    {
        TaskServer::tool(CreateTask::class, [...['title' => '買い物'], ...$input])->assertHasErrors([$message]);

        $this->assertDatabaseEmpty('tasks');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'title is empty' => [['title' => ''], 'タイトルを入力してください。'],
            'title is only spaces' => [['title' => ' 　'], 'タイトルを入力してください。'],
            'title is not a string' => [['title' => ['買い物']], 'タイトルは文字で入力してください。'],
            'title is too long' => [['title' => str_repeat('あ', 256)], 'タイトルは255文字以内で入力してください。'],
            'description is too long' => [['description' => str_repeat('あ', 1001)], '説明は1000文字以内で入力してください。'],
            'status is unknown' => [['status' => 'unknown'], '状態の値が正しくありません。'],
            'priority is unknown' => [['priority' => 'unknown'], '優先度の値が正しくありません。'],
            'due date is not a date' => [['due_date' => '明日'], '期限は正しい日付で入力してください。'],
        ];
    }
}
