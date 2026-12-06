<script setup lang="ts">
import { onErrorCaptured, ref } from 'vue';

const failed = ref(false);
const emit = defineEmits<{ retry: [] }>();

onErrorCaptured(() => {
    failed.value = true;

    return false;
});
</script>

<template>
    <div v-if="failed" class="rounded-lg bg-surface px-4 py-6 text-sm text-muted ring-1 ring-line">
        <p>Could not load this section.</p>
        <button type="button" class="mt-3 font-semibold text-brand" @click="failed = false; emit('retry')">Retry</button>
    </div>
    <slot v-else />
</template>
