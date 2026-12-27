<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppHeader from '../../Components/AppHeader.vue';
import TextField from '../../Components/TextField.vue';

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post('/register', {
        // 失敗したときは、パスワードだけ入れ直してもらう
        onError: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head title="ユーザー登録" />
    <AppHeader />

    <main class="mx-auto max-w-md px-4 py-16">
        <h1 class="text-2xl font-semibold">ユーザー登録</h1>

        <!-- novalidate: ブラウザのメッセージではなく、サーバーの日本語のエラーを出す -->
        <form class="mt-8 space-y-6" novalidate @submit.prevent="submit">
            <TextField id="name" v-model="form.name" label="名前" autocomplete="name" :error="form.errors.name" />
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
                label="パスワード（8文字以上）"
                type="password"
                autocomplete="new-password"
                :error="form.errors.password"
            />
            <TextField
                id="password_confirmation"
                v-model="form.password_confirmation"
                label="確認用パスワード"
                type="password"
                autocomplete="new-password"
            />
            <button
                type="submit"
                class="rounded bg-blue-700 px-4 py-2 text-white disabled:opacity-50"
                :disabled="form.processing"
            >
                登録
            </button>
        </form>
    </main>
</template>
