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
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { Paginated } from '@/types';

type Row = { ulid: string; number: string; title: string; customer: string | null; status: string; status_label: string; estimated_total_cents: number };

const props = defineProps<{
    projects: Paginated<Row>;
    filters: { status: string; customer: string; search: string };
    customers: Array<{ ulid: string; name: string }>;
    statuses: Array<{ value: string; label: string }>;
}>();

const can = computed(() => usePage().props.auth.can);
const filters = ref({ ...props.filters });
const loading = ref(false);

function money(cents: number): string {
    return `$${Math.floor(cents / 100)}.${String(Math.abs(cents) % 100).padStart(2, '0')}`;
}

function apply(): void {
    loading.value = true;
    router.get('/app/projects', { ...filters.value }, { preserveState: true, onFinish: () => { loading.value = false; } });
}
</script>

<template>
    <Head title="Projects" />
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-ink">Projects</h1>
            <span class="mt-1 block h-1 w-10 rounded-full bg-[#FCCA14]" />
        </div>
        <Link v-if="can.includes('projects.create')" href="/app/projects/create"><Button>New project</Button></Link>
    </div>
    <form class="mt-6 mb-16 grid gap-3 rounded-2xl bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="apply">
        <Select id="project-status" v-model="filters.status" label="Status" :options="[{ value: '', label: 'Any status' }, ...statuses]" />
        <Select id="project-customer" v-model="filters.customer" label="Customer" :options="[{ value: '', label: 'Any customer' }, ...customers.map((row) => ({ value: row.ulid, label: row.name }))]" />
        <div class="flex items-end"><Button type="submit" :disabled="loading">{{ loading ? 'Loading…' : 'Apply filters' }}</Button></div>
    </form>
    <SectionError class="mt-6">
        <DataTable
            :columns="[{ key: 'number', label: 'Number' }, { key: 'title', label: 'Title' }, { key: 'customer', label: 'Customer' }, { key: 'status_label', label: 'Status' }, { key: 'estimated_total_cents', label: 'Estimate' }]"
            :rows="projects.data"
            :search="filters.search"
            search-placeholder="Search number, title, or customer"
            :params="{ status: filters.status, customer: filters.customer }"
            :links="projects.links"
            :total="projects.total"
            :only="['projects']"
        >
            <template #cell-number="{ row }">
                <Link class="font-semibold text-brand" :href="`/app/projects/${String(row.ulid)}`">{{ row.number }}</Link>
            </template>
            <template #cell-status_label="{ row }">
                <Badge>{{ row.status_label }}</Badge>
            </template>
            <template #cell-estimated_total_cents="{ row }">
                {{ money(Number(row.estimated_total_cents)) }}
            </template>
        </DataTable>
    </SectionError>
</template>
