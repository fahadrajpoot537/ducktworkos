<script setup lang="ts">
defineProps<{ label: string; value: string | number }>();
</script>

<template>
    <article class="rounded-xl bg-surface p-5 shadow-sm ring-1 ring-line">
        <p class="text-sm text-muted">{{ label }}</p>
        <p class="mt-2 text-3xl font-semibold tracking-tight text-ink">{{ value }}</p>
    </article>
</template>
