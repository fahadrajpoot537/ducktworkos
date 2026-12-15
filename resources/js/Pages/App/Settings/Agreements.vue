<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import Switch from '@/Components/ui/Switch.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    settings: { lead_days: number; visit_window_days: number; missed_grace_days: number; reminder_offsets: string; renewal_buckets: string; usage_warn_percent: number; reminders_enabled: boolean; reminder_intro: string };
    templates: Array<{ ulid: string; name: string; cadence: string; is_active: boolean }>;
    checklists: Array<{ ulid: string; name: string }>;
    equipment_types: Array<{ ulid: string; name: string }>;
}>();

const settings = useForm({
    lead_days: String(props.settings.lead_days),
    visit_window_days: String(props.settings.visit_window_days),
    missed_grace_days: String(props.settings.missed_grace_days),
    reminder_offsets: props.settings.reminder_offsets,
    renewal_buckets: props.settings.renewal_buckets,
    usage_warn_percent: String(props.settings.usage_warn_percent),
    reminders_enabled: props.settings.reminders_enabled,
    reminder_intro: props.settings.reminder_intro,
});

const template = useForm({
    name: '',
    cadence: 'annual',
    interval_months: '12',
    visits_per_year: '1',
    included_hours: '0.00',
    materials_cap: '0.00',
    price: '0.00',
    sla_hours: '',
    exclusions: '',
    checklist_ulid: '',
    equipment_type_ulid: '',
    is_active: true,
});

function saveSettings(): void {
    settings.transform((data) => ({
        ...data,
        lead_days: Number(data.lead_days),
        visit_window_days: Number(data.visit_window_days),
        missed_grace_days: Number(data.missed_grace_days),
        usage_warn_percent: Number(data.usage_warn_percent),
    })).put('/app/settings/agreements');
}

function saveTemplate(): void {
    template.transform((data) => ({
        ...data,
        interval_months: Number(data.interval_months),
        visits_per_year: Number(data.visits_per_year),
        sla_hours: data.sla_hours === '' ? null : Number(data.sla_hours),
        checklist_ulid: data.checklist_ulid === '' ? null : data.checklist_ulid,
        equipment_type_ulid: data.equipment_type_ulid === '' ? null : data.equipment_type_ulid,
    })).post('/app/settings/agreements/templates');
}
</script>

<template>
    <Head title="Agreement settings" />
    <h1 class="text-2xl font-semibold text-ink">Agreement settings</h1>
    <SectionError>
        <form class="mt-6 grid max-w-3xl gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100 sm:grid-cols-2" @submit.prevent="saveSettings">
            <Input id="lead-days" v-model="settings.lead_days" label="Lead time (days)" :error="settings.errors.lead_days" />
            <Input id="window-days" v-model="settings.visit_window_days" label="Visit window (days)" :error="settings.errors.visit_window_days" />
            <Input id="grace-days" v-model="settings.missed_grace_days" label="Missed-visit grace (days)" :error="settings.errors.missed_grace_days" />
            <Input id="warn-percent" v-model="settings.usage_warn_percent" label="Usage warning percent" :error="settings.errors.usage_warn_percent" />
            <Input id="reminder-offsets" v-model="settings.reminder_offsets" label="Reminder offsets (days)" :error="settings.errors.reminder_offsets" />
            <Input id="renewal-buckets" v-model="settings.renewal_buckets" label="Renewal buckets (days)" :error="settings.errors.renewal_buckets" />
            <div class="sm:col-span-2"><Textarea id="reminder-intro" v-model="settings.reminder_intro" label="Reminder email text" :error="settings.errors.reminder_intro" /></div>
            <Switch id="reminders-enabled" :model-value="settings.reminders_enabled" label="Send reminder emails" @update:model-value="settings.reminders_enabled = $event" />
            <div class="sm:col-span-2"><Button type="submit" :disabled="settings.processing">Save settings</Button></div>
        </form>
        <h2 class="mt-8 text-lg font-semibold text-ink">Templates</h2>
        <ul class="mt-3 divide-y divide-slate-100 rounded-2xl bg-white text-sm shadow-sm ring-1 ring-slate-100">
            <li v-if="templates.length === 0" class="px-4 py-6 text-slate">No templates yet.</li>
            <li v-for="row in templates" :key="row.ulid" class="flex justify-between px-4 py-3">
                <span>{{ row.name }} · {{ row.cadence }}</span>
                <span>{{ row.is_active ? 'Active' : 'Inactive' }}</span>
            </li>
        </ul>
        <form class="mt-4 grid max-w-3xl gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100 sm:grid-cols-2" @submit.prevent="saveTemplate">
            <Input id="template-name" v-model="template.name" label="Template name" :error="template.errors.name" />
            <Select id="template-cadence" v-model="template.cadence" label="Cadence" :options="[{ value: 'monthly', label: 'Monthly' }, { value: 'quarterly', label: 'Quarterly' }, { value: 'semi_annual', label: 'Twice a year' }, { value: 'annual', label: 'Annual' }, { value: 'custom', label: 'Custom' }]" />
            <Input id="template-interval" v-model="template.interval_months" label="Interval months" :error="template.errors.interval_months" />
            <Input id="template-visits" v-model="template.visits_per_year" label="Visits per year" :error="template.errors.visits_per_year" />
            <Input id="template-hours" v-model="template.included_hours" label="Included hours" :error="template.errors.included_hours" />
            <Input id="template-cap" v-model="template.materials_cap" label="Materials cap (dollars)" :error="template.errors.materials_cap" />
            <Input id="template-price" v-model="template.price" label="Default price (dollars)" :error="template.errors.price" />
            <Select id="template-checklist" v-model="template.checklist_ulid" label="Checklist" :options="[{ value: '', label: 'None' }, ...checklists.map((row) => ({ value: row.ulid, label: row.name }))]" />
            <Select id="template-type" v-model="template.equipment_type_ulid" label="Equipment type" :options="[{ value: '', label: 'Any' }, ...equipment_types.map((row) => ({ value: row.ulid, label: row.name }))]" />
            <Switch id="template-active" :model-value="template.is_active" label="Active" @update:model-value="template.is_active = $event" />
            <div class="sm:col-span-2"><Button type="submit" :disabled="template.processing">Add template</Button></div>
        </form>
    </SectionError>
</template>
