<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import FormErrors from '@/Components/ui/FormErrors.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    customers: Array<{ ulid: string; name: string }>;
    locations: Array<{ ulid: string; name: string; customer_ulid: string | null }>;
}>();

const form = useForm({
    customer_ulid: '',
    location_ulid: '',
    title: '',
    scope: '',
    start_date: '',
    end_date: '',
});

const locationOptions = computed(() => [
    { value: '', label: 'No location' },
    ...props.locations
        .filter((row) => row.customer_ulid === form.customer_ulid)
        .map((row) => ({ value: row.ulid, label: row.name })),
]);
</script>

<template>
    <Head title="New project" />
    <h1 class="text-2xl font-semibold text-ink">New project</h1>
    <SectionError class="mt-6">
        <form class="max-w-xl space-y-4" @submit.prevent="form.post('/app/projects')">
            <FormErrors :errors="form.errors" />
            <Select id="customer_ulid" v-model="form.customer_ulid" label="Customer" :options="[{ value: '', label: 'Choose' }, ...customers.map((row) => ({ value: row.ulid, label: row.name }))]" :error="form.errors.customer_ulid" />
            <Select id="location_ulid" v-model="form.location_ulid" label="Location" :options="locationOptions" :error="form.errors.location_ulid" />
            <Input id="title" v-model="form.title" label="Title" :error="form.errors.title" />
            <Textarea id="scope" v-model="form.scope" label="Scope" :error="form.errors.scope" />
            <Input id="start_date" v-model="form.start_date" type="date" label="Start" :error="form.errors.start_date" />
            <Input id="end_date" v-model="form.end_date" type="date" label="End" :error="form.errors.end_date" />
            <Button type="submit" :disabled="form.processing">Create project</Button>
        </form>
    </SectionError>
</template>
