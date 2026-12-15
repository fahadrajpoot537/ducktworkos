<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    customers: { ulid: string; name: string }[];
    locations: { ulid: string; name: string; customer_ulid: string }[];
    work_orders: { ulid: string; number: string; title: string }[];
}>();

const form = useForm({
    mode: 'standalone',
    customer_ulid: '',
    location_ulid: '',
    work_order_ulid: '',
    valid_until: '',
    lines: [{ description: '', quantity: '1', unit_price_cents: 0 }],
});

const locations = computed(() => props.locations.filter((row) => row.customer_ulid === form.customer_ulid));

function submit(): void {
    form.post('/app/quotes');
}
</script>

<template>
    <Head title="New quote" />
    <h1 class="text-2xl font-semibold text-ink">New quote</h1>
    <SectionError>
        <form class="mt-4 max-w-3xl space-y-3" @submit.prevent="submit">
            <Select id="mode" v-model="form.mode" label="Source" :options="[{ value: 'standalone', label: 'Standalone' }, { value: 'job', label: 'From a job' }, { value: 'replacement', label: 'Replacement for a job' }]" :error="form.errors.mode" />
            <Select v-if="form.mode === 'standalone'" id="customer_ulid" v-model="form.customer_ulid" label="Customer" :options="[{ value: '', label: 'Choose a customer' }, ...customers.map((row) => ({ value: row.ulid, label: row.name }))]" :error="form.errors.customer_ulid" />
            <Select v-if="form.mode === 'standalone'" id="location_ulid" v-model="form.location_ulid" label="Location" :options="[{ value: '', label: 'No location' }, ...locations.map((row) => ({ value: row.ulid, label: row.name }))]" :error="form.errors.location_ulid" />
            <Select v-else id="work_order_ulid" v-model="form.work_order_ulid" label="Job" :options="[{ value: '', label: 'Choose a job' }, ...work_orders.map((row) => ({ value: row.ulid, label: `${row.number} · ${row.title}` }))]" :error="form.errors.work_order_ulid" />
            <Input id="valid_until" v-model="form.valid_until" type="date" label="Valid until" :error="form.errors.valid_until" />
            <template v-if="form.mode === 'standalone'">
                <div v-for="(line, index) in form.lines" :key="index" class="grid gap-3 sm:grid-cols-3">
                    <Input :id="`line_description_${index}`" v-model="line.description" label="Description" :error="form.errors[`lines.${index}.description`]" />
                    <Input :id="`line_quantity_${index}`" v-model="line.quantity" label="Quantity" :error="form.errors[`lines.${index}.quantity`]" />
                    <Input :id="`line_price_${index}`" v-model.number="line.unit_price_cents" type="number" label="Unit price (cents)" :error="form.errors[`lines.${index}.unit_price_cents`]" />
                </div>
            </template>
            <Button type="submit" :disabled="form.processing">Save quote</Button>
        </form>
    </SectionError>
</template>
