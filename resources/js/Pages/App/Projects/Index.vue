<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { Paginated } from '@/types';

type Row = { ulid: string; number: string; title: string; customer: string | null; status: string; status_label: string; estimated_total_cents: number };

const props = defineProps<{
    projects: Paginated<Row>;
    filters: { status: string; customer: string; search: string; date_from: string; date_to: string; sort: string; direction: string };
    customers: Array<{ ulid: string; name: string }>;
    statuses: Array<{ value: string; label: string }>;
}>();

const can = computed(() => usePage().props.auth.can);
const filters = ref({ ...props.filters });
const loading = ref(false);

function money(cents: number): string {
    return `$${Math.floor(cents / 100)}.${String(Math.abs(cents) % 100).padStart(2, '0')}`;
}

function query(): Record<string, string> {
    return Object.fromEntries(Object.entries(filters.value).filter(([, value]) => value !== ''));
}

function apply(): void {
    loading.value = true;
    router.get('/app/projects', query(), { preserveState: true, replace: true, onFinish: () => { loading.value = false; } });
}

function reset(): void {
    filters.value = { status: '', customer: '', search: '', date_from: '', date_to: '', sort: '', direction: '' };
    apply();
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
    <form class="mt-6 mb-16 grid gap-3 rounded-2xl bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="apply">
        <Select id="project-status" v-model="filters.status" label="Status" :options="[{ value: '', label: 'Any status' }, ...statuses]" />
        <Select id="project-customer" v-model="filters.customer" label="Customer" :options="[{ value: '', label: 'Any customer' }, ...customers.map((row) => ({ value: row.ulid, label: row.name }))]" />
        <Input id="project-from" v-model="filters.date_from" type="date" label="From" />
        <Input id="project-to" v-model="filters.date_to" type="date" label="To" />
        <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-4">
            <Button type="submit" :disabled="loading">{{ loading ? 'Loading…' : 'Apply filters' }}</Button>
            <Button type="button" variant="ghost" :disabled="loading" @click="reset">Reset</Button>
        </div>
    </form>
    <SectionError class="mt-6">
        <DataTable
            :columns="[{ key: 'number', label: 'Number', sort: true }, { key: 'title', label: 'Title', sort: true }, { key: 'customer', label: 'Customer' }, { key: 'status_label', label: 'Status', sort: true, sortKey: 'status' }, { key: 'estimated_total_cents', label: 'Estimate', sort: true }]"
            :rows="projects.data"
            :search="filters.search"
            search-placeholder="Search number, title, or customer"
            :sort="filters.sort"
            :direction="filters.direction"
            :params="{ status: filters.status, customer: filters.customer, date_from: filters.date_from, date_to: filters.date_to }"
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
