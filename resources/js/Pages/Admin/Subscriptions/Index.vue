<script lang="ts">
import AdminLayout from '@/Layouts/AdminLayout.vue';

export default { layout: AdminLayout };
</script>

<script setup lang="ts">
import DataTable from '@/Components/ui/DataTable.vue';
import { Head, Link } from '@inertiajs/vue3';
import type { Paginated } from '@/types';

defineProps<{
    subscriptions: Paginated<{
        ulid: string;
        company: string | null;
        company_ulid: string | null;
        plan: string | null;
        status: string;
        price_per_seat_cents: number;
        price: string;
        currency: string;
        seat_limit: number | null;
        trial_ends_at: string | null;
    }>;
    filters: { search: string; status: string };
}>();

const columns = [
    { key: 'company', label: 'Company' },
    { key: 'plan', label: 'Plan' },
    { key: 'status', label: 'Status' },
    { key: 'price', label: 'Price / seat' },
    { key: 'seat_limit', label: 'Seat limit' },
];
</script>

<template>
    <Head title="Subscriptions" />
    <h1 class="text-2xl font-semibold">Subscriptions</h1>
    <div class="mt-4">
        <DataTable :columns="columns" :rows="subscriptions.data" :links="subscriptions.links" :search="filters.search" :only="['subscriptions', 'filters']">
            <template #actions="{ row }">
                <Link v-if="row.company_ulid" :href="`/admin/subscriptions/${String(row.company_ulid)}`" class="font-semibold text-brand">Open</Link>
            </template>
        </DataTable>
    </div>
</template>
