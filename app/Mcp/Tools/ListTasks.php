<?php

namespace App\Mcp\Tools;

use App\Enums\TaskStatus;
use App\Mcp\Concerns\NormalizesInput;
use App\Mcp\Servers\TaskServer;
use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('タスクを新しい順に、最大100件返す。total は条件に合う全体の件数。priority と due_date の null は未設定を表す。')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class ListTasks extends Tool
{
    use NormalizesInput;

    // 件数が増えても、AIに渡す文章が長くなりすぎないようにする
    private const LIMIT = 100;

    public function handle(Request $request): ResponseFactory
    {
        $this->normalize($request);

        $status = $request->validate(
            ['status' => ['nullable', Rule::enum(TaskStatus::class)]],
            ['status.enum' => '状態の値が正しくありません。'],
        )['status'] ?? null;

        $query = Task::query()->when($status, fn (Builder $query) => $query->where('status', $status));

        return Response::structured([
            'total' => $query->count(),
            'tasks' => $query->latest()->latest('id')->limit(self::LIMIT)->get(TaskServer::TASK_FIELDS)->toArray(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()
                ->enum(TaskStatus::class)
                ->description('この状態のタスクだけに絞り込む。todo=未着手、in_progress=進行中、done=完了。省略するとすべて。'),
        ];
    }
}
