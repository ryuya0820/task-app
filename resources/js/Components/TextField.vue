<script setup>
// ラベル・入力欄・エラーをまとめた部品。登録画面とログイン画面で使う
defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    type: { type: String, default: 'text' },
    autocomplete: { type: String, required: true },
    error: { type: String, default: undefined },
});

const value = defineModel({ type: String, required: true });
</script>

<template>
    <div>
        <label :for="id" class="font-medium">{{ label }}</label>
        <input
            :id="id"
            v-model="value"
            :type="type"
            :autocomplete="autocomplete"
            class="mt-1 block w-full rounded border border-gray-400 px-3 py-2"
            :aria-invalid="!!error"
            :aria-describedby="`${id}-error`"
        >
        <p :id="`${id}-error`" class="mt-1 text-sm text-red-700">{{ error }}</p>
    </div>
</template>
