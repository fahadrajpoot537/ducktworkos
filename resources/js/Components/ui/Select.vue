<script setup lang="ts">
defineProps<{
    id: string;
    label: string;
    modelValue?: string | null;
    error?: string;
    options: Array<{ value: string; label: string }>;
}>();

defineEmits<{ 'update:modelValue': [string] }>();
</script>

<template>
    <label class="block text-sm" :for="id">
        <span class="font-semibold text-ink">{{ label }}</span>
        <select
            :id="id"
            :value="modelValue ?? ''"
            class="mt-1.5 min-h-11 w-full rounded-xl border bg-surface px-3 py-2.5 text-sm focus:border-brand focus:ring-2 focus:ring-brand/15"
            :class="error ? 'border-danger' : 'border-line'"
            @change="$emit('update:modelValue', ($event.target as HTMLSelectElement).value)"
        >
            <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
        </select>
        <span v-if="error" class="mt-1 block text-sm text-danger">{{ error }}</span>
    </label>
</template>
