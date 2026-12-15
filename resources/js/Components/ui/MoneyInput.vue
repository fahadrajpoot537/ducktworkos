<script setup lang="ts">
import Input from '@/Components/ui/Input.vue';

defineProps<{
    id: string;
    label: string;
    modelValue: string;
    error?: string;
}>();

defineEmits<{ 'update:modelValue': [string] }>();
</script>

<template>
    <Input
        :id="id"
        :label="label"
        :model-value="modelValue"
        :error="error"
        inputmode="decimal"
        autocomplete="off"
        @update:model-value="$emit('update:modelValue', $event)"
    />
</template>
