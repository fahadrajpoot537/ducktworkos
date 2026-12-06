<script setup lang="ts">
defineProps<{ open: boolean; title: string }>();
defineEmits<{ close: [] }>();
</script>

<template>
    <div v-if="open" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <button type="button" class="absolute inset-0 bg-brand/40" aria-label="Close dialog" @click="$emit('close')" />
        <div role="dialog" aria-modal="true" class="relative z-10 w-full max-w-lg rounded-xl bg-surface p-6 shadow-xl ring-1 ring-line">
            <h2 class="text-lg font-semibold text-ink">{{ title }}</h2>
            <div class="mt-4">
                <slot />
            </div>
        </div>
    </div>
</template>
