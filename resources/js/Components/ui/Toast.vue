<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue';

const props = defineProps<{
    message: string | null;
    tone?: 'success' | 'error' | 'warning';
    reference?: string | null;
}>();
const emit = defineEmits<{ close: [] }>();
let timer = 0;

watch(() => props.message, (message) => {
    window.clearTimeout(timer);

    if (message && props.tone === 'success') {
        timer = window.setTimeout(() => emit('close'), 4000);
    }
});

onBeforeUnmount(() => window.clearTimeout(timer));
</script>

<template>
    <div
        v-if="message"
        role="status"
        aria-live="polite"
        class="fixed right-4 bottom-4 z-50 max-w-sm rounded-xl px-4 py-3 text-sm shadow-lg"
        :class="tone === 'error' ? 'bg-red-700 text-white' : tone === 'warning' ? 'bg-amber-500 text-brand' : 'bg-brand text-white'"
    >
        <p>{{ message }}</p>
        <p v-if="reference" class="mt-1 text-xs opacity-80">Reference: {{ reference }}</p>
        <button v-if="tone !== 'success'" type="button" class="mt-2 text-xs font-semibold underline" @click="emit('close')">Dismiss</button>
    </div>
</template>
