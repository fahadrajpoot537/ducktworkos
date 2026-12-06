<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import FormErrors from '@/Components/ui/FormErrors.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, useForm } from '@inertiajs/vue3';

defineProps<{
    types: Array<{
        ulid: string;
        name: string;
        slug: string;
        default_life_years: number | null;
        failure_threshold_count: number;
        failure_window_months: number;
        is_active: boolean;
    }>;
}>();

const form = useForm({
    name: '',
    slug: '',
    default_life_years: '',
    failure_threshold_count: 3,
    failure_window_months: 12,
    is_active: true,
});
</script>

<template>
    <Head title="Equipment types" />
    <h1 class="text-2xl font-semibold text-ink">Equipment types</h1>
    <form class="mt-6 grid max-w-xl gap-3" @submit.prevent="form.post('/app/settings/equipment-types')">
        <FormErrors :errors="form.errors" />
        <Input id="name" v-model="form.name" label="Name" :error="form.errors.name" />
        <Input id="slug" v-model="form.slug" label="Slug" :error="form.errors.slug" />
        <Input id="life" v-model="form.default_life_years" label="Expected life in years" :error="form.errors.default_life_years" />
        <Button type="submit" :disabled="form.processing">Save</Button>
    </form>
    <ul class="mt-8 divide-y divide-line rounded-xl bg-surface ring-1 ring-line">
        <li v-if="types.length === 0" class="px-4 py-8 text-sm text-muted">No equipment types yet.</li>
        <li v-for="type in types" :key="type.ulid" class="px-4 py-3 text-sm">
            <p class="font-semibold text-ink">{{ type.name }}</p>
            <p class="text-muted">{{ type.default_life_years ?? 'No life set' }} years · {{ type.failure_threshold_count }} failures / {{ type.failure_window_months }} months · {{ type.is_active ? 'Active' : 'Inactive' }}</p>
        </li>
    </ul>
</template>
