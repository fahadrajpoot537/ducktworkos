<script lang="ts">
import AdminLayout from '@/Layouts/AdminLayout.vue';

export default { layout: AdminLayout };
</script>

<script setup lang="ts">
import DataTable from '@/Components/ui/DataTable.vue';
import { Head, Link } from '@inertiajs/vue3';
import type { Paginated } from '@/types';

defineProps<{
    companies: Paginated<Record<string, string | number | null>>;
    filters: { search: string };
}>();

const columns = [
    { key: 'name', label: 'Name' },
    { key: 'status', label: 'Status' },
    { key: 'users_count', label: 'Users' },
    { key: 'created_at', label: 'Created' },
];
</script>

<template>
    <Head title="Companies" />
    <h1 class="text-2xl font-semibold text-ink">Companies</h1>
    <p class="mt-1 max-w-2xl text-sm text-muted">Open a company to suspend it, restore it, or sign in as its admin.</p>
    <div class="mt-6">
        <DataTable :columns="columns" :rows="companies.data" :search="filters.search" :links="companies.links" :only="['companies', 'filters']">
            <template #actions="{ row }">
                <Link :href="`/admin/companies/${row.ulid}`" prefetch class="text-sm font-semibold text-brand">Open</Link>
            </template>
        </DataTable>
    </div>
</template>
