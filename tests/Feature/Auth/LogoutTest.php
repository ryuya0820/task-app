<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_tasks_cannot_be_opened_after_logout(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
        $this->get('/tasks')->assertRedirect('/login');
    }

    public function test_browser_history_is_cleared_on_logout(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/logout');

        $this->get('/login')->assertInertia(fn (Assert $page) => $this->assertTrue($page->toArray()['clearHistory'] ?? false));
    }

    /**
     * ブラウザが暗号化できないURLで有効にすると、画面を移動できなくなる
     */
    #[DataProvider('urls')]
    public function test_browser_history_is_encrypted_only_where_browsers_support_it(string $url, bool $encrypted): void
    {
        $this->actingAs(User::factory()->create());

        $this->get($url)->assertInertia(
            fn (Assert $page) => $this->assertSame($encrypted, $page->toArray()['encryptHistory'] ?? false),
        );
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function urls(): array
    {
        return [
            'localhost' => ['http://localhost:8000/tasks', true],
            '127.0.0.1' => ['http://127.0.0.1:8000/tasks', true],
            'https' => ['https://example.com/tasks', true],
            'http' => ['http://192.168.0.10:8000/tasks', false],
        ];
    }

    public function test_guest_cannot_logout(): void
    {
        $this->post('/logout')->assertRedirect('/login');
    }
}
