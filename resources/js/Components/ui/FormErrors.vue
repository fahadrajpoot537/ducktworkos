<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ errors: Record<string, string | undefined> }>();
const messages = computed(() => Object.values(props.errors).filter((value): value is string => typeof value === 'string' && value !== ''));
</script>

<template>
    <div v-if="messages.length" role="alert" class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">
        Data was not saved. Please fix the highlighted fields.
    </div>
</template>
