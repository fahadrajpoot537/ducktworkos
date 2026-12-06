<script setup lang="ts">
import { ref } from 'vue';

const props = defineProps<{ id: string; label: string; error?: string; current?: string | null; hideLabel?: boolean }>();

const preview = ref<string | null>(null);
const emit = defineEmits<{ change: [File | null] }>();

function onChange(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    preview.value = file ? URL.createObjectURL(file) : null;
    emit('change', file);
}
</script>

<template>
    <label class="block text-sm" :for="id">
        <span class="font-medium text-ink" :class="hideLabel ? 'sr-only' : ''">{{ label }}</span>
        <input
            :id="id"
            type="file"
            accept="image/png,image/jpeg,image/webp"
            class="block w-full text-sm text-slate-500 file:mr-3 file:rounded-full file:border-0 file:bg-[#011441] file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white"
            :class="hideLabel ? '' : 'mt-1.5'"
            @change="onChange"
        >
        <img v-if="preview || props.current" :src="preview || props.current || ''" alt="" class="mt-3 h-16 max-w-full object-contain">
        <span v-if="error" class="mt-1 block text-sm text-red-700">{{ error }}</span>
    </label>
</template>
