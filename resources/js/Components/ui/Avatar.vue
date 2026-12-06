<script setup lang="ts">
defineProps<{ name: string }>();
</script>

<template>
    <span class="inline-flex size-8 items-center justify-center rounded-full bg-brand text-xs font-semibold text-white" aria-hidden="true">
        {{ name.slice(0, 1).toUpperCase() }}
    </span>
</template>
