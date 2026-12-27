<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private const FAILED = 'メールアドレスまたはパスワードが正しくありません。';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'name' => '山田',
            'email' => 'yamada@example.com',
            'password' => 'password123',
        ]);
    }

    private function login(string $password = 'password123', string $email = 'yamada@example.com', string $ip = '192.0.2.1'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/login', ['email' => $email, 'password' => $password]);
    }

    private function failTimes(int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->login('wrong-password')->assertSessionHasErrors(['email' => self::FAILED]);
        }
    }

    public function test_login_page_can_be_displayed(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    }

    public function test_user_can_login(): void
    {
        $this->login()->assertRedirect('/tasks');

        $this->assertAuthenticatedAs($this->user);
    }

    public function test_email_is_case_insensitive(): void
    {
        $this->login(email: 'Yamada@Example.com')->assertRedirect('/tasks');

        $this->assertAuthenticatedAs($this->user);
    }

    public function test_session_id_changes_on_login(): void
    {
        $this->get('/login');
        $before = session()->getId();

        $this->login();

        $this->assertNotSame($before, session()->getId());
    }

    public function test_wrong_password_and_unknown_email_show_the_same_error(): void
    {
        $this->login('wrong-password')->assertSessionHasErrors(['email' => self::FAILED]);
        $this->login(email: 'unknown@example.com')->assertSessionHasErrors(['email' => self::FAILED]);

        $this->assertGuest();
    }

    public function test_email_and_password_are_required(): void
    {
        $this->login('', '')->assertSessionHasErrors([
            'email' => 'メールアドレスを入力してください。',
            'password' => 'パスワードを入力してください。',
        ]);
    }

    public function test_login_is_locked_for_one_minute_after_five_failures(): void
    {
        $this->freezeSecond();
        $this->failTimes(5);

        // 正しいパスワードでもログインできない
        $this->login()->assertSessionHasErrors(['email' => 'ログインの失敗が続いたため、60秒後にもう一度お試しください。']);
        $this->travel(59)->seconds();
        $this->login()->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(1)->seconds();
        $this->login()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_lock_lasts_one_minute_from_the_fifth_failure(): void
    {
        $this->freezeSecond();
        $this->failTimes(4);
        $this->travel(50)->seconds();
        $this->failTimes(1);

        $this->travel(59)->seconds();
        $this->login()->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_is_not_locked_after_four_failures(): void
    {
        $this->failTimes(4);

        $this->login()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_successful_login_resets_failures(): void
    {
        $this->failTimes(4);
        $this->login();
        $this->post('/logout');
        $this->failTimes(4);

        $this->login()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_lock_does_not_affect_other_ip_or_other_email(): void
    {
        $other = User::factory()->create(['email' => 'suzuki@example.com', 'password' => 'password123']);
        $this->failTimes(5);

        $this->login(email: 'suzuki@example.com');
        $this->assertAuthenticatedAs($other);
        $this->post('/logout');

        $this->login(ip: '192.0.2.2');
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_logged_in_user_is_redirected_to_tasks(): void
    {
        $this->actingAs($this->user)->get('/login')->assertRedirect('/tasks');
    }

    public function test_only_name_is_shared_with_pages(): void
    {
        $this->actingAs($this->user)
            ->get('/tasks')
            ->assertInertia(fn (Assert $page) => $page->where('auth', ['user' => ['name' => '山田']]))
            ->assertDontSee('yamada@example.com')
            ->assertDontSee($this->user->password);
    }
}
