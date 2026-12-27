<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function handle(Request $request, Closure $next): Response
    {
        // ブラウザの履歴に残る画面のデータを暗号化し、ログアウト後に「戻る」で見られないようにする。
        // ブラウザは HTTPS か localhost でしか暗号化できず、それ以外で有効にすると画面を移動できなくなる
        Inertia::encryptHistory(
            $request->isSecure() || in_array($request->getHost(), ['localhost', '127.0.0.1'], true),
        );

        return parent::handle($request, $next);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            // 全画面に渡る値なので、画面に出す名前だけにする
            'auth' => [
                'user' => fn () => $request->user()?->only('id', 'name', 'email'),
            ],
        ];
    }
}
