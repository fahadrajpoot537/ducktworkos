<script setup lang="ts">
withDefaults(defineProps<{ tone?: 'brand' | 'accent' | 'neutral' | 'danger' }>(), { tone: 'neutral' });
</script>

<template>
    <span
        class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold"
        :class="{
            'bg-brand text-white': tone === 'brand',
            'bg-accent text-brand': tone === 'accent',
            'bg-canvas text-ink ring-1 ring-line': tone === 'neutral',
            'bg-red-50 text-red-800 ring-1 ring-red-200': tone === 'danger',
        }"
    >
        <slot />
    </span>
</template>
