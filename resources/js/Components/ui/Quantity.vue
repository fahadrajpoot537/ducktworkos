<script setup lang="ts">
import { formatQuantity } from '@/lib/format';

defineProps<{ value: string | number }>();
</script>

<template>
    <span class="tabular-nums">{{ formatQuantity(value) }}</span>
</template>
