<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\PrioritySuggestionController;
use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Home', [
        'appName' => config('app.name'),
    ]);
});

// 未ログインの人だけが使える
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

// ログインした人だけが使える
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::post('/tasks/priority-suggestion', PrioritySuggestionController::class)->name('tasks.priority-suggestion');
    // can は TaskPolicy で確かめ、作成者でなければ403を返す。入力チェックより先に動く
    Route::resource('tasks', TaskController::class)->except('show')
        ->middlewareFor(['edit', 'update'], 'can:update,task')
        ->middlewareFor('destroy', 'can:delete,task');
});
