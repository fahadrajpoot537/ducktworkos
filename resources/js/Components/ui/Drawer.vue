<script setup lang="ts">
defineProps<{ open: boolean; title?: string }>();
defineEmits<{ close: [] }>();
</script>

<template>
    <div v-if="open" class="fixed inset-0 z-40 lg:hidden">
        <button type="button" class="absolute inset-0 bg-brand/40" aria-label="Close menu" @click="$emit('close')" />
        <aside class="relative h-full w-72 bg-brand p-6 text-white">
            <slot name="brand">
                <p class="text-sm font-semibold">{{ title }}</p>
            </slot>
            <div class="mt-6">
                <slot />
            </div>
        </aside>
    </div>
</template>
