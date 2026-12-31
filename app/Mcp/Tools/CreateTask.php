<?php

namespace App\Mcp\Tools;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Http\Requests\TaskRequest;
use App\Mcp\Concerns\NormalizesInput;
use App\Mcp\Servers\TaskServer;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Description('タスクを1件登録し、登録した内容を返す。')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class CreateTask extends Tool
{
    use NormalizesInput;

    public function handle(Request $request): ResponseFactory|Response
    {
        $user = User::firstWhere('email', config('services.task_mcp.user_email'));

        if ($user === null) {
            return Response::error('タスクの作成者にするユーザーが見つかりません。.env の MCP_USER_EMAIL に登録済みのユーザーのメールアドレスを設定し、MCPをつなぎ直してください。');
        }

        $this->normalize($request);

        // 入力の決まりは、画面からの登録と同じものを使う
        $rules = new TaskRequest;
        $task = $user->tasks()->create($request->validate($rules->rules(), $rules->messages()));

        // 状態を省略したときの初期値はDBが入れるので、読み直してから返す
        return Response::structured([
            'task' => $task->refresh()->setVisible(TaskServer::TASK_FIELDS)->toArray(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->max(255)->description('タイトル')->required(),
            'description' => $schema->string()->max(1000)->description('説明'),
            'status' => $schema->string()
                ->enum(TaskStatus::class)
                ->description('状態。todo=未着手、in_progress=進行中、done=完了。省略すると未着手。'),
            'priority' => $schema->string()
                ->enum(TaskPriority::class)
                ->description('優先度。high=高、medium=中、low=低。省略すると未設定。'),
            'due_date' => $schema->string()->format('date')->description('期限（例: 2026-01-31）。省略すると期限なし。'),
        ];
    }
}
