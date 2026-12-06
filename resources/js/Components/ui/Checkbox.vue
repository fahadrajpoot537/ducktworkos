<script setup lang="ts">
defineProps<{
    id: string;
    label: string;
    modelValue?: boolean;
}>();

defineEmits<{ 'update:modelValue': [boolean] }>();
</script>

<template>
    <label class="flex items-center gap-2 text-sm text-ink" :for="id">
        <input
            :id="id"
            type="checkbox"
            :checked="modelValue"
            class="size-4 rounded border-line text-brand focus:ring-brand"
            @change="$emit('update:modelValue', ($event.target as HTMLInputElement).checked)"
        >
        {{ label }}
    </label>
</template>
