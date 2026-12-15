<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { Paginated } from '@/types';

type Row = {
    ulid: string;
    number: string;
    status: string;
    customer: string | null;
    total_cents: number;
    amount_paid_cents: number;
    balance_cents: number;
    issued_at: string | null;
    due_at: string | null;
    overdue: boolean;
};

const props = defineProps<{
    invoices: Paginated<Row>;
    summary: {
        outstanding_cents: number;
        overdue_cents: number;
        paid_month_cents: number;
        average_days: number | null;
        drafts: number;
        counts: Record<string, number>;
        customers: { name: string; open_count: number; balance_cents: number; overdue_cents: number }[];
    };
    filters: { status: string; customer: string; date_from: string; date_to: string };
    customers: { ulid: string; name: string }[];
    work_orders: { ulid: string; number: string; title: string }[];
    statuses: string[];
}>();

const can = computed(() => usePage().props.auth.can);
const filters = ref({ ...props.filters });
const query = ref('');
const loading = ref(false);
const selected = ref(props.invoices.data[0]?.ulid ?? '');
const generate = useForm({ work_order_ulid: '' });

const pills = [
    { value: '', label: 'All' },
    { value: 'draft', label: 'Draft' },
    { value: 'sent', label: 'Sent' },
    { value: 'partially_paid', label: 'Partial' },
    { value: 'paid', label: 'Paid' },
    { value: 'void', label: 'Void' },
];

const visible = computed(() => {
    const term = query.value.trim().toLowerCase();

    if (term === '') {
        return props.invoices.data;
    }

    return props.invoices.data.filter((row) => `${row.number} ${row.customer ?? ''}`.toLowerCase().includes(term));
});

const current = computed(() => visible.value.find((row) => row.ulid === selected.value) ?? visible.value[0] ?? null);

const kpis = computed(() => [
    { label: 'Outstanding (A/R)', value: compact(props.summary.outstanding_cents), note: 'Open invoices', warn: false },
    { label: 'Overdue', value: compact(props.summary.overdue_cents), note: props.summary.overdue_cents > 0 ? 'Past due' : 'None past due', warn: props.summary.overdue_cents > 0 },
    { label: 'Paid this month', value: compact(props.summary.paid_month_cents), note: 'Recorded payments', warn: false },
    { label: 'Avg. days to pay', value: props.summary.average_days === null ? '—' : String(props.summary.average_days), note: 'From issue to payment', warn: false },
    { label: 'Drafts', value: String(props.summary.drafts), note: 'Not sent yet', warn: false },
]);

function money(cents: number): string {
    const sign = cents < 0 ? '-' : '';
    const abs = Math.abs(cents);

    return `${sign}$${Math.floor(abs / 100).toLocaleString('en-US')}.${String(abs % 100).padStart(2, '0')}`;
}

function compact(cents: number): string {
    const dollars = Math.abs(cents) / 100;

    if (dollars >= 1000) {
        return `${cents < 0 ? '-' : ''}$${(dollars / 1000).toFixed(1)}k`;
    }

    return money(cents);
}

function initials(name: string | null): string {
    const parts = (name ?? 'C').split(' ').filter((part) => part !== '');

    return parts.slice(0, 2).map((part) => part.slice(0, 1).toUpperCase()).join('');
}

function statusClass(status: string, due: string | null): string {
    if (status === 'paid') {
        return 'bg-brand text-white';
    }

    if (status === 'partially_paid' || (due !== null && status !== 'void' && status !== 'draft' && due < new Date().toISOString().slice(0, 10))) {
        return 'bg-accent font-semibold text-brand';
    }

    return 'border border-brand/25 text-brand';
}

function label(status: string, overdue = false): string {
    return overdue ? 'overdue' : status.replaceAll('_', ' ');
}

function apply(): void {
    loading.value = true;
    router.get('/app/invoices', { ...filters.value }, {
        preserveState: true,
        onFinish: () => {
            loading.value = false;
        },
    });
}

function chooseStatus(value: string): void {
    filters.value.status = value;
    apply();
}

function createInvoice(): void {
    generate.post('/app/invoices');
}

function count(value: string): number {
    return props.summary.counts[value === '' ? 'all' : value] ?? 0;
}
</script>

<template>
    <Head title="Invoices" />
    <div class="mx-auto flex max-w-[1440px] flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="inline-block border-b-4 border-accent pb-0.5 text-2xl font-bold text-brand">Invoices</h1>
                <p class="mt-1.5 text-xs text-brand/70">Issued jobs, recorded payments, and what is still open.</p>
            </div>
            <form v-if="can.includes('service-invoices.create')" class="flex flex-wrap items-end gap-2" @submit.prevent="createInvoice">
                <div class="w-64">
                    <Select id="work_order_ulid" v-model="generate.work_order_ulid" label="Completed job" :options="[{ value: '', label: 'Choose a job' }, ...work_orders.map((row) => ({ value: row.ulid, label: `${row.number} · ${row.title}` }))]" :error="generate.errors.work_order_ulid" />
                </div>
                <Button type="submit" :disabled="generate.processing">Create invoice</Button>
            </form>
        </div>

        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <article v-for="card in kpis" :key="card.label" class="rounded-xl border-t-4 border-accent bg-white p-4 shadow-sm">
                <p class="text-[11px] font-medium text-brand/70">{{ card.label }}</p>
                <p class="mt-1 text-xl font-bold text-brand">{{ card.value }}</p>
                <p class="mt-2 inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-medium" :class="card.warn ? 'bg-accent font-semibold text-brand' : 'border border-brand/20 text-brand'">{{ card.note }}</p>
            </article>
        </section>

        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_18rem]">
            <SectionError class="space-y-5">
                <section class="rounded-xl bg-white px-5 py-5 shadow-sm">
                    <div class="flex flex-wrap gap-1.5 border-b border-brand/10 pb-3">
                        <button
                            v-for="pill in pills"
                            :key="pill.label"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px]"
                            :class="filters.status === pill.value ? 'bg-brand font-semibold text-white' : 'border border-brand/15 font-medium text-brand'"
                            @click="chooseStatus(pill.value)"
                        >
                            {{ pill.label }}
                            <span class="rounded-full px-1.5 text-[10px] font-bold" :class="filters.status === pill.value ? 'bg-accent text-brand' : 'bg-canvas text-brand'">{{ count(pill.value) }}</span>
                        </button>
                    </div>
                    <form class="mt-4 mb-6 space-y-3" @submit.prevent="apply">
                        <label class="block text-xs font-medium text-brand">
                            <span class="sr-only">Search</span>
                            <input v-model="query" type="search" placeholder="Search invoices" class="block h-9 w-full rounded-lg bg-canvas px-3 text-xs text-brand placeholder:text-brand/50 focus:outline-none focus:ring-2 focus:ring-brand/15">
                        </label>
                        <div class="flex flex-wrap items-end gap-2">
                        <label class="min-w-40 flex-1 text-xs font-medium text-brand" for="filter_customer">
                            Customer
                            <select id="filter_customer" v-model="filters.customer" class="mt-1 block h-9 w-full rounded-lg border border-brand/15 bg-white px-2 text-xs text-brand">
                                <option value="">Any customer</option>
                                <option v-for="row in customers" :key="row.ulid" :value="row.ulid">{{ row.name }}</option>
                            </select>
                        </label>
                            <label class="text-xs font-medium text-brand" for="date_from">From
                                <input id="date_from" v-model="filters.date_from" type="date" class="mt-1 block h-9 rounded-lg border border-brand/15 bg-white px-2 text-xs">
                            </label>
                            <label class="text-xs font-medium text-brand" for="date_to">To
                                <input id="date_to" v-model="filters.date_to" type="date" class="mt-1 block h-9 rounded-lg border border-brand/15 bg-white px-2 text-xs">
                            </label>
                            <Button type="submit" variant="ghost" :disabled="loading">{{ loading ? 'Loading…' : 'Apply' }}</Button>
                        </div>
                    </form>
                    <div class="mt-3 overflow-x-auto">
                        <table class="min-w-full text-left">
                            <thead>
                                <tr class="border-b border-brand/10 text-[10px] font-bold tracking-[0.5px] text-brand/60 uppercase">
                                    <th class="px-2 py-2.5">Number</th>
                                    <th class="px-2 py-2.5">Customer</th>
                                    <th class="px-2 py-2.5">Issued</th>
                                    <th class="px-2 py-2.5">Due</th>
                                    <th class="px-2 py-2.5 text-right">Amount</th>
                                    <th class="px-2 py-2.5">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="invoice in visible"
                                    :key="invoice.ulid"
                                    class="cursor-pointer border-t border-brand/10"
                                    :class="current?.ulid === invoice.ulid ? 'bg-canvas/70' : ''"
                                    @click="selected = invoice.ulid"
                                >
                                    <td class="px-2 py-3 text-xs font-semibold text-brand">
                                        <Link :href="`/app/invoices/${invoice.ulid}`">{{ invoice.number }}</Link>
                                    </td>
                                    <td class="px-2 py-3">
                                        <span class="flex items-center gap-2.5">
                                            <span class="grid size-7 shrink-0 place-items-center rounded-full bg-canvas text-[10px] font-bold text-brand">{{ initials(invoice.customer) }}</span>
                                            <span class="text-xs font-semibold text-brand">{{ invoice.customer ?? 'Customer' }}</span>
                                        </span>
                                    </td>
                                    <td class="px-2 py-3 text-[11px] text-brand/80">{{ invoice.issued_at ?? '—' }}</td>
                                    <td class="px-2 py-3 text-[11px] text-brand/80">{{ invoice.due_at ?? '—' }}</td>
                                    <td class="px-2 py-3 text-right text-xs font-semibold text-brand">{{ money(invoice.total_cents) }}</td>
                                    <td class="px-2 py-3">
                                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-medium capitalize" :class="statusClass(invoice.status, invoice.due_at)">{{ label(invoice.status, invoice.overdue) }}</span>
                                    </td>
                                </tr>
                                <tr v-if="visible.length === 0">
                                    <td class="px-2 py-10 text-sm text-brand/60" colspan="6">No invoices match these filters.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-brand/10 pt-3 text-[11px] text-brand/70">
                        <p>Showing {{ visible.length }} of {{ invoices.total }}</p>
                        <div class="flex items-center gap-1">
                            <Link v-if="invoices.prev_page_url" class="rounded px-2 py-1" :href="invoices.prev_page_url">Previous</Link>
                            <span class="grid size-6 place-items-center rounded bg-brand font-semibold text-white">{{ invoices.current_page }}</span>
                            <span class="text-brand/70">of {{ invoices.last_page }}</span>
                            <Link v-if="invoices.next_page_url" class="rounded px-2 py-1 font-medium text-brand" :href="invoices.next_page_url">Next</Link>
                        </div>
                    </div>
                </section>

                <section class="rounded-xl bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between border-b border-brand/10 pb-3">
                        <h2 class="text-sm font-bold text-brand">Customers with open balances</h2>
                    </div>
                    <p v-if="summary.customers.length === 0" class="pt-4 text-sm text-brand/60">No open balances.</p>
                    <ul v-else class="divide-y divide-brand/10">
                        <li v-for="row in summary.customers" :key="row.name" class="flex items-center gap-3 py-3">
                            <span class="grid size-7 place-items-center rounded-full bg-canvas text-[10px] font-bold text-brand">{{ initials(row.name) }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-xs font-semibold text-brand">{{ row.name }}</span>
                                <span class="block text-[10px] text-brand/60">{{ row.open_count }} open</span>
                            </span>
                            <span class="text-right text-xs font-semibold text-brand">{{ money(row.balance_cents) }}</span>
                            <span class="w-20 text-right text-xs" :class="row.overdue_cents > 0 ? 'font-semibold text-brand' : 'text-brand/70'">{{ row.overdue_cents > 0 ? money(row.overdue_cents) : '—' }}</span>
                        </li>
                    </ul>
                </section>
            </SectionError>

            <aside v-if="current" class="rounded-xl bg-white p-5 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-brand">{{ current.number }}</h2>
                        <p class="text-[11px] text-brand/60">{{ current.customer }}</p>
                    </div>
                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold capitalize" :class="statusClass(current.status, current.due_at)">{{ label(current.status, current.overdue) }}</span>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-brand/10 pt-4 text-[11px]">
                    <div>
                        <dt class="text-[9px] font-semibold tracking-wide text-brand/50 uppercase">Issued</dt>
                        <dd class="mt-0.5 font-medium text-brand">{{ current.issued_at ?? 'Not issued' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[9px] font-semibold tracking-wide text-brand/50 uppercase">Due</dt>
                        <dd class="mt-0.5 font-medium text-brand">{{ current.due_at ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[9px] font-semibold tracking-wide text-brand/50 uppercase">Total</dt>
                        <dd class="mt-0.5 font-medium text-brand">{{ money(current.total_cents) }}</dd>
                    </div>
                    <div>
                        <dt class="text-[9px] font-semibold tracking-wide text-brand/50 uppercase">Paid</dt>
                        <dd class="mt-0.5 font-medium text-brand">{{ money(current.amount_paid_cents) }}</dd>
                    </div>
                </dl>
                <div class="mt-4 rounded-lg bg-canvas px-3 py-2">
                    <p class="text-[9px] font-semibold tracking-wide text-brand/60 uppercase">Balance</p>
                    <p class="text-sm font-bold text-brand">{{ money(current.balance_cents) }}</p>
                </div>
                <Link class="mt-4 inline-flex w-full items-center justify-center rounded-lg bg-brand px-4 py-2 text-xs font-semibold text-white" :href="`/app/invoices/${current.ulid}`">Open invoice</Link>
            </aside>
        </div>
    </div>
</template>
