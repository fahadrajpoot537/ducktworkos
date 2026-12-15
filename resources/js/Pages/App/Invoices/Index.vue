<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { Paginated } from '@/types';

const props = defineProps<{
    invoices: Paginated<{
        ulid: string;
        number: string;
        status: string;
        customer: string | null;
        total_cents: number;
        amount_paid_cents: number;
        issued_at: string | null;
    }>;
    filters: { status: string; customer: string; date_from: string; date_to: string };
    customers: { ulid: string; name: string }[];
    work_orders: { ulid: string; number: string; title: string }[];
    statuses: string[];
}>();

const can = computed(() => usePage().props.auth.can);
const filters = ref({ ...props.filters });
const loading = ref(false);
const generate = useForm({ work_order_ulid: '' });

function money(cents: number): string {
    const abs = Math.abs(cents);
    return `$${Math.floor(abs / 100)}.${String(abs % 100).padStart(2, '0')}`;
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

function createInvoice(): void {
    generate.post('/app/invoices');
}
</script>

<template>
    <Head title="Invoices" />
    <h1 class="text-2xl font-semibold text-ink">Invoices</h1>
    <form v-if="can.includes('service-invoices.create')" class="mt-4 grid gap-3 sm:grid-cols-[1fr_auto]" @submit.prevent="createInvoice">
        <Select id="work_order_ulid" v-model="generate.work_order_ulid" label="Completed job" :options="[{ value: '', label: 'Choose a job' }, ...work_orders.map((row) => ({ value: row.ulid, label: `${row.number} · ${row.title}` }))]" :error="generate.errors.work_order_ulid" />
        <div class="self-end"><Button type="submit" :disabled="generate.processing">Create invoice</Button></div>
    </form>
    <form class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="apply">
        <Select id="filter_status" v-model="filters.status" label="Status" :options="[{ value: '', label: 'Any status' }, ...statuses.map((status) => ({ value: status, label: status.replaceAll('_', ' ') }))]" />
        <Select id="filter_customer" v-model="filters.customer" label="Customer" :options="[{ value: '', label: 'Any customer' }, ...customers.map((row) => ({ value: row.ulid, label: row.name }))]" />
        <Input id="date_from" v-model="filters.date_from" type="date" label="From" />
        <Input id="date_to" v-model="filters.date_to" type="date" label="To" />
        <div class="sm:col-span-2 lg:col-span-4"><Button type="submit" :disabled="loading">{{ loading ? 'Loading…' : 'Apply filters' }}</Button></div>
    </form>
    <SectionError class="mt-6">
        <div class="overflow-x-auto rounded-xl bg-white ring-1 ring-line">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-slate">
                        <th class="px-4 py-3">Number</th>
                        <th class="px-4 py-3">Customer</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Total</th>
                        <th class="px-4 py-3">Paid</th>
                        <th class="px-4 py-3">Issued</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="invoice in invoices.data" :key="invoice.ulid" class="border-t border-line">
                        <td class="px-4 py-3"><Link class="font-semibold text-brand" :href="`/app/invoices/${invoice.ulid}`">{{ invoice.number }}</Link></td>
                        <td class="px-4 py-3">{{ invoice.customer }}</td>
                        <td class="px-4 py-3">{{ invoice.status.replaceAll('_', ' ') }}</td>
                        <td class="px-4 py-3">{{ money(invoice.total_cents) }}</td>
                        <td class="px-4 py-3">{{ money(invoice.amount_paid_cents) }}</td>
                        <td class="px-4 py-3">{{ invoice.issued_at ?? 'Draft' }}</td>
                    </tr>
                    <tr v-if="invoices.data.length === 0">
                        <td class="px-4 py-8 text-slate" colspan="6">No invoices match these filters.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-if="invoices.last_page > 1" class="mt-4 flex gap-3 text-sm">
            <Link v-if="invoices.prev_page_url" class="font-semibold text-brand" :href="invoices.prev_page_url">Previous</Link>
            <span>Page {{ invoices.current_page }} of {{ invoices.last_page }}</span>
            <Link v-if="invoices.next_page_url" class="font-semibold text-brand" :href="invoices.next_page_url">Next</Link>
        </div>
    </SectionError>
</template>
