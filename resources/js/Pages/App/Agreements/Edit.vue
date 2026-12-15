<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import Select from '@/Components/ui/Select.vue';
import Switch from '@/Components/ui/Switch.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { Head, router, useForm } from '@inertiajs/vue3';

type Unit = { ulid: string; label: string; location: string };

const props = defineProps<{
    agreement: {
        ulid: string; customer_ulid: string | null; template_ulid: string | null; equipment: string[]; cadence: string; interval_months: number;
        start_date: string; end_date: string; price: string; billing_frequency: string; included_hours: string; materials_cap: string;
        exclusions: string; sla_hours: number | null; auto_renew: boolean; notes: string;
    };
    customers: Array<{ ulid: string; name: string }>;
    templates: Array<{ ulid: string; name: string }>;
    units: Unit[];
}>();

const form = useForm({
    customer_ulid: props.agreement.customer_ulid ?? '',
    template_ulid: props.agreement.template_ulid ?? '',
    equipment: [...props.agreement.equipment],
    cadence: props.agreement.cadence,
    interval_months: String(props.agreement.interval_months),
    start_date: props.agreement.start_date,
    end_date: props.agreement.end_date,
    price: props.agreement.price,
    billing_frequency: props.agreement.billing_frequency,
    included_hours: props.agreement.included_hours,
    materials_cap: props.agreement.materials_cap,
    exclusions: props.agreement.exclusions,
    sla_hours: props.agreement.sla_hours === null ? '' : String(props.agreement.sla_hours),
    auto_renew: props.agreement.auto_renew,
    notes: props.agreement.notes,
});

function pickCustomer(ulid: string): void {
    form.customer_ulid = ulid;
    form.equipment = [];
    router.get(`/app/agreements/${props.agreement.ulid}/edit`, { customer: ulid }, { preserveState: true, preserveScroll: true, only: ['units'] });
}

function toggle(ulid: string): void {
    form.equipment = form.equipment.includes(ulid) ? form.equipment.filter((item) => item !== ulid) : [...form.equipment, ulid];
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        sla_hours: data.sla_hours === '' ? null : Number(data.sla_hours),
        interval_months: Number(data.interval_months),
        template_ulid: data.template_ulid === '' ? null : data.template_ulid,
    })).put(`/app/agreements/${props.agreement.ulid}`);
}
</script>

<template>
    <Head title="Edit agreement" />
    <h1 class="text-2xl font-semibold text-ink">Edit draft</h1>
    <form class="mt-6 grid max-w-3xl gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100 sm:grid-cols-2" @submit.prevent="submit">
        <Select id="edit-customer" :model-value="form.customer_ulid" label="Customer" :options="customers.map((row) => ({ value: row.ulid, label: row.name }))" :error="form.errors.customer_ulid" @update:model-value="pickCustomer" />
        <Select id="edit-template" v-model="form.template_ulid" label="Template" :options="[{ value: '', label: 'No template' }, ...templates.map((row) => ({ value: row.ulid, label: row.name }))]" />
        <fieldset class="space-y-2 sm:col-span-2">
            <legend class="text-sm font-semibold">Units</legend>
            <p v-if="units.length === 0" class="text-sm text-slate">This customer has no units.</p>
            <label v-for="unit in units" :key="unit.ulid" class="flex items-center gap-2 text-sm">
                <input type="checkbox" class="size-5" :checked="form.equipment.includes(unit.ulid)" @change="toggle(unit.ulid)">
                {{ unit.location }} · {{ unit.label || 'Unit' }}
            </label>
            <p v-if="form.errors.equipment" class="text-sm text-red-700">{{ form.errors.equipment }}</p>
        </fieldset>
        <Select id="edit-cadence" v-model="form.cadence" label="Visit rhythm" :options="[{ value: 'monthly', label: 'Monthly' }, { value: 'quarterly', label: 'Quarterly' }, { value: 'semi_annual', label: 'Twice a year' }, { value: 'annual', label: 'Annual' }, { value: 'custom', label: 'Custom' }]" />
        <Input id="edit-interval" v-model="form.interval_months" label="Months between visits" :error="form.errors.interval_months" />
        <Input id="edit-start" v-model="form.start_date" label="Start date" type="date" :error="form.errors.start_date" />
        <Input id="edit-end" v-model="form.end_date" label="End date" type="date" :error="form.errors.end_date" />
        <Input id="edit-price" v-model="form.price" label="Annual price (dollars)" :error="form.errors.price" />
        <Select id="edit-billing" v-model="form.billing_frequency" label="Billing" :options="[{ value: 'monthly', label: 'Monthly' }, { value: 'quarterly', label: 'Quarterly' }, { value: 'annual', label: 'Annual' }]" />
        <Input id="edit-hours" v-model="form.included_hours" label="Included labor hours" :error="form.errors.included_hours" />
        <Input id="edit-materials" v-model="form.materials_cap" label="Materials cap (dollars)" :error="form.errors.materials_cap" />
        <div class="sm:col-span-2"><Textarea id="edit-notes" v-model="form.notes" label="Notes" :error="form.errors.notes" /></div>
        <Switch id="edit-renew" :model-value="form.auto_renew" label="Auto renew" @update:model-value="form.auto_renew = $event" />
        <div class="sm:col-span-2"><Button type="submit" :disabled="form.processing">Save draft</Button></div>
    </form>
</template>
