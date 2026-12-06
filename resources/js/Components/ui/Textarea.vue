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
        <span class="font-medium text-ink" :class="hideLabel ? 'sr-only' : ''">{{ label }}</span>
        <textarea
            :id="id"
            :value="modelValue ?? ''"
            rows="4"
            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-ink focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/15"
            :class="hideLabel ? '' : 'mt-1.5'"
            @input="$emit('update:modelValue', ($event.target as HTMLTextAreaElement).value)"
        />
        <span v-if="error" class="mt-1 block text-sm text-red-700">{{ error }}</span>
    </label>
</template>
