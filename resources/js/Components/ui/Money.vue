<script setup lang="ts">
import { formatMoney } from '@/lib/format';

defineProps<{ cents: number }>();
</script>

<template>
    <span class="tabular-nums">{{ formatMoney(cents) }}</span>
</template>
