<script setup>
import { Link, usePage } from '@inertiajs/vue3';

// auth.user は HandleInertiaRequests が全画面に渡している。未ログインなら null
const page = usePage();
</script>

<template>
    <header class="border-b border-gray-200">
        <nav aria-label="アカウント" class="mx-auto flex max-w-3xl items-center justify-end gap-4 px-4 py-3">
            <template v-if="page.props.auth.user">
                <span class="min-w-0 truncate">{{ page.props.auth.user.name }}</span>
                <Link
                    href="/logout"
                    method="post"
                    as="button"
                    type="button"
                    class="shrink-0 cursor-pointer text-blue-700 underline"
                >
                    ログアウト
                </Link>
            </template>
            <template v-else>
                <Link href="/login" class="text-blue-700 underline">ログイン</Link>
                <Link href="/register" class="text-blue-700 underline">ユーザー登録</Link>
            </template>
        </nav>
    </header>
</template>
