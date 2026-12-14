<script setup lang="ts">
const props = defineProps<{
    groups: Record<string, string[]>;
    modelValue: string[];
    labels?: Record<string, string>;
    groupTitles?: Record<string, string>;
    locked?: boolean;
}>();

const emit = defineEmits<{ 'update:modelValue': [string[]] }>();

function toggle(current: string[], permission: string, locked: boolean): void {
    if (locked) {
        return;
    }

    const next = current.includes(permission)
        ? current.filter((item) => item !== permission)
        : [...current, permission];

    emit('update:modelValue', next);
}
</script>

<template>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <fieldset v-for="(permissions, resource) in groups" :key="resource" class="rounded-xl bg-white p-3 ring-1 ring-slate-100">
            <legend class="text-sm font-semibold text-[#0b1b4a]">{{ props.groupTitles?.[String(resource)] ?? resource }}</legend>
            <div class="mt-2 space-y-1.5">
                <label v-for="permission in permissions" :key="permission" class="flex items-center gap-2 text-xs text-slate-600">
                    <input
                        type="checkbox"
                        :checked="modelValue.includes(permission)"
                        :disabled="locked"
                        class="size-3.5 rounded border-slate-300 text-[#FCCA14] focus:ring-[#FCCA14]"
                        @change="toggle(modelValue, permission, locked === true)"
                    >
                    {{ props.labels?.[permission] ?? permission.split('.').slice(1).join('.') }}
                </label>
            </div>
        </fieldset>
    </div>
</template>
