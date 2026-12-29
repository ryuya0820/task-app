<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppHeader from '../../Components/AppHeader.vue';
import TaskForm from '../../Components/TaskForm.vue';

const props = defineProps({
    task: { type: Object, required: true },
    statuses: { type: Array, required: true },
    priorities: { type: Array, required: true },
    canSuggestPriority: { type: Boolean, required: true },
});

const form = useForm({
    title: props.task.title,
    description: props.task.description ?? '',
    status: props.task.status,
    priority: props.task.priority ?? '',
    due_date: props.task.due_date ?? '',
});
</script>

<template>
    <Head title="タスクの編集" />
    <AppHeader />

    <main class="mx-auto max-w-2xl px-4 py-16">
        <h1 class="text-2xl font-semibold">タスクの編集</h1>
        <TaskForm
            :form="form"
            :statuses="statuses"
            :priorities="priorities"
            :can-suggest-priority="canSuggestPriority"
            submit-label="更新"
            @submit="form.put(`/tasks/${task.id}`)"
        />
    </main>
</template>
