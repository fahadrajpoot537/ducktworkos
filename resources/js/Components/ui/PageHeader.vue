<script setup lang="ts">
defineProps<{
    title: string;
    description?: string;
}>();
</script>

<template>
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold text-ink">{{ title }}</h1>
            <span class="mt-1 block h-1 w-12 rounded-full bg-accent" />
            <p v-if="description" class="mt-2 text-sm text-muted">{{ description }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <slot />
        </div>
    </div>
</template>
