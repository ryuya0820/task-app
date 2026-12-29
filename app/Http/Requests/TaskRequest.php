<?php

namespace App\Http\Requests;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaskRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            // 送られてこなければ、登録時はDBの初期値（未着手）になる
            'status' => ['sometimes', 'required', Rule::enum(TaskStatus::class)],
            'priority' => ['nullable', Rule::enum(TaskPriority::class)],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'タイトルを入力してください。',
            'title.string' => 'タイトルは文字で入力してください。',
            'title.max' => 'タイトルは:max文字以内で入力してください。',
            'description.string' => '説明は文字で入力してください。',
            'description.max' => '説明は:max文字以内で入力してください。',
            'status.required' => '状態を選択してください。',
            'status.enum' => '状態の値が正しくありません。',
            'priority.enum' => '優先度の値が正しくありません。',
            'due_date.date_format' => '期限は正しい日付で入力してください。',
        ];
    }
}
