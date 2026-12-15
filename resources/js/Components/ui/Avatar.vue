<script setup lang="ts">
defineProps<{ name: string }>();
</script>

<template>
    <span class="inline-flex size-9 items-center justify-center rounded-full bg-brand text-sm font-bold text-accent shadow-sm ring-2 ring-white" aria-hidden="true">
        {{ name.slice(0, 1).toUpperCase() }}
    </span>
</template>
