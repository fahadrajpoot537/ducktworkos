<script setup lang="ts">
defineProps<{ id: string; label: string; modelValue: string; error?: string; hideLabel?: boolean }>();
defineEmits<{ 'update:modelValue': [string] }>();
</script>

<template>
    <label class="block text-sm" :for="id">
        <span class="font-medium text-ink" :class="hideLabel ? 'sr-only' : ''">{{ label }}</span>
        <span class="flex items-center gap-3" :class="hideLabel ? '' : 'mt-1.5'">
            <input
                :id="id"
                type="color"
                :value="modelValue"
                class="h-9 w-12 cursor-pointer rounded-lg border border-slate-200 bg-white"
                @input="$emit('update:modelValue', ($event.target as HTMLInputElement).value)"
            >
            <span class="font-mono text-xs text-muted">{{ modelValue }}</span>
        </span>
        <span v-if="error" class="mt-1 block text-sm text-red-700">{{ error }}</span>
    </label>
</template>
