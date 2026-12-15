<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { Paginated } from '@/types';

type Row = { ulid: string; number: string; customer: string | null; status: string; status_label: string; renewal_date: string | null; arr_cents: number };

const props = defineProps<{
    agreements: Paginated<Row>;
    filters: { status: string; customer: string; window: string; search: string };
    customers: Array<{ ulid: string; name: string }>;
    statuses: Array<{ value: string; label: string }>;
    windows: Array<{ value: string; label: string }>;
}>();

const can = computed(() => usePage().props.auth.can);
const filters = ref({ ...props.filters });
const loading = ref(false);

function money(cents: number): string {
    return `$${Math.floor(cents / 100)}.${String(cents % 100).padStart(2, '0')}`;
}

function tone(status: string): 'brand' | 'accent' | 'neutral' | 'danger' {
    if (status === 'active' || status === 'renewed') return 'brand';
    if (status === 'expiring' || status === 'draft') return 'accent';
    if (status === 'canceled' || status === 'expired') return 'danger';
    return 'neutral';
}

function apply(): void {
    loading.value = true;
    router.get('/app/agreements', { ...filters.value }, { preserveState: true, onFinish: () => { loading.value = false; } });
}
</script>

<template>
    <Head title="Agreements" />
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-ink">Agreements</h1>
            <span class="mt-1 block h-1 w-10 rounded-full bg-[#FCCA14]" />
        </div>
        <Link v-if="can.includes('agreements.create')" href="/app/agreements/create"><Button>New agreement</Button></Link>
    </div>
    <form class="mt-6 mb-16 grid gap-3 rounded-2xl bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="apply">
        <Select id="agreement-status" v-model="filters.status" label="Status" :options="[{ value: '', label: 'Any status' }, ...statuses]" />
        <Select id="agreement-customer" v-model="filters.customer" label="Customer" :options="[{ value: '', label: 'Any customer' }, ...customers.map((row) => ({ value: row.ulid, label: row.name }))]" />
        <Select id="agreement-window" v-model="filters.window" label="Renewal window" :options="[{ value: '', label: 'Any date' }, ...windows]" />
        <div class="flex items-end"><Button type="submit" :disabled="loading">{{ loading ? 'Loading…' : 'Apply filters' }}</Button></div>
    </form>
    <SectionError class="mt-6">
        <DataTable
            :columns="[{ key: 'number', label: 'Number' }, { key: 'customer', label: 'Customer' }, { key: 'status_label', label: 'Status' }, { key: 'renewal_date', label: 'Renewal' }, { key: 'arr_cents', label: 'Annual price' }]"
            :rows="agreements.data"
            :search="filters.search"
            search-placeholder="Search number or customer"
            :params="{ status: filters.status, customer: filters.customer, window: filters.window }"
            :links="agreements.links"
            :total="agreements.total"
            :only="['agreements']"
        >
            <template #cell-number="{ row }">
                <Link class="font-semibold text-brand" :href="`/app/agreements/${String(row.ulid)}`">{{ row.number }}</Link>
            </template>
            <template #cell-status_label="{ row }">
                <Badge :tone="tone(String(row.status))">{{ row.status_label }}</Badge>
            </template>
            <template #cell-arr_cents="{ row }">{{ money(Number(row.arr_cents)) }}</template>
            <template #actions="{ row }">
                <Link class="font-semibold text-brand" :href="`/app/agreements/${String(row.ulid)}`">Open</Link>
            </template>
        </DataTable>
        <p v-if="agreements.data.length === 0" class="mt-4 text-sm text-slate">
            No agreements match these filters.
            <Link v-if="can.includes('agreements.create')" class="font-semibold text-brand" href="/app/agreements/create">Create an agreement</Link>
        </p>
    </SectionError>
</template>
