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
        <span class="flex items-center gap-2 font-semibold text-[#0b1b4a]"><svg class="size-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M6 9a6 6 0 0 1 12 0c0 7 3 7 3 9H3c0-2 3-2 3-9" /><path d="M10 20a2 2 0 0 0 4 0" /></svg>{{ label }}</span>
        <button
            :id="id"
            type="button"
            role="switch"
            :aria-checked="modelValue ? 'true' : 'false'"
            class="relative h-6 w-11 rounded-full transition duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            :class="modelValue ? 'bg-[#FCCA14]' : 'bg-slate-200'"
            @click="$emit('update:modelValue', !modelValue)"
        >
            <span
                class="absolute top-0.5 size-5 rounded-full bg-white transition duration-150"
                :class="modelValue ? 'left-5' : 'left-0.5'"
            />
        </button>
    </label>
</template>
