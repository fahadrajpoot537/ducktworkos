<script setup lang="ts">
import { computed, ref } from 'vue';

const props = defineProps<{
    id: string;
    label: string;
    type?: string;
    error?: string;
    placeholder?: string;
    hideLabel?: boolean;
    inputmode?: 'decimal' | 'numeric' | 'text' | 'email' | 'tel' | 'search';
    autocomplete?: string;
    modelValue?: string | number | null;
}>();

defineEmits<{ 'update:modelValue': [string] }>();

const revealed = ref(false);
const isPassword = computed(() => props.type === 'password');
const fieldType = computed(() => (isPassword.value && revealed.value ? 'text' : (props.type ?? 'text')));
</script>

<template>
    <div class="block text-sm">
        <label class="font-semibold text-ink" :class="hideLabel ? 'sr-only' : ''" :for="id">{{ label }}</label>
        <div class="relative" :class="hideLabel ? '' : 'mt-1.5'">
            <span v-if="$slots.icon" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-slate-400">
                <slot name="icon" />
            </span>
            <input
                :id="id"
                :type="fieldType"
                :value="modelValue ?? ''"
                :placeholder="placeholder"
                :inputmode="inputmode"
                :autocomplete="autocomplete"
                class="min-h-11 w-full rounded-xl border bg-surface px-3 py-2.5 text-sm text-ink placeholder:text-muted focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/15"
                :class="[error ? 'border-danger' : 'border-line', isPassword ? 'pr-10' : '', $slots.icon ? 'pl-10' : '']"
                @input="$emit('update:modelValue', ($event.target as HTMLInputElement).value)"
            >
            <button
                v-if="isPassword"
                type="button"
                class="absolute inset-y-0 right-0 flex items-center px-3 text-muted hover:text-ink"
                :aria-label="revealed ? 'Hide password' : 'Show password'"
                :aria-pressed="revealed"
                @click="revealed = !revealed"
            >
                <svg v-if="revealed" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path d="M3 3l18 18" />
                    <path d="M10.5 10.7A3 3 0 0 0 12 15a3 3 0 0 0 2.3-1.1" />
                    <path d="M9.9 5.2A10.8 10.8 0 0 1 12 5c5.2 0 8.8 4.2 9.8 6.2a12 12 0 0 1-3.2 4.1" />
                    <path d="M6.1 6.3C4.2 7.6 2.8 9.4 2.2 11.2 3.2 13.2 6.8 17.4 12 17.4c1.1 0 2.1-.2 3.1-.5" />
                </svg>
                <svg v-else class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path d="M2.2 12S5.8 6.5 12 6.5 21.8 12 21.8 12 18.2 17.5 12 17.5 2.2 12 2.2 12Z" />
                    <circle cx="12" cy="12" r="3" />
                </svg>
            </button>
        </div>
        <span v-if="error" class="mt-1 block text-sm text-danger">{{ error }}</span>
    </div>
</template>
