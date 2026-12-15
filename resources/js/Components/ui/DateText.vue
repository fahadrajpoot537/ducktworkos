<script setup lang="ts">
import { formatDate } from '@/lib/format';

defineProps<{ value: string | null | undefined }>();
</script>

<template>
    <time v-if="value" :datetime="value">{{ formatDate(value) }}</time>
    <span v-else>—</span>
</template>
