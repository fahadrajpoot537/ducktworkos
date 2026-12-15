<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import FilterBar from '@/Components/ui/FilterBar.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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

function apply(): void {
    loading.value = true;
    router.get('/app/agreements', { ...filters.value }, { preserveState: true, onFinish: () => { loading.value = false; } });
}
</script>

<template>
    <Head title="Agreements" />
    <PageHeader title="Agreements">
        <Link v-if="can.includes('agreements.create')" href="/app/agreements/create"><Button>New agreement</Button></Link>
    </PageHeader>
    <FilterBar @submit="apply">
        <Select id="agreement-status" v-model="filters.status" label="Status" :options="[{ value: '', label: 'Any status' }, ...statuses]" />
        <Select id="agreement-customer" v-model="filters.customer" label="Customer" :options="[{ value: '', label: 'Any customer' }, ...customers.map((row) => ({ value: row.ulid, label: row.name }))]" />
        <Select id="agreement-window" v-model="filters.window" label="Renewal window" :options="[{ value: '', label: 'Any date' }, ...windows]" />
        <div class="flex items-end"><Button type="submit" :disabled="loading">{{ loading ? 'Loading…' : 'Apply filters' }}</Button></div>
    </FilterBar>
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
                <StatusBadge :status="String(row.status)" :label="String(row.status_label)" />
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
