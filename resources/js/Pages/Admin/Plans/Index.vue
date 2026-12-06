<script lang="ts">
import AdminLayout from '@/Layouts/AdminLayout.vue';

export default { layout: AdminLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import type { Paginated } from '@/types';

defineProps<{
    plans: Paginated<{
        ulid: string;
        name: string;
        slug: string;
        currency: string;
        price_per_seat_cents: number;
        billing_interval: string;
        min_seats: number;
        max_seats: number | null;
        is_active: boolean;
        sort_order: number;
    }>;
    filters: { search: string };
}>();

const columns = [
    { key: 'name', label: 'Name' },
    { key: 'slug', label: 'Slug' },
    { key: 'price_per_seat_cents', label: 'Price / seat (cents)' },
    { key: 'billing_interval', label: 'Interval' },
    { key: 'min_seats', label: 'Min seats' },
];

function archive(ulid: string): void {
    if (window.confirm('Archive this plan? Companies already on it keep their price.')) {
        router.delete(`/admin/plans/${ulid}`);
    }
}
</script>

<template>
    <Head title="Plans" />
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h1 class="text-2xl font-semibold">Plans</h1>
        <Link href="/admin/plans/create"><Button>New plan</Button></Link>
    </div>
    <div class="mt-4">
        <DataTable :columns="columns" :rows="plans.data" :links="plans.links" :search="filters.search" :only="['plans', 'filters']" />
    </div>
    <ul class="mt-4 space-y-2 text-sm">
        <li v-for="plan in plans.data" :key="plan.ulid" class="flex flex-col gap-2 rounded-lg bg-surface px-3 py-2 ring-1 ring-line sm:flex-row sm:items-center sm:justify-between">
            <span>{{ plan.name }} <span class="text-muted">{{ plan.is_active ? 'Active' : 'Hidden' }}</span></span>
            <span class="flex gap-3">
                <Link :href="`/admin/plans/${plan.ulid}/edit`" class="font-semibold text-brand">Edit</Link>
                <button type="button" class="font-semibold text-red-700" @click="archive(plan.ulid)">Archive</button>
            </span>
        </li>
    </ul>
</template>
