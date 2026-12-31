<?php

namespace Tests\Feature\Auth;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuestAccessTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('taskPages')]
    public function test_guest_returns_to_the_requested_page_after_login(string $path): void
    {
        $user = User::factory()->create();
        Task::factory()->for($user)->create(['id' => 1]);

        $this->get($path)->assertRedirect('/login');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect($path);
        $this->get($path)->assertOk();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function taskPages(): array
    {
        return [
            'index' => ['/tasks'],
            'create' => ['/tasks/create'],
            'edit' => ['/tasks/1/edit'],
        ];
    }

    public function test_guest_cannot_create_task(): void
    {
        $this->post('/tasks', ['title' => '買い物'])->assertRedirect('/login');

        $this->assertDatabaseEmpty('tasks');
    }

    public function test_guest_cannot_update_task(): void
    {
        $task = Task::factory()->create(['title' => '変更前']);

        $this->put("/tasks/{$task->id}", ['title' => '変更後'])->assertRedirect('/login');

        $this->assertSame('変更前', $task->refresh()->title);
    }

    public function test_guest_cannot_delete_task(): void
    {
        $task = Task::factory()->create();

        $this->delete("/tasks/{$task->id}")->assertRedirect('/login');

        $this->assertModelExists($task);
    }

    public function test_guest_cannot_tell_whether_a_task_exists(): void
    {
        $this->get('/tasks/999/edit')->assertRedirect('/login');
    }

    /**
     * 302 のままだと、ブラウザが PUT や DELETE でログイン画面へ移動してしまう
     */
    public function test_update_and_delete_from_the_screen_redirect_to_login_with_get(): void
    {
        $task = Task::factory()->create();

        foreach (['PUT', 'DELETE'] as $method) {
            $this->call($method, "/tasks/{$task->id}", server: ['HTTP_X_INERTIA' => 'true'])
                ->assertStatus(303)
                ->assertRedirect('/login');
        }
    }
}
