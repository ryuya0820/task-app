<script setup>
import { Head } from '@inertiajs/vue3';

defineProps({
    appName: { type: String, required: true },
});
</script>

<template>
    <Head title="ホーム" />

    <main class="mx-auto max-w-2xl px-4 py-16">
        <h1 class="text-2xl font-semibold">{{ appName }}</h1>
        <p class="mt-4 text-gray-600">Vue + Inertia で表示しています。</p>
    </main>
</template>
