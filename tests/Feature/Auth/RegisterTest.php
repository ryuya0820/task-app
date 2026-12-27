<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    private const INPUT = [
        'name' => '山田',
        'email' => 'yamada@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ];

    public function test_register_page_can_be_displayed(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->where('auth.user', null));
    }

    public function test_user_is_logged_in_after_registration(): void
    {
        $this->post('/register', self::INPUT)->assertRedirect('/tasks');

        $user = User::sole();
        $this->assertSame('山田', $user->name);
        $this->assertSame('yamada@example.com', $user->email);
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_is_hashed(): void
    {
        $this->post('/register', self::INPUT);

        $saved = User::sole()->getRawOriginal('password');
        $this->assertNotSame('password123', $saved);
        $this->assertTrue(Hash::check('password123', $saved));
    }

    public function test_password_can_be_eight_characters(): void
    {
        $this->post('/register', [...self::INPUT, 'password' => '12345678', 'password_confirmation' => '12345678'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registered_email_cannot_be_used_again_even_in_different_case(): void
    {
        User::factory()->create(['email' => 'yamada@example.com']);

        foreach (['yamada@example.com', 'Yamada@Example.com'] as $email) {
            $this->post('/register', [...self::INPUT, 'email' => $email])
                ->assertSessionHasErrors(['email' => 'このメールアドレスは登録済みです。']);
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertGuest();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidInputs')]
    public function test_user_cannot_register_with_invalid_input(array $input, string $field, string $message): void
    {
        $this->from('/register')
            ->post('/register', [...self::INPUT, ...$input])
            ->assertRedirect('/register')
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseEmpty('users');
        $this->assertGuest();
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'name is empty' => [['name' => ''], 'name', '名前を入力してください。'],
            'name is too long' => [['name' => str_repeat('あ', 256)], 'name', '名前は255文字以内で入力してください。'],
            'email is empty' => [['email' => ''], 'email', 'メールアドレスを入力してください。'],
            'email is not an email' => [['email' => 'yamada'], 'email', 'メールアドレスの形式が正しくありません。'],
            'email is an array' => [['email' => ['a@example.com']], 'email', 'メールアドレスは文字で入力してください。'],
            'password is empty' => [['password' => '', 'password_confirmation' => ''], 'password', 'パスワードを入力してください。'],
            'password is too short' => [['password' => '1234567', 'password_confirmation' => '1234567'], 'password', 'パスワードは8文字以上で入力してください。'],
            'confirmation is different' => [['password_confirmation' => 'password124'], 'password', '確認用のパスワードが一致しません。'],
            'confirmation is empty' => [['password_confirmation' => ''], 'password', '確認用のパスワードが一致しません。'],
        ];
    }

    public function test_logged_in_user_is_redirected_to_tasks(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/register')->assertRedirect('/tasks');
        $this->post('/register', self::INPUT)->assertRedirect('/tasks');

        $this->assertDatabaseCount('users', 1);
    }
}
