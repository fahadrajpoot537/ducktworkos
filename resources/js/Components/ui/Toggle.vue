<script setup lang="ts">
defineProps<{
    id: string;
    label: string;
    modelValue?: boolean;
}>();

defineEmits<{ 'update:modelValue': [boolean] }>();
</script>

<template>
    <label class="flex items-center justify-between gap-4 text-sm text-ink" :for="id">
        <span class="font-semibold">{{ label }}</span>
        <button
            :id="id"
            type="button"
            role="switch"
            :aria-checked="modelValue ? 'true' : 'false'"
            class="relative h-6 w-11 rounded-full transition duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            :class="modelValue ? 'bg-accent' : 'bg-slate-200'"
            @click="$emit('update:modelValue', !modelValue)"
        >
            <span class="absolute top-0.5 size-5 rounded-full bg-white transition duration-150" :class="modelValue ? 'left-5' : 'left-0.5'" />
        </button>
    </label>
</template>
