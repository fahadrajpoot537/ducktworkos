<script setup lang="ts">
import { statusLabel, statusTone, type StatusTone } from '@/lib/status';

const props = defineProps<{
    status: string;
    label?: string;
}>();

const classes: Record<StatusTone, string> = {
    success: 'bg-emerald-50 text-success',
    warning: 'bg-accent text-brand',
    danger: 'bg-red-50 text-danger',
    info: 'bg-brand text-white',
    neutral: 'bg-canvas text-ink ring-1 ring-line',
};
</script>

<template>
    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize" :class="classes[statusTone(props.status)]">
        {{ label ?? statusLabel(status) }}
    </span>
</template>
