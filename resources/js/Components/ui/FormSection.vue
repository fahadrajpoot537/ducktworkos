<script setup lang="ts">
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-line sm:p-6">
        <h2 class="text-lg font-semibold text-ink">{{ title }}</h2>
        <p v-if="description" class="mt-1 text-sm text-muted">{{ description }}</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <slot />
        </div>
    </section>
</template>
