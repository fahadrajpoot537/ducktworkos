<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import FormErrors from '@/Components/ui/FormErrors.vue';
import FormSection from '@/Components/ui/FormSection.vue';
import Input from '@/Components/ui/Input.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Select from '@/Components/ui/Select.vue';
import StickyActions from '@/Components/ui/StickyActions.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    customers: { ulid: string; name: string }[];
    locations: { ulid: string; label: string; customer_ulid: string }[];
    units: { ulid: string; label: string; location_ulid: string }[];
    types: { ulid: string; name: string }[];
    priorities: { ulid: string; name: string }[];
    customer: string;
    location: string;
    selected_equipment: string;
    order: {
        ulid: string;
        title: string;
        description: string;
        customer_ulid: string;
        location_ulid: string;
        equipment_ulid: string;
        type_ulid: string;
        priority_ulid: string;
        scheduled_start_at: string;
        scheduled_end_at: string;
    } | null;
}>();

const form = useForm({
    title: props.order?.title ?? '',
    description: props.order?.description ?? '',
    customer_ulid: props.order?.customer_ulid || props.customer,
    location_ulid: props.order?.location_ulid || props.location,
    equipment_ulid: props.order?.equipment_ulid || props.selected_equipment,
    type_ulid: props.order?.type_ulid || props.types[0]?.ulid || '',
    priority_ulid: props.order?.priority_ulid || props.priorities[0]?.ulid || '',
    scheduled_start_at: props.order?.scheduled_start_at ?? '',
    scheduled_end_at: props.order?.scheduled_end_at ?? '',
});

const locationOptions = computed(() => props.locations
    .filter((row) => form.customer_ulid === '' || row.customer_ulid === form.customer_ulid)
    .map((row) => ({ value: row.ulid, label: row.label })));
const unitOptions = computed(() => props.units
    .filter((row) => form.location_ulid === '' || row.location_ulid === form.location_ulid)
    .map((row) => ({ value: row.ulid, label: row.label })));

function save(): void {
    if (props.order) {
        form.put(`/app/work-orders/${props.order.ulid}`);

        return;
    }

    form.post('/app/work-orders');
}
</script>

<template>
    <Head :title="order ? 'Edit job' : 'New job'" />
    <PageHeader :title="order ? 'Edit job' : 'New job'" description="Who it is for, which unit, and when the crew should arrive." />
    <form class="mt-6 space-y-4" @submit.prevent="save">
        <FormErrors :errors="form.errors" />
        <FormSection title="Job" description="What the crew is going out to do.">
            <div class="sm:col-span-2">
                <Input id="title" v-model="form.title" label="Title" :error="form.errors.title" />
            </div>
            <div class="sm:col-span-2">
                <Textarea id="description" v-model="form.description" label="Description" :error="form.errors.description" />
            </div>
        </FormSection>
        <FormSection title="Customer and unit" description="Locations follow the customer. Units follow the location.">
            <Select id="customer_ulid" v-model="form.customer_ulid" label="Customer" :error="form.errors.customer_ulid" :options="[{ value: '', label: 'Choose a customer' }, ...customers.map((row) => ({ value: row.ulid, label: row.name }))]" />
            <Select id="location_ulid" v-model="form.location_ulid" label="Location" :error="form.errors.location_ulid" :options="[{ value: '', label: 'Choose a location' }, ...locationOptions]" />
            <div class="sm:col-span-2">
                <Select id="equipment_ulid" v-model="form.equipment_ulid" label="Equipment" :error="form.errors.equipment_ulid" :options="[{ value: '', label: 'No single unit' }, ...unitOptions]" />
            </div>
        </FormSection>
        <FormSection title="Schedule" description="Type and priority show on the dispatch board.">
            <Select id="type_ulid" v-model="form.type_ulid" label="Type" :error="form.errors.type_ulid" :options="types.map((row) => ({ value: row.ulid, label: row.name }))" />
            <Select id="priority_ulid" v-model="form.priority_ulid" label="Priority" :error="form.errors.priority_ulid" :options="priorities.map((row) => ({ value: row.ulid, label: row.name }))" />
            <Input id="scheduled_start_at" v-model="form.scheduled_start_at" type="datetime-local" label="Starts" :error="form.errors.scheduled_start_at" />
            <Input id="scheduled_end_at" v-model="form.scheduled_end_at" type="datetime-local" label="Ends" :error="form.errors.scheduled_end_at" />
        </FormSection>
        <StickyActions>
            <Link href="/app/work-orders"><Button type="button" variant="ghost">Cancel</Button></Link>
            <Button type="submit" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Save' }}</Button>
        </StickyActions>
    </form>
</template>
