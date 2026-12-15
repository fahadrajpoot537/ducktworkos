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
import Switch from '@/Components/ui/Switch.vue';
import { Head, router, useForm } from '@inertiajs/vue3';

type Item = { label: string; item_type: string; is_required: boolean; sort: number };
type Template = {
    ulid: string;
    name: string;
    slug: string;
    work_order_type_ulid: string;
    equipment_type_ulid: string;
    is_active: boolean;
    items: Item[];
};

const props = defineProps<{
    abilities: { types: boolean; rates: boolean; checklists: boolean; billing: boolean };
    types: Array<{ ulid: string; name: string; slug: string; history_event_type: string; is_active: boolean }>;
    priorities: Array<{ ulid: string; name: string; slug: string; rank: number; is_active: boolean }>;
    rates: Array<{ ulid: string; name: string; hourly_rate_cents: number; is_default: boolean; is_active: boolean }>;
    equipment_types: Array<{ ulid: string; name: string }>;
    templates: Template[];
    settings: {
        tax_rate_bps: number;
        availability_policy: string;
        notifications: { job_scheduled: boolean; job_assigned: boolean; quote_sent: boolean; invoice_sent: boolean };
    };
}>();

const jobType = useForm({ name: '', slug: '', history_event_type: 'note', is_active: true });
const priority = useForm({ name: '', slug: '', rank: '0', is_active: true });
const rate = useForm({ name: '', hourly_rate_cents: '9500', is_default: false, is_active: true });
const checklist = useForm({
    ulid: '',
    name: '',
    slug: '',
    work_order_type_ulid: '',
    equipment_type_ulid: '',
    is_active: true,
    items: [{ label: '', item_type: 'check', is_required: true, sort: 0 }] as Item[],
});
const settings = useForm({
    tax_rate_bps: String(props.settings.tax_rate_bps),
    availability_policy: props.settings.availability_policy,
    notifications: { ...props.settings.notifications },
});

const itemTypes = [
    { value: 'check', label: 'Check' },
    { value: 'number', label: 'Number' },
    { value: 'text', label: 'Text' },
    { value: 'photo_required', label: 'Required photo' },
    { value: 'signature_required', label: 'Required signature' },
];

function saveBilling(): void {
    settings.transform((data) => ({
        tax_rate_bps: Number(data.tax_rate_bps),
        availability_policy: data.availability_policy,
    })).put('/app/settings/work-orders/settings');
}

function saveNotifications(): void {
    settings.transform((data) => ({
        notifications: data.notifications,
    })).put('/app/settings/work-orders/settings');
}

function saveChecklist(): void {
    if (checklist.ulid === '') {
        checklist.post('/app/settings/work-orders/checklists');

        return;
    }

    checklist.put(`/app/settings/work-orders/checklists/${checklist.ulid}`);
}

function editChecklist(template: Template): void {
    checklist.ulid = template.ulid;
    checklist.name = template.name;
    checklist.slug = template.slug;
    checklist.work_order_type_ulid = template.work_order_type_ulid;
    checklist.equipment_type_ulid = template.equipment_type_ulid;
    checklist.is_active = template.is_active;
    checklist.items = template.items.map((item) => ({ ...item }));
}

function addItem(): void {
    checklist.items.push({ label: '', item_type: 'check', is_required: false, sort: checklist.items.length });
}
</script>

<template>
    <Head title="Job settings" />
    <h1 class="text-2xl font-semibold text-ink">Job settings</h1>
    <p class="mt-1 text-sm text-muted">Types, priorities, labor rates, checklists, tax, and availability for this company.</p>
    <SectionError>
        <form v-if="abilities.billing" class="mt-6 max-w-xl space-y-3 rounded-2xl bg-white p-5 ring-1 ring-line" @submit.prevent="saveBilling">
            <h2 class="font-semibold">Tax and availability</h2>
            <FormErrors :errors="settings.errors" />
            <Input id="tax_rate_bps" v-model="settings.tax_rate_bps" label="Tax rate (basis points)" :error="settings.errors.tax_rate_bps" />
            <Select id="availability_policy" v-model="settings.availability_policy" label="Availability" :options="[{ value: 'warn', label: 'Warn and save' }, { value: 'block', label: 'Block the assignment' }]" :error="settings.errors.availability_policy" />
            <Button type="submit" :disabled="settings.processing">Save tax and availability</Button>
        </form>
        <form v-if="abilities.types" class="mt-6 max-w-xl space-y-3 rounded-2xl bg-white p-5 ring-1 ring-line" @submit.prevent="saveNotifications">
            <h2 class="font-semibold">Emails</h2>
            <Switch id="job_scheduled" v-model="settings.notifications.job_scheduled" label="Email when a job is scheduled" />
            <Switch id="job_assigned" v-model="settings.notifications.job_assigned" label="Email when a job is assigned" />
            <Switch id="quote_sent" v-model="settings.notifications.quote_sent" label="Email when a quote is sent" />
            <Switch id="invoice_sent" v-model="settings.notifications.invoice_sent" label="Email when an invoice is sent" />
            <Button type="submit" :disabled="settings.processing">Save emails</Button>
        </form>

        <section v-if="abilities.types" class="mt-8">
            <h2 class="font-semibold">Types</h2>
            <form class="mt-3 grid max-w-xl gap-3" @submit.prevent="jobType.post('/app/settings/work-orders/types')">
                <FormErrors :errors="jobType.errors" />
                <Input id="type_name" v-model="jobType.name" label="Name" :error="jobType.errors.name" />
                <Input id="type_slug" v-model="jobType.slug" label="Slug" :error="jobType.errors.slug" />
                <Input id="type_history" v-model="jobType.history_event_type" label="History event" :error="jobType.errors.history_event_type" />
                <Button type="submit" :disabled="jobType.processing">Add type</Button>
            </form>
            <ul class="mt-4 divide-y divide-line rounded-xl bg-white ring-1 ring-line">
                <li v-if="types.length === 0" class="px-4 py-6 text-sm text-muted">No types yet.</li>
                <li v-for="row in types" :key="row.ulid" class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                    <span><span class="font-semibold">{{ row.name }}</span> <span class="text-muted">{{ row.slug }} · {{ row.is_active ? 'Active' : 'Inactive' }}</span></span>
                    <Button type="button" variant="ghost" @click="router.put(`/app/settings/work-orders/types/${row.ulid}`, { ...row, is_active: !row.is_active })">{{ row.is_active ? 'Deactivate' : 'Activate' }}</Button>
                </li>
            </ul>
            <h2 class="mt-8 font-semibold">Priorities</h2>
            <form class="mt-3 grid max-w-xl gap-3" @submit.prevent="priority.post('/app/settings/work-orders/priorities')">
                <FormErrors :errors="priority.errors" />
                <Input id="priority_name" v-model="priority.name" label="Name" :error="priority.errors.name" />
                <Input id="priority_slug" v-model="priority.slug" label="Slug" :error="priority.errors.slug" />
                <Input id="priority_rank" v-model="priority.rank" label="Rank" :error="priority.errors.rank" />
                <Button type="submit" :disabled="priority.processing">Add priority</Button>
            </form>
            <ul class="mt-4 divide-y divide-line rounded-xl bg-white ring-1 ring-line">
                <li v-if="priorities.length === 0" class="px-4 py-6 text-sm text-muted">No priorities yet.</li>
                <li v-for="row in priorities" :key="row.ulid" class="px-4 py-3 text-sm"><span class="font-semibold">{{ row.name }}</span> <span class="text-muted">rank {{ row.rank }} · {{ row.is_active ? 'Active' : 'Inactive' }}</span></li>
            </ul>
        </section>

        <section v-if="abilities.rates" class="mt-8">
            <h2 class="font-semibold">Labor rates</h2>
            <form class="mt-3 grid max-w-xl gap-3" @submit.prevent="rate.post('/app/settings/work-orders/rates')">
                <FormErrors :errors="rate.errors" />
                <Input id="rate_name" v-model="rate.name" label="Name" :error="rate.errors.name" />
                <Input id="rate_cents" v-model="rate.hourly_rate_cents" label="Hourly rate (cents)" :error="rate.errors.hourly_rate_cents" />
                <label class="flex items-center gap-2 text-sm"><input v-model="rate.is_default" type="checkbox"> Default rate</label>
                <Button type="submit" :disabled="rate.processing">Add rate</Button>
            </form>
            <ul class="mt-4 divide-y divide-line rounded-xl bg-white ring-1 ring-line">
                <li v-if="rates.length === 0" class="px-4 py-6 text-sm text-muted">No labor rates yet.</li>
                <li v-for="row in rates" :key="row.ulid" class="px-4 py-3 text-sm"><span class="font-semibold">{{ row.name }}</span> <span class="text-muted">{{ row.hourly_rate_cents }} cents/hour · {{ row.is_default ? 'Default' : 'Extra' }} · {{ row.is_active ? 'Active' : 'Inactive' }}</span></li>
            </ul>
        </section>

        <section v-if="abilities.checklists" class="mt-8 max-w-xl">
            <h2 class="font-semibold">Checklist templates</h2>
            <form class="mt-3 space-y-3" @submit.prevent="saveChecklist">
                <FormErrors :errors="checklist.errors" />
                <Input id="checklist_name" v-model="checklist.name" label="Name" :error="checklist.errors.name" />
                <Input id="checklist_slug" v-model="checklist.slug" label="Slug" :error="checklist.errors.slug" />
                <Select id="checklist_type" v-model="checklist.work_order_type_ulid" label="Job type" :options="[{ value: '', label: 'Any type' }, ...types.map((row) => ({ value: row.ulid, label: row.name }))]" :error="checklist.errors.work_order_type_ulid" />
                <Select id="checklist_equipment" v-model="checklist.equipment_type_ulid" label="Equipment type" :options="[{ value: '', label: 'Any equipment' }, ...equipment_types.map((row) => ({ value: row.ulid, label: row.name }))]" :error="checklist.errors.equipment_type_ulid" />
                <div v-for="(item, index) in checklist.items" :key="index" class="space-y-2 rounded-xl bg-slate-50 p-3">
                    <Input :id="`item-label-${index}`" v-model="item.label" label="Item" :error="checklist.errors[`items.${index}.label`]" />
                    <Select :id="`item-type-${index}`" v-model="item.item_type" label="Kind" :options="itemTypes" />
                    <label class="flex items-center gap-2 text-sm"><input v-model="item.is_required" type="checkbox"> Required</label>
                </div>
                <Button type="button" variant="ghost" @click="addItem">Add item</Button>
                <Button type="submit" :disabled="checklist.processing">{{ checklist.ulid === '' ? 'Add template' : 'Update template' }}</Button>
            </form>
            <ul class="mt-4 divide-y divide-line rounded-xl bg-white ring-1 ring-line">
                <li v-if="templates.length === 0" class="px-4 py-6 text-sm text-muted">No checklist templates yet.</li>
                <li v-for="template in templates" :key="template.ulid" class="px-4 py-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <span class="font-semibold">{{ template.name }}</span>
                        <Button type="button" variant="ghost" @click="editChecklist(template)">Edit</Button>
                    </div>
                    <p class="text-muted">{{ template.items.map((item) => item.label).join(', ') }}</p>
                </li>
            </ul>
        </section>
    </SectionError>
</template>
