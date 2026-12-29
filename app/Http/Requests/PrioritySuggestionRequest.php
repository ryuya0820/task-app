<?php

namespace App\Http\Requests;

use Illuminate\Support\Arr;

/**
 * 提案に使う項目だけを、タスクの保存と同じ決まりで確かめる
 */
class PrioritySuggestionRequest extends TaskRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return Arr::only(parent::rules(), ['title', 'description', 'due_date']);
    }
}
