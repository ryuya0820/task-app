<script setup>
import { Link } from '@inertiajs/vue3';

// 登録画面と編集画面で共通の入力フォーム。送信先は親のページが決める
defineProps({
    form: { type: Object, required: true },
    statuses: { type: Array, required: true },
    submitLabel: { type: String, required: true },
});

defineEmits(['submit']);

const inputClass = 'mt-1 block w-full rounded border border-gray-400 px-3 py-2';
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
                v-model="form.due_date"
                type="date"
                :class="inputClass"
                :aria-invalid="!!form.errors.due_date"
                aria-describedby="due_date-error"
            >
            <p id="due_date-error" class="mt-1 text-sm text-red-700">{{ form.errors.due_date }}</p>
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
