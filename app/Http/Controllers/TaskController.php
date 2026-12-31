<?php

namespace App\Http\Controllers;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Http\Requests\TaskRequest;
use App\Models\Task;
use App\Services\PrioritySuggester;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Tasks/Index', [
            'tasks' => Task::query()
                ->latest()
                ->latest('id')
                ->get(['id', 'user_id', 'title', 'status', 'priority', 'due_date'])
                ->map(fn (Task $task) => [
                    ...$task->only(['id', 'title', 'status', 'priority']),
                    'due_date' => $task->due_date?->format('Y-m-d'),
                    // ボタンを出すかどうかだけに使う。実際に止めるのは routes/web.php の can
                    'can' => [
                        'update' => $request->user()->can('update', $task),
                        'delete' => $request->user()->can('delete', $task),
                    ],
                ]),
            'statuses' => TaskStatus::options(),
            'priorities' => TaskPriority::options(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Tasks/Create', [
            'statuses' => TaskStatus::options(),
            'priorities' => TaskPriority::options(),
            'canSuggestPriority' => PrioritySuggester::isAvailable(),
        ]);
    }

    public function store(TaskRequest $request): RedirectResponse
    {
        $request->user()->tasks()->create($request->validated());

        return to_route('tasks.index');
    }

    public function edit(Task $task): Response
    {
        return Inertia::render('Tasks/Edit', [
            'task' => $task->only(['id', 'title', 'description', 'status', 'priority'])
                + ['due_date' => $task->due_date?->format('Y-m-d')],
            'statuses' => TaskStatus::options(),
            'priorities' => TaskPriority::options(),
            'canSuggestPriority' => PrioritySuggester::isAvailable(),
        ]);
    }

    public function update(TaskRequest $request, Task $task): RedirectResponse
    {
        $task->update($request->validated());

        return to_route('tasks.index');
    }

    public function destroy(Task $task): RedirectResponse
    {
        $task->delete();

        return to_route('tasks.index');
    }
}
