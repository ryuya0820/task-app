<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

/**
 * タスクを操作してよい人を決める。見るのは全員、変えるのは作成者だけ。
 * 名前が Task + Policy なので、Laravel が Task モデルの決まりとして自動で見つける
 */
class TaskPolicy
{
    public function update(User $user, Task $task): bool
    {
        return $task->user()->is($user);
    }

    public function delete(User $user, Task $task): bool
    {
        return $task->user()->is($user);
    }
}
