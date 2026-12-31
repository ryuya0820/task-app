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

class TaskStoreTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_create_page_can_be_displayed(): void
    {
        $this->get('/tasks/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tasks/Create')
                ->has('statuses', 3)
                ->has('priorities', 3));
    }

    public function test_task_can_be_created_with_all_fields(): void
    {
        $this->post('/tasks', [
            'title' => '買い物',
            'description' => '牛乳を買う',
            'status' => 'done',
            'priority' => 'high',
            'due_date' => '2020-01-02', // 過去の日付も登録できる
        ])->assertRedirect('/tasks');

        $task = Task::sole();
        $this->assertSame('買い物', $task->title);
        $this->assertSame('牛乳を買う', $task->description);
        $this->assertSame(TaskStatus::Done, $task->status);
        $this->assertSame(TaskPriority::High, $task->priority);
        $this->assertSame('2020-01-02', $task->due_date->toDateString());
    }

    public function test_task_created_with_only_title_is_todo(): void
    {
        $this->post('/tasks', ['title' => '買い物'])->assertRedirect('/tasks');

        $this->assertDatabaseCount('tasks', 1);
        $this->assertDatabaseHas('tasks', [
            'title' => '買い物',
            'description' => null,
            'status' => 'todo',
            'priority' => null,
            'due_date' => null,
        ]);
    }

    public function test_owner_is_always_the_logged_in_user(): void
    {
        $other = User::factory()->create();

        $this->post('/tasks', ['title' => '買い物', 'user_id' => $other->id])->assertRedirect('/tasks');

        $this->assertSame($this->user->id, Task::sole()->user_id);
    }

    public function test_title_and_description_can_be_saved_at_max_length(): void
    {
        $title = str_repeat('あ', 255);
        $description = str_repeat('い', 1000);

        $this->post('/tasks', ['title' => $title, 'description' => $description])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('tasks', ['title' => $title, 'description' => $description]);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidInputs')]
    public function test_task_cannot_be_created_with_invalid_input(array $input, string $field, string $message): void
    {
        $this->from('/tasks/create')
            ->post('/tasks', [...['title' => '買い物'], ...$input])
            ->assertRedirect('/tasks/create')
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseEmpty('tasks');
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'title is empty' => [['title' => ''], 'title', 'タイトルを入力してください。'],
            'title is only spaces' => [['title' => '   '], 'title', 'タイトルを入力してください。'],
            'title is too long' => [['title' => str_repeat('あ', 256)], 'title', 'タイトルは255文字以内で入力してください。'],
            'description is too long' => [['description' => str_repeat('あ', 1001)], 'description', '説明は1000文字以内で入力してください。'],
            'status is empty' => [['status' => ''], 'status', '状態を選択してください。'],
            'status is unknown' => [['status' => 'unknown'], 'status', '状態の値が正しくありません。'],
            'priority is unknown' => [['priority' => 'unknown'], 'priority', '優先度の値が正しくありません。'],
            'due date is not a date' => [['due_date' => 'abc'], 'due_date', '期限は正しい日付で入力してください。'],
            'due date does not exist' => [['due_date' => '2026-02-30'], 'due_date', '期限は正しい日付で入力してください。'],
        ];
    }
}
