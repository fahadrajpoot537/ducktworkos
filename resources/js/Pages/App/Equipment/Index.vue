<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Badge from '@/Components/ui/Badge.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import Breadcrumbs from '@/Components/ui/Breadcrumbs.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import Button from '@/Components/ui/Button.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { Paginated } from '@/types';

const props = defineProps<{
    equipment: Paginated<{
        ulid: string;
        unit_tag: string | null;
        manufacturer: string;
        model: string | null;
        serial_number: string | null;
        status: string;
        replacement_flag: string;
        reasons: string[];
        warranty: string;
        customer: string | null;
        location: string | null;
        type: string | null;
        files_count: number;
    }>;
    filters: {
        search: string;
        status: string;
        flag: string;
        warranty: string;
        type: string;
        manufacturer: string;
    };
}>();

const page = usePage();
const can = computed(() => page.props.auth.can);
const selected = ref<string[]>([]);
const columns = [
    { key: 'unit_tag', label: 'Tag' },
    { key: 'manufacturer', label: 'Unit' },
    { key: 'customer', label: 'Customer' },
    { key: 'status', label: 'Status' },
    { key: 'warranty', label: 'Warranty' },
    { key: 'replacement_flag', label: 'Flag' },
];

function toggle(ulid: string): void {
    selected.value = selected.value.includes(ulid)
        ? selected.value.filter((value) => value !== ulid)
        : [...selected.value, ulid];
}

function apply(name: string, value: string): void {
    router.get('/app/equipment', { ...props.filters, [name]: value }, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <Head title="Equipment" />
    <Breadcrumbs :items="[{ label: 'Equipment' }]" />
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold text-ink">Equipment</h1>
        <div class="flex gap-3">
            <Link v-if="selected.length" :href="`/app/equipment/labels?ids=${selected.join(',')}`" class="text-sm font-semibold text-brand">Print labels</Link>
            <Link v-if="can.includes('equipment.create')" href="/app/equipment/create"><Button>Add equipment</Button></Link>
        </div>
    </div>
    <div class="mt-6 mb-16 flex flex-wrap gap-2 rounded-2xl bg-white p-4 shadow-sm">
        <select class="rounded-lg border border-line bg-surface px-3 py-2 text-sm" :value="filters.status" @change="apply('status', ($event.target as HTMLSelectElement).value)">
            <option value="">Any status</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
            <option value="needs_service">Needs service</option>
            <option value="decommissioned">Decommissioned</option>
            <option value="replaced">Replaced</option>
        </select>
        <select class="rounded-lg border border-line bg-surface px-3 py-2 text-sm" :value="filters.flag" @change="apply('flag', ($event.target as HTMLSelectElement).value)">
            <option value="">Any flag</option>
            <option value="none">None</option>
            <option value="watch">Watch</option>
            <option value="recommended">Recommended</option>
        </select>
        <select class="rounded-lg border border-line bg-surface px-3 py-2 text-sm" :value="filters.warranty" @change="apply('warranty', ($event.target as HTMLSelectElement).value)">
            <option value="">Any warranty</option>
            <option value="active">Active</option>
            <option value="expiring_soon">Expiring soon</option>
            <option value="expired">Expired</option>
            <option value="none">No warranty</option>
        </select>
    </div>
    <DataTable :columns="columns" :rows="equipment.data" :search="filters.search" :links="equipment.links" :only="['equipment', 'filters']">
        <template #actions="{ row }">
            <label class="mr-3 text-xs text-muted"><input type="checkbox" class="mr-1" :checked="selected.includes(String(row.ulid))" @change="toggle(String(row.ulid))">Label</label>
            <Link :href="`/app/equipment/${row.ulid}`" class="font-semibold text-brand">Open</Link>
        </template>
    </DataTable>
    <ul class="mt-4 space-y-2 lg:hidden">
        <li v-for="unit in equipment.data" :key="unit.ulid" class="rounded-xl bg-surface p-4 ring-1 ring-line">
            <Link :href="`/app/equipment/${unit.ulid}`" class="font-semibold text-ink">{{ unit.unit_tag || unit.manufacturer }} {{ unit.model }}</Link>
            <p class="text-sm text-muted">{{ unit.customer }} · {{ unit.location }}</p>
            <div class="mt-2 flex gap-2">
                <Badge>{{ unit.warranty.replaceAll('_', ' ') }}</Badge>
                <StatusBadge :status="unit.replacement_flag" />
            </div>
            <p v-for="reason in unit.reasons" :key="reason" class="mt-1 text-sm text-muted">{{ reason }}</p>
        </li>
    </ul>
</template>
