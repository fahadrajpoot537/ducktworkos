<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ errors: Record<string, string | undefined> }>();
const messages = computed(() => Object.values(props.errors).filter((value): value is string => typeof value === 'string' && value !== ''));
</script>

<template>
    <div v-if="messages.length" role="alert" class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">
        <p>Data was not saved. Please fix the highlighted fields.</p>
        <ul class="mt-2 list-disc space-y-1 pl-4">
            <li v-for="message in messages" :key="message">{{ message }}</li>
        </ul>
    </div>
</template>
