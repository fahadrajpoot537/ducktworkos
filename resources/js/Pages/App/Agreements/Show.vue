<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Tabs from '@/Components/ui/Tabs.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    agreement: {
        ulid: string; number: string; status: string; status_label: string; customer: string | null; template: string | null;
        start_date: string; end_date: string; renewal_date: string | null; auto_renew: boolean; billing_frequency: string;
        arr_cents: number; included_hours: string; materials_cap_cents: number; exclusions: string | null; sla_hours: number | null;
        notes: string | null; lost_reason: string | null; renewed_from: { ulid: string; number: string } | null;
    };
    units: Array<{ ulid: string; label: string; location: string; cadence: string }>;
    visits: Array<{ ulid: string; due_date: string; window: string; status: string; status_label: string; unit: string; work_order_ulid: string | null; work_order_number: string | null }>;
    work_orders: Array<{ ulid: string; number: string; status_label: string; due_date: string }>;
    usage: { labor_hours: string; included_hours: string; material_cents: number; materials_cap_cents: number; labor_state: string; material_state: string };
    documents: Array<{ name: string; kind: string; href: string }>;
    tab: string;
}>();

const can = computed(() => usePage().props.auth.can);
const reason = useForm({ reason: '' });
const skip = useForm({ visit: '', reason: '' });
const base = `/app/agreements/${props.agreement.ulid}`;
const tabs = [
    { id: 'overview', label: 'Overview', href: base },
    { id: 'units', label: 'Units', href: `${base}?tab=units` },
    { id: 'visits', label: 'Visit schedule', href: `${base}?tab=visits` },
    { id: 'work', label: 'Work orders', href: `${base}?tab=work` },
    { id: 'usage', label: 'Usage', href: `${base}?tab=usage` },
    { id: 'renewal', label: 'Renewal', href: `${base}?tab=renewal` },
    { id: 'documents', label: 'Documents', href: `${base}?tab=documents` },
];
const current = computed(() => tabs.some((tab) => tab.id === props.tab) ? props.tab : 'overview');

function money(cents: number): string {
    return `$${Math.floor(cents / 100)}.${String(Math.abs(cents) % 100).padStart(2, '0')}`;
}

function tone(status: string): 'brand' | 'accent' | 'neutral' | 'danger' {
    if (status === 'completed' || status === 'active') return 'brand';
    if (status === 'missed' || status === 'canceled' || status === 'expired') return 'danger';
    if (status === 'skipped' || status === 'expiring') return 'accent';
    return 'neutral';
}

function warning(state: string): string {
    if (state === 'over') return 'Over the included amount';
    if (state === 'near') return 'Near the included amount';
    return 'Within the included amount';
}
</script>

<template>
    <Head :title="agreement.number" />
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-sm text-slate"><Link class="font-semibold text-brand" href="/app/agreements">Agreements</Link></p>
            <h1 class="text-2xl font-semibold text-ink">{{ agreement.number }}</h1>
            <span class="mt-2 inline-flex"><Badge :tone="tone(agreement.status)">{{ agreement.status_label }}</Badge></span>
        </div>
        <div class="flex flex-wrap gap-2">
            <Link v-if="can.includes('agreements.update') && agreement.status === 'draft'" :href="`${base}/edit`"><Button>Edit draft</Button></Link>
            <Button v-if="can.includes('agreements.activate') && agreement.status === 'draft'" type="button" @click="reason.post(`${base}/activate`)">Activate</Button>
        </div>
    </div>
    <Tabs class="mt-6" :tabs="tabs" :current="current" />
    <SectionError class="mt-4">
        <div v-if="current === 'overview'" class="grid gap-3 rounded-2xl bg-white p-4 text-sm shadow-sm ring-1 ring-slate-100 sm:grid-cols-2">
            <p><span class="text-slate">Customer</span><br>{{ agreement.customer }}</p>
            <p><span class="text-slate">Template</span><br>{{ agreement.template ?? 'None' }}</p>
            <p><span class="text-slate">Term</span><br>{{ agreement.start_date }} to {{ agreement.end_date }}</p>
            <p><span class="text-slate">Annual price</span><br>{{ money(agreement.arr_cents) }}</p>
            <p><span class="text-slate">Included hours</span><br>{{ agreement.included_hours }}</p>
            <p><span class="text-slate">Materials cap</span><br>{{ money(agreement.materials_cap_cents) }}</p>
            <p class="sm:col-span-2"><span class="text-slate">Notes</span><br>{{ agreement.notes || 'None' }}</p>
            <p v-if="agreement.lost_reason" class="sm:col-span-2">{{ agreement.lost_reason }}</p>
        </div>
        <div v-else-if="current === 'units'" class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
            <p v-if="units.length === 0" class="text-sm text-slate">No units are on this agreement.</p>
            <ul v-else class="divide-y divide-slate-100 text-sm">
                <li v-for="unit in units" :key="unit.ulid" class="flex flex-wrap justify-between gap-2 py-2">
                    <span>{{ unit.label || 'Unit' }} · {{ unit.location }}</span>
                    <span>{{ unit.cadence }}</span>
                </li>
            </ul>
        </div>
        <div v-else-if="current === 'visits'" class="space-y-4">
            <p v-if="visits.length === 0" class="text-sm text-slate">No visits yet. Activate the agreement to build the schedule.</p>
            <div class="overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
                <table class="min-w-full text-sm">
                    <thead class="text-left text-slate"><tr><th class="px-4 py-3">Due</th><th class="px-4 py-3">Window</th><th class="px-4 py-3">Unit</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Work order</th></tr></thead>
                    <tbody>
                        <tr v-for="visit in visits" :key="visit.ulid" class="border-t border-slate-100">
                            <td class="px-4 py-3">{{ visit.due_date }}</td>
                            <td class="px-4 py-3">{{ visit.window }}</td>
                            <td class="px-4 py-3">{{ visit.unit }}</td>
                            <td class="px-4 py-3"><Badge :tone="tone(visit.status)">{{ visit.status_label }}</Badge></td>
                            <td class="px-4 py-3">
                                <Link v-if="visit.work_order_ulid" class="font-semibold text-brand" :href="`/app/work-orders/${visit.work_order_ulid}`">{{ visit.work_order_number }}</Link>
                                <Link v-if="visit.status === 'completed'" class="ml-3 font-semibold text-brand" :href="`${base}/visits/${visit.ulid}/completion`">Record</Link>
                                <span v-if="!visit.work_order_ulid && visit.status !== 'completed'">Not created</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <form v-if="can.includes('agreements.update')" class="grid max-w-xl gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100" @submit.prevent="skip.transform((data) => ({ reason: data.reason })).post(`${base}/visits/${skip.visit}/skip`)">
                <label class="text-sm font-semibold text-ink" for="skip-visit">Skip a scheduled visit</label>
                <select id="skip-visit" v-model="skip.visit" class="h-10 rounded-xl border border-slate-200 px-3 text-sm">
                    <option value="">Choose a visit</option>
                    <option v-for="visit in visits.filter((item) => item.status === 'scheduled')" :key="visit.ulid" :value="visit.ulid">{{ visit.due_date }} · {{ visit.unit }}</option>
                </select>
                <Input id="skip-reason" v-model="skip.reason" label="Reason" :error="skip.errors.reason" />
                <Button type="submit" :disabled="skip.processing || skip.visit === ''">Skip visit</Button>
            </form>
            <Button v-if="can.includes('agreements.update') && agreement.status === 'active'" type="button" @click="reason.post(`${base}/generate`)">Generate due work orders</Button>
        </div>
        <div v-else-if="current === 'work'" class="rounded-2xl bg-white p-4 text-sm shadow-sm ring-1 ring-slate-100">
            <p v-if="work_orders.length === 0">No work orders have been created from this agreement.</p>
            <ul v-else class="divide-y divide-slate-100">
                <li v-for="order in work_orders" :key="order.ulid" class="flex justify-between py-2">
                    <Link class="font-semibold text-brand" :href="`/app/work-orders/${order.ulid}`">{{ order.number }}</Link>
                    <span>{{ order.status_label }} · {{ order.due_date }}</span>
                </li>
            </ul>
        </div>
        <div v-else-if="current === 'usage'" class="grid gap-3 sm:grid-cols-2">
            <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
                <p class="text-sm text-slate">Labor hours</p>
                <p class="text-2xl font-semibold text-ink">{{ usage.labor_hours }} / {{ usage.included_hours }}</p>
                <p class="mt-2 text-sm" :class="usage.labor_state === 'within' ? 'text-slate' : 'text-red-700'">{{ warning(usage.labor_state) }}</p>
            </div>
            <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
                <p class="text-sm text-slate">Material cost</p>
                <p class="text-2xl font-semibold text-ink">{{ money(usage.material_cents) }} / {{ money(usage.materials_cap_cents) }}</p>
                <p class="mt-2 text-sm" :class="usage.material_state === 'within' ? 'text-slate' : 'text-red-700'">{{ warning(usage.material_state) }}</p>
            </div>
        </div>
        <div v-else-if="current === 'renewal'" class="space-y-4 rounded-2xl bg-white p-4 text-sm shadow-sm ring-1 ring-slate-100">
            <p>Renewal date {{ agreement.renewal_date ?? 'not set' }}. Auto renew is {{ agreement.auto_renew ? 'on' : 'off' }}.</p>
            <p v-if="agreement.renewed_from">Renewed from <Link class="font-semibold text-brand" :href="`/app/agreements/${agreement.renewed_from.ulid}`">{{ agreement.renewed_from.number }}</Link>.</p>
            <p v-else>This agreement was not renewed from an earlier term.</p>
            <div class="flex flex-wrap gap-2">
                <Button v-if="can.includes('agreements.renew')" type="button" @click="reason.post(`${base}/renew`)">Renew</Button>
            </div>
        </div>
        <div v-else class="rounded-2xl bg-white p-4 text-sm shadow-sm ring-1 ring-slate-100">
            <p v-if="documents.length === 0">No photos or signatures have been filed on the visits yet.</p>
            <ul v-else class="divide-y divide-slate-100">
                <li v-for="file in documents" :key="file.href" class="flex justify-between py-2">
                    <a class="font-semibold text-brand" :href="file.href">{{ file.name }}</a>
                    <span>{{ file.kind }}</span>
                </li>
            </ul>
        </div>
        <form v-if="can.includes('agreements.cancel') && !['canceled', 'renewed'].includes(agreement.status)" class="mt-6 max-w-xl space-y-3" @submit.prevent="reason.post(`${base}/cancel`)">
            <Input id="agreement-reason" v-model="reason.reason" label="Reason to cancel or mark lost" :error="reason.errors.reason" />
            <div class="flex flex-wrap gap-2">
                <Button type="submit" :disabled="reason.processing">Cancel agreement</Button>
                <Button type="button" :disabled="reason.processing" @click="reason.post(`${base}/lost`)">Mark lost</Button>
            </div>
        </form>
    </SectionError>
</template>
