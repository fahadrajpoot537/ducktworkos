<script setup lang="ts">
defineProps<{
    id: string;
    label: string;
    error?: string;
}>();
</script>

<template>
    <label class="block text-sm text-ink" :for="id">
        <span class="font-semibold">{{ label }}</span>
        <span class="mt-1.5 block">
            <slot />
        </span>
        <span v-if="error" class="mt-1 block text-sm text-danger">{{ error }}</span>
    </label>
</template>
