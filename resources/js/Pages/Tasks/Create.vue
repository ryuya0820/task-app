<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppHeader from '../../Components/AppHeader.vue';
import TaskForm from '../../Components/TaskForm.vue';

defineProps({
    statuses: { type: Array, required: true },
});

const form = useForm({
    title: '',
    description: '',
    status: 'todo',
    due_date: '',
});
</script>

<template>
    <Head title="タスクの登録" />
    <AppHeader />

    <main class="mx-auto max-w-2xl px-4 py-16">
        <h1 class="text-2xl font-semibold">タスクの登録</h1>
        <TaskForm :form="form" :statuses="statuses" submit-label="登録" @submit="form.post('/tasks')" />
    </main>
</template>
