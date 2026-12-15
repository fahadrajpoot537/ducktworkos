<script setup lang="ts">
defineProps<{
    id: string;
    label: string;
    modelValue?: string | null;
    error?: string;
    hideLabel?: boolean;
}>();

defineEmits<{ 'update:modelValue': [string] }>();
</script>

<template>
    <label class="block text-sm" :for="id">
        <span class="font-semibold text-ink" :class="hideLabel ? 'sr-only' : ''">{{ label }}</span>
        <textarea
            :id="id"
            :value="modelValue ?? ''"
            rows="4"
            class="w-full rounded-xl border bg-surface px-3 py-2.5 text-sm text-ink focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/15"
            :class="[hideLabel ? '' : 'mt-1.5', error ? 'border-danger' : 'border-line']"
            @input="$emit('update:modelValue', ($event.target as HTMLTextAreaElement).value)"
        />
        <span v-if="error" class="mt-1 block text-sm text-danger">{{ error }}</span>
    </label>
</template>
