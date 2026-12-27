<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    private const MAX_FAILURES = 5;

    private const LOCK_SECONDS = 60;

    // 失敗した回数を覚えておく時間
    private const REMEMBER_FAILURES_SECONDS = 3600;

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'メールアドレスを入力してください。',
            'email.string' => 'メールアドレスは文字で入力してください。',
            'password.required' => 'パスワードを入力してください。',
            'password.string' => 'パスワードは文字で入力してください。',
        ];
    }

    /**
     * メールアドレスとパスワードを確かめて、ログインする
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $failuresKey = 'login-failures:'.$this->throttleKey();
        $lockKey = 'login-lock:'.$this->throttleKey();

        if (RateLimiter::tooManyAttempts($lockKey, 1)) {
            throw ValidationException::withMessages([
                'email' => 'ログインの失敗が続いたため、'.RateLimiter::availableIn($lockKey).'秒後にもう一度お試しください。',
            ]);
        }

        if (Auth::attempt($this->safe()->only(['email', 'password']))) {
            RateLimiter::clear($failuresKey);

            return;
        }

        if (RateLimiter::hit($failuresKey, self::REMEMBER_FAILURES_SECONDS) >= self::MAX_FAILURES) {
            RateLimiter::clear($failuresKey);
            RateLimiter::hit($lockKey, self::LOCK_SECONDS);
        }

        // 登録済みのメールアドレスかどうかを知られないよう、どちらが違うかは伝えない
        throw ValidationException::withMessages([
            'email' => 'メールアドレスまたはパスワードが正しくありません。',
        ]);
    }

    /**
     * 失敗の回数は、メールアドレスと接続元（IPアドレス）の組み合わせごとに数える
     */
    private function throttleKey(): string
    {
        // MySQL は「é」と「e」を同じとみなすので、transliterate でそろえてから数える。
        // 長いメールアドレスでもキャッシュのキーに収まるよう、ハッシュにする
        return hash('sha256', Str::transliterate($this->validated('email')).'|'.$this->ip());
    }
}
