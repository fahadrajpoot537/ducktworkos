<script setup lang="ts">
withDefaults(defineProps<{
    type?: 'button' | 'submit' | 'reset';
    variant?: 'primary' | 'accent' | 'ghost' | 'danger';
    disabled?: boolean;
}>(), {
    type: 'button',
    variant: 'primary',
    disabled: false,
});
</script>

<template>
    <button
        :type="type"
        :disabled="disabled"
        class="inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-not-allowed disabled:opacity-50"
        :class="{
            'bg-brand text-white hover:bg-brand-800': variant === 'primary',
            'bg-accent text-brand hover:bg-accent-400': variant === 'accent',
            'bg-transparent text-ink ring-1 ring-line hover:bg-canvas': variant === 'ghost',
            'bg-red-700 text-white hover:bg-red-800': variant === 'danger',
        }"
    >
        <slot />
    </button>
</template>
