<script lang="ts">
import AdminLayout from '@/Layouts/AdminLayout.vue';

export default { layout: AdminLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import Input from '@/Components/ui/Input.vue';
import PermissionMatrix from '@/Components/ui/PermissionMatrix.vue';
import Select from '@/Components/ui/Select.vue';
import Switch from '@/Components/ui/Switch.vue';
import { Head, useForm } from '@inertiajs/vue3';

type Field = {
    key: string;
    label: string;
    group: string;
    type: string;
    options: string[];
    value: string | number | boolean | number[] | Record<string, boolean>;
};

const props = defineProps<{
    fields: Field[];
    roles: Array<{ name: string; locked: boolean; permissions: string[] }>;
    catalog: Record<string, string[]>;
    labels: Record<string, string>;
    group_titles: Record<string, string>;
}>();

function display(field: Field): string | number | boolean | Record<string, boolean> {
    if (field.type === 'integer_list' && Array.isArray(field.value)) {
        return field.value.join(', ');
    }

    return field.value as string | number | boolean | Record<string, boolean>;
}

const values: Record<string, string | number | boolean | Record<string, boolean>> = {};

for (const field of props.fields) {
    values[field.key] = display(field);
}

const form = useForm({
    values,
    roles: Object.fromEntries(props.roles.map((role) => [role.name, [...role.permissions]])),
});

const groups = [...new Set(props.fields.map((field) => field.group))];

function textValue(key: string): string {
    const value = form.values[key];

    return typeof value === 'string' || typeof value === 'number' ? String(value) : '';
}

function mapValue(key: string): Record<string, boolean> {
    const value = form.values[key];

    return value !== null && typeof value === 'object' ? value : {};
}

function submit(): void {
    form.transform((data) => ({
        roles: data.roles,
        values: Object.fromEntries(props.fields.map((field) => {
            const value = data.values[field.key];

            if (field.type === 'integer_list' && typeof value === 'string') {
                return [field.key, value.split(',').map((item) => Number(item.trim())).filter((item) => !Number.isNaN(item))];
            }

            if (field.type === 'integer' && typeof value === 'string') {
                return [field.key, Number(value)];
            }

            return [field.key, value];
        })),
    })).put('/admin/settings');
}
</script>

<template>
    <Head title="Platform settings" />
    <h1 class="text-2xl font-semibold text-ink">Platform settings</h1>
    <p class="mt-2 max-w-3xl text-sm text-muted">These defaults apply to every company that has not set its own value. Role defaults apply only when a new company is created.</p>
    <form class="mt-6 space-y-6" @submit.prevent="submit">
        <Card v-for="group in groups" :key="group">
            <h2 class="text-lg font-semibold">{{ group }}</h2>
            <div class="mt-4 space-y-4">
                <template v-for="field in fields.filter((item) => item.group === group)" :key="field.key">
                    <Switch v-if="field.type === 'boolean'" :id="field.key" :model-value="form.values[field.key] === true" :label="field.label" @update:model-value="form.values[field.key] = $event" />
                    <Select
                        v-else-if="field.type === 'enum'"
                        :id="field.key"
                        :model-value="textValue(field.key)"
                        :label="field.label"
                        :options="field.options.map((option) => ({ value: option, label: option }))"
                        @update:model-value="form.values[field.key] = $event"
                    />
                    <div v-else-if="field.type === 'boolean_map'" class="space-y-2">
                        <p class="text-sm font-semibold text-ink">{{ field.label }}</p>
                        <Switch
                            v-for="(enabled, name) in mapValue(field.key)"
                            :id="`${field.key}-${name}`"
                            :key="`${field.key}-${name}`"
                            :model-value="enabled"
                            :label="String(name).replaceAll('_', ' ')"
                            @update:model-value="mapValue(field.key)[String(name)] = $event"
                        />
                    </div>
                    <Input v-else :id="field.key" :model-value="textValue(field.key)" :label="field.label" @update:model-value="form.values[field.key] = $event" />
                </template>
            </div>
        </Card>
        <Card>
            <h2 class="text-lg font-semibold">Default permissions for new companies</h2>
            <div v-for="role in roles" :key="role.name" class="mt-4">
                <h3 class="text-sm font-semibold capitalize">{{ role.name }}</h3>
                <PermissionMatrix
                    class="mt-2"
                    :model-value="form.roles[role.name] ?? []"
                    :groups="catalog"
                    :labels="labels"
                    :group-titles="group_titles"
                    :locked="role.locked"
                    @update:model-value="form.roles[role.name] = $event"
                />
            </div>
        </Card>
        <Button type="submit" :disabled="form.processing">Save settings</Button>
    </form>
</template>
