<script setup>
import { ref } from 'vue';
import { Link, useHttp } from '@inertiajs/vue3';

// 登録画面と編集画面で共通の入力フォーム。送信先は親のページが決める
const props = defineProps({
    form: { type: Object, required: true },
    statuses: { type: Array, required: true },
    priorities: { type: Array, required: true },
    canSuggestPriority: { type: Boolean, required: true },
    submitLabel: { type: String, required: true },
});

defineEmits(['submit']);

const inputClass = 'mt-1 block w-full rounded border border-gray-400 px-3 py-2';

const dueDateInput = ref(null);

// useHttp は、画面を移動せずにサーバーと通信する。入力中の内容はそのまま残る
const suggestion = useHttp({ title: '', description: '', due_date: '' });
const suggestionError = ref('');

const priorityLabel = (value) => props.priorities.find((priority) => priority.value === value)?.label;

const suggestPriority = async () => {
    // 期限が入力途中だと空として送られてしまうので、先に直してもらう
    if (!dueDateInput.value.reportValidity()) {
        return;
    }

    suggestionError.value = '';
    suggestion.response = null;
    props.form.clearErrors('title', 'description', 'due_date', 'priority');
    Object.assign(suggestion, {
        title: props.form.title,
        description: props.form.description,
        due_date: props.form.due_date,
    });

    try {
        await suggestion.post('/tasks/priority-suggestion', {
            onSuccess: ({ priority }) => {
                props.form.priority = priority;
            },
            // 入力エラーは、保存のときと同じ場所に出す
            onError: (errors) => props.form.setError(errors),
        });
    } catch {
        suggestionError.value = 'AIの提案を受け取れませんでした。優先度は自分で選んで保存できます。';
    }
};
</script>

<template>
    <form class="mt-8 space-y-6" @submit.prevent="$emit('submit')">
        <div>
            <label for="title" class="font-medium">タイトル（必須）</label>
            <input
                id="title"
                v-model="form.title"
                type="text"
                :class="inputClass"
                :aria-invalid="!!form.errors.title"
                aria-describedby="title-error"
            >
            <p id="title-error" class="mt-1 text-sm text-red-700">{{ form.errors.title }}</p>
        </div>

        <div>
            <label for="description" class="font-medium">説明</label>
            <textarea
                id="description"
                v-model="form.description"
                rows="5"
                :class="inputClass"
                :aria-invalid="!!form.errors.description"
                aria-describedby="description-error"
            />
            <p id="description-error" class="mt-1 text-sm text-red-700">{{ form.errors.description }}</p>
        </div>

        <div>
            <label for="status" class="font-medium">状態</label>
            <select
                id="status"
                v-model="form.status"
                :class="inputClass"
                :aria-invalid="!!form.errors.status"
                aria-describedby="status-error"
            >
                <option v-for="status in statuses" :key="status.value" :value="status.value">
                    {{ status.label }}
                </option>
            </select>
            <p id="status-error" class="mt-1 text-sm text-red-700">{{ form.errors.status }}</p>
        </div>

        <div>
            <label for="due_date" class="font-medium">期限</label>
            <input
                id="due_date"
                ref="dueDateInput"
                v-model="form.due_date"
                type="date"
                :class="inputClass"
                :aria-invalid="!!form.errors.due_date"
                aria-describedby="due_date-error"
            >
            <p id="due_date-error" class="mt-1 text-sm text-red-700">{{ form.errors.due_date }}</p>
        </div>

        <div>
            <label for="priority" class="font-medium">優先度</label>
            <!-- 待っている間に選んだ値が提案で上書きされないよう、選べなくする -->
            <select
                id="priority"
                v-model="form.priority"
                :class="inputClass"
                :disabled="suggestion.processing"
                :aria-invalid="!!form.errors.priority"
                aria-describedby="priority-error"
            >
                <option value="">未設定</option>
                <option v-for="priority in priorities" :key="priority.value" :value="priority.value">
                    {{ priority.label }}
                </option>
            </select>
            <p id="priority-error" class="mt-1 text-sm text-red-700">{{ form.errors.priority }}</p>

            <template v-if="canSuggestPriority">
                <button
                    type="button"
                    class="mt-2 cursor-pointer rounded border border-blue-700 px-3 py-1 text-blue-700 disabled:cursor-default disabled:opacity-50"
                    :disabled="suggestion.processing"
                    @click="suggestPriority"
                >
                    {{ suggestion.processing ? 'AIが考えています…' : 'AIに提案してもらう' }}
                </button>
                <p role="status" class="mt-2 text-sm wrap-anywhere">
                    <template v-if="suggestion.response">
                        AIの提案：{{ priorityLabel(suggestion.response.priority) }}（{{ suggestion.response.reason }}）
                    </template>
                    <span v-else class="text-red-700">{{ suggestionError }}</span>
                </p>
            </template>
        </div>

        <div class="flex items-center gap-4">
            <button
                type="submit"
                class="rounded bg-blue-700 px-4 py-2 text-white disabled:opacity-50"
                :disabled="form.processing"
            >
                {{ submitLabel }}
            </button>
            <Link href="/tasks" class="text-gray-700 underline">一覧に戻る</Link>
        </div>
    </form>
</template>
