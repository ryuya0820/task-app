<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // ログイン前のセッションIDを使い回さない（セッション固定攻撃を防ぐ）
        $request->session()->regenerate();

        // ログイン画面に移される前に開こうとしていた画面へ戻す。なければタスク一覧
        return redirect()->intended(route('tasks.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // ブラウザの「戻る」で、ログイン中に見ていたタスクが表示されないようにする
        Inertia::clearHistory();

        return to_route('login');
    }
}
