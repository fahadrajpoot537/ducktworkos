<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { Paginated } from '@/types';

defineProps<{
    customers: Paginated<{
        ulid: string;
        type: string;
        name: string;
        company_name: string | null;
        email: string | null;
        phone: string | null;
        locations_count: number;
        status: string;
        customer_number: string | null;
    }>;
    filters: { search: string; status: string };
}>();

const can = computed(() => usePage().props.auth.can);
const columns = [
    { key: 'name', label: 'Name' },
    { key: 'type', label: 'Type' },
    { key: 'email', label: 'Email' },
    { key: 'phone', label: 'Phone' },
    { key: 'locations_count', label: 'Locations' },
    { key: 'status', label: 'Status' },
];
</script>

<template>
    <Head title="Customers" />
    <PageHeader title="Customers">
        <Link v-if="can.includes('customers.create')" href="/app/customers/create" prefetch><Button class="w-full rounded-xl sm:w-auto">New customer</Button></Link>
    </PageHeader>
    <div class="mt-5">
        <DataTable
            :columns="columns"
            :rows="customers.data"
            :search="filters.search"
            :links="customers.links"
            :total="customers.total"
            search-placeholder="Search customers..."
            :params="{ status: filters.status }"
            :only="['customers', 'filters']"
        >
            <template #filters>
                <div class="flex gap-2">
                    <button type="button" class="h-10 rounded-xl px-3 text-sm" :class="filters.status === 'archived' ? 'bg-white text-[#0b1b4a] ring-1 ring-slate-200' : 'bg-[#011441] text-white'" @click="router.get('/app/customers', { search: filters.search }, { preserveState: true, only: ['customers', 'filters'] })">Active</button>
                    <button type="button" class="h-10 rounded-xl px-3 text-sm" :class="filters.status === 'archived' ? 'bg-[#011441] text-white' : 'bg-white text-[#0b1b4a] ring-1 ring-slate-200'" @click="router.get('/app/customers', { search: filters.search, status: 'archived' }, { preserveState: true, only: ['customers', 'filters'] })">Archived</button>
                </div>
            </template>
            <template #cell-name="{ row, value }">
                <span class="flex items-center gap-2">
                    <span class="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-[#e8eefc] text-xs font-semibold text-[#0b1b4a]">{{ String(value).slice(0, 1) }}</span>
                    <span>
                        <span class="block font-semibold">{{ value }}</span>
                        <span v-if="row.customer_number" class="block text-xs text-slate-400">{{ row.customer_number }}</span>
                    </span>
                </span>
            </template>
            <template #cell-type="{ value }">
                <StatusBadge :status="String(value)" />
            </template>
            <template #cell-phone="{ value }">
                <span class="whitespace-nowrap">{{ value ?? '—' }}</span>
            </template>
            <template #cell-locations_count="{ value }">
                <span class="text-slate-600">{{ value }} {{ Number(value) === 1 ? 'location' : 'locations' }}</span>
            </template>
            <template #cell-status="{ value }">
                <StatusBadge :status="String(value)" />
            </template>
            <template #actions="{ row }">
                <Link v-if="filters.status !== 'archived'" :href="`/app/customers/${row.ulid}`" prefetch class="text-sm font-semibold text-brand">Open</Link>
                <button v-else type="button" class="text-sm font-semibold text-brand" @click="router.post(`/app/customers/${row.ulid}/restore`)">Restore</button>
            </template>
        </DataTable>
    </div>
</template>
