<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppHeader from '../Components/AppHeader.vue';

defineProps({
    appName: { type: String, required: true },
});
</script>

<template>
    <Head title="ホーム" />
    <AppHeader />

    <main class="mx-auto max-w-2xl px-4 py-16">
        <h1 class="text-2xl font-semibold">{{ appName }}</h1>
        <Link href="/tasks" class="mt-4 inline-block text-blue-700 underline">タスク一覧へ</Link>
    </main>
</template>
