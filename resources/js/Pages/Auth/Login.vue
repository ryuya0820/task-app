<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppHeader from '../../Components/AppHeader.vue';
import TextField from '../../Components/TextField.vue';

const form = useForm({
    email: '',
    password: '',
});

const submit = () => {
    form.post('/login', {
        onError: () => form.reset('password'),
    });
};
</script>

<template>
    <Head title="ログイン" />
    <AppHeader />

    <main class="mx-auto max-w-md px-4 py-16">
        <h1 class="text-2xl font-semibold">ログイン</h1>

        <!-- novalidate: ブラウザのメッセージではなく、サーバーの日本語のエラーを出す -->
        <form class="mt-8 space-y-6" novalidate @submit.prevent="submit">
            <TextField
                id="email"
                v-model="form.email"
                label="メールアドレス"
                type="email"
                autocomplete="username"
                :error="form.errors.email"
            />
            <TextField
                id="password"
                v-model="form.password"
                label="パスワード"
                type="password"
                autocomplete="current-password"
                :error="form.errors.password"
            />
            <button
                type="submit"
                class="rounded bg-blue-700 px-4 py-2 text-white disabled:opacity-50"
                :disabled="form.processing"
            >
                ログイン
            </button>
        </form>
    </main>
</template>
