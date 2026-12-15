<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';

defineProps<{ open: boolean; title: string; body: string }>();
defineEmits<{ close: []; confirm: [] }>();
</script>

<template>
    <div v-if="open" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <button type="button" class="absolute inset-0 bg-brand/40" aria-label="Dismiss" @click="$emit('close')" />
        <div role="alertdialog" aria-modal="true" class="relative z-10 w-full max-w-md rounded-xl bg-surface p-6 shadow-xl ring-1 ring-line">
            <h2 class="text-lg font-semibold text-ink">{{ title }}</h2>
            <p class="mt-2 text-sm leading-6 text-muted">{{ body }}</p>
            <div v-if="$slots.default" class="mt-4">
                <slot />
            </div>
            <div class="mt-6 flex justify-end gap-3">
                <Button variant="ghost" @click="$emit('close')">Cancel</Button>
                <Button variant="danger" @click="$emit('confirm')">Confirm</Button>
            </div>
        </div>
    </div>
</template>
