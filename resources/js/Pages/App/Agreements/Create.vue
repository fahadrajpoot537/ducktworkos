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
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Template = { ulid: string; name: string; cadence: string; interval_months: number; included_hours: string; materials_cap: string; price: string; exclusions: string; sla_hours: number | null };
type Unit = { ulid: string; label: string; location: string };

const props = defineProps<{
    customers: Array<{ ulid: string; name: string }>;
    templates: Template[];
    units: Unit[];
    customer: string;
}>();

const step = ref(props.customer === '' ? 0 : 2);
const steps = ['Customer', 'Template', 'Units', 'Contract', 'Review'];
const form = useForm({
    customer_ulid: props.customer,
    template_ulid: '',
    equipment: [] as string[],
    cadence: 'annual',
    interval_months: '12',
    start_date: '',
    end_date: '',
    price: '',
    billing_frequency: 'annual',
    included_hours: '0.00',
    materials_cap: '0.00',
    exclusions: '',
    sla_hours: '',
    auto_renew: false,
    notes: '',
});

const grouped = computed(() => {
    const locations = new Map<string, Unit[]>();
    for (const unit of props.units) {
        const list = locations.get(unit.location) ?? [];
        list.push(unit);
        locations.set(unit.location, list);
    }
    return [...locations.entries()];
});

function pickCustomer(ulid: string): void {
    form.customer_ulid = ulid;
    form.equipment = [];
    router.get('/app/agreements/create', { customer: ulid }, { preserveState: true, preserveScroll: true, only: ['units', 'customer'] });
}

function applyTemplate(ulid: string): void {
    form.template_ulid = ulid;
    const template = props.templates.find((item) => item.ulid === ulid);
    if (!template) return;
    form.cadence = template.cadence;
    form.interval_months = String(template.interval_months);
    form.included_hours = template.included_hours;
    form.materials_cap = template.materials_cap;
    form.price = template.price;
    form.exclusions = template.exclusions;
    form.sla_hours = template.sla_hours === null ? '' : String(template.sla_hours);
}

function toggle(ulid: string): void {
    form.equipment = form.equipment.includes(ulid)
        ? form.equipment.filter((item) => item !== ulid)
        : [...form.equipment, ulid];
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        sla_hours: data.sla_hours === '' ? null : Number(data.sla_hours),
        interval_months: Number(data.interval_months),
        template_ulid: data.template_ulid === '' ? null : data.template_ulid,
    })).post('/app/agreements');
}
</script>

<template>
    <Head title="New agreement" />
    <h1 class="text-2xl font-semibold text-ink">New agreement</h1>
    <ol class="mt-4 flex flex-wrap gap-2 text-sm">
        <li v-for="(label, index) in steps" :key="label" class="rounded-full px-3 py-1" :class="index === step ? 'bg-brand text-white' : 'bg-white text-slate'">{{ index + 1 }}. {{ label }}</li>
    </ol>
    <form class="mt-6 max-w-3xl space-y-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100" @submit.prevent="step === 4 ? submit() : step++">
        <div v-if="step === 0">
            <Select id="agreement-customer" :model-value="form.customer_ulid" label="Customer" :options="customers.map((row) => ({ value: row.ulid, label: row.name }))" :error="form.errors.customer_ulid" @update:model-value="pickCustomer" />
        </div>
        <div v-else-if="step === 1" class="space-y-3">
            <Select id="agreement-template" :model-value="form.template_ulid" label="Template" :options="[{ value: '', label: 'No template' }, ...templates.map((row) => ({ value: row.ulid, label: row.name }))]" @update:model-value="applyTemplate" />
            <p class="text-sm text-slate">A template fills the price, hours, visit rhythm, response hours, and exclusions. You can change them on the next steps.</p>
        </div>
        <div v-else-if="step === 2" class="space-y-4">
            <p v-if="grouped.length === 0" class="text-sm text-slate">This customer has no units yet. Add equipment, then come back.</p>
            <fieldset v-for="[location, rows] in grouped" :key="location" class="space-y-2">
                <legend class="text-sm font-semibold text-ink">{{ location }}</legend>
                <label v-for="unit in rows" :key="unit.ulid" class="flex items-center gap-2 text-sm">
                    <input type="checkbox" class="size-5" :checked="form.equipment.includes(unit.ulid)" @change="toggle(unit.ulid)">
                    {{ unit.label || 'Unit' }}
                </label>
            </fieldset>
            <p v-if="form.errors.equipment" class="text-sm text-red-700">{{ form.errors.equipment }}</p>
            <Select id="agreement-cadence" v-model="form.cadence" label="Visit rhythm" :options="[{ value: 'monthly', label: 'Monthly' }, { value: 'quarterly', label: 'Quarterly' }, { value: 'semi_annual', label: 'Twice a year' }, { value: 'annual', label: 'Annual' }, { value: 'custom', label: 'Custom' }]" />
            <Input v-if="form.cadence === 'custom'" id="agreement-interval" v-model="form.interval_months" label="Months between visits" :error="form.errors.interval_months" />
        </div>
        <div v-else-if="step === 3" class="grid gap-3 sm:grid-cols-2">
            <Input id="agreement-start" v-model="form.start_date" label="Start date" type="date" :error="form.errors.start_date" />
            <Input id="agreement-end" v-model="form.end_date" label="End date" type="date" :error="form.errors.end_date" />
            <Input id="agreement-price" v-model="form.price" label="Annual price (dollars)" :error="form.errors.price" />
            <Select id="agreement-billing" v-model="form.billing_frequency" label="Billing" :options="[{ value: 'monthly', label: 'Monthly' }, { value: 'quarterly', label: 'Quarterly' }, { value: 'annual', label: 'Annual' }]" />
            <Input id="agreement-hours" v-model="form.included_hours" label="Included labor hours" :error="form.errors.included_hours" />
            <Input id="agreement-materials" v-model="form.materials_cap" label="Materials cap (dollars)" :error="form.errors.materials_cap" />
            <Input id="agreement-sla" v-model="form.sla_hours" label="Response hours" :error="form.errors.sla_hours" />
            <Switch id="agreement-renew" :model-value="form.auto_renew" label="Auto renew" @update:model-value="form.auto_renew = $event" />
            <div class="sm:col-span-2"><Textarea id="agreement-notes" v-model="form.notes" label="Notes" :error="form.errors.notes" /></div>
            <div class="sm:col-span-2"><Textarea id="agreement-exclusions" v-model="form.exclusions" label="Exclusions" :error="form.errors.exclusions" /></div>
        </div>
        <div v-else class="space-y-2 text-sm text-ink">
            <p>{{ form.equipment.length }} unit{{ form.equipment.length === 1 ? '' : 's' }} from {{ form.start_date || 'the start' }} to {{ form.end_date || 'the end' }}.</p>
            <p>Price {{ form.price || '0.00' }}, {{ form.included_hours }} included hours, materials cap {{ form.materials_cap }}.</p>
            <p>Response {{ form.sla_hours || 'none' }} hours. {{ form.exclusions || 'No exclusions.' }}</p>
            <p v-if="form.hasErrors" class="text-red-700">Fix the highlighted fields before saving. Nothing was saved.</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <Button v-if="step > 0" type="button" @click="step--">Back</Button>
            <Button type="submit" :disabled="form.processing">{{ step === 4 ? 'Create agreement' : 'Continue' }}</Button>
            <Link class="self-center text-sm font-semibold text-brand" href="/app/agreements">Cancel</Link>
        </div>
    </form>
</template>
