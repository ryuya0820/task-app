<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import AppHeader from '../../Components/AppHeader.vue';

const props = defineProps({
    tasks: { type: Array, required: true },
    statuses: { type: Array, required: true },
    priorities: { type: Array, required: true },
});

const statusLabel = (value) => props.statuses.find((status) => status.value === value)?.label;
const priorityLabel = (value) => props.priorities.find((priority) => priority.value === value)?.label ?? '未設定';

const destroy = (task) => {
    if (window.confirm(`「${task.title}」を削除しますか？`)) {
        router.delete(`/tasks/${task.id}`);
    }
};
</script>

<template>
    <Head title="タスク一覧" />
    <AppHeader />

    <main class="mx-auto max-w-3xl px-4 py-16">
        <div class="flex items-center justify-between gap-4">
            <h1 class="text-2xl font-semibold">タスク一覧</h1>
            <Link href="/tasks/create" class="rounded bg-blue-700 px-4 py-2 text-white">タスクを登録</Link>
        </div>

        <p v-if="tasks.length === 0" class="mt-8 text-gray-600">タスクはまだありません。</p>

        <table v-else class="mt-8 w-full text-left">
            <thead>
                <tr class="border-b border-gray-400">
                    <th scope="col" class="py-2 pr-4">タイトル</th>
                    <th scope="col" class="py-2 pr-4 whitespace-nowrap">状態</th>
                    <th scope="col" class="py-2 pr-4 whitespace-nowrap">優先度</th>
                    <th scope="col" class="py-2 pr-4 whitespace-nowrap">期限</th>
                    <th scope="col" class="py-2"><span class="sr-only">操作</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="task in tasks" :key="task.id" class="border-b border-gray-200">
                    <td class="py-3 pr-4 wrap-anywhere">{{ task.title }}</td>
                    <td class="py-3 pr-4 whitespace-nowrap">{{ statusLabel(task.status) }}</td>
                    <td class="py-3 pr-4 whitespace-nowrap">{{ priorityLabel(task.priority) }}</td>
                    <td class="py-3 pr-4 whitespace-nowrap">{{ task.due_date ?? 'なし' }}</td>
                    <td class="py-3 text-right whitespace-nowrap">
                        <Link v-if="task.can.update" :href="`/tasks/${task.id}/edit`" class="text-blue-700 underline">編集</Link>
                        <button
                            v-if="task.can.delete"
                            type="button"
                            class="ml-4 cursor-pointer text-red-700 underline"
                            @click="destroy(task)"
                        >
                            削除
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
    </main>
</template>
