<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

type Row = { kind: string; number: string; title: string; customer: string; href: string; loss_cents: number; margin_percent: number | null };

const props = defineProps<{
    rows: Row[];
    filters: { kind: string; customer: string };
    customers: Array<{ ulid: string; name: string }>;
}>();

const filters = ref({ ...props.filters });

function money(cents: number): string {
    return `$${Math.floor(cents / 100)}.${String(Math.abs(cents) % 100).padStart(2, '0')}`;
}

function apply(): void {
    router.get('/app/reports/jobs-losing-money', { ...filters.value }, { preserveState: true });
}
</script>

<template>
    <Head title="Jobs losing money" />
    <h1 class="text-2xl font-semibold text-ink">Jobs losing money</h1>
    <p class="mt-2 text-sm text-slate-500">Work orders and projects whose cost is higher than the billed amount, or the contract value when nothing has been billed. Sorted by the largest loss.</p>
    <form class="mt-6 mb-16 grid gap-3 rounded-2xl bg-white p-4 shadow-sm sm:grid-cols-3" @submit.prevent="apply">
        <Select id="losing-kind" v-model="filters.kind" label="Kind" :options="[{ value: '', label: 'Jobs and projects' }, { value: 'work_order', label: 'Work orders' }, { value: 'project', label: 'Projects' }]" />
        <Select id="losing-customer" v-model="filters.customer" label="Customer" :options="[{ value: '', label: 'Any customer' }, ...customers.map((row) => ({ value: row.ulid, label: row.name }))]" />
        <div class="flex items-end"><Button type="submit">Apply filters</Button></div>
    </form>
    <SectionError class="mt-6">
        <p v-if="rows.length === 0" class="text-sm text-slate-500">Nothing is losing money.</p>
        <table v-else class="w-full overflow-hidden rounded-xl bg-white text-sm shadow-sm">
            <thead class="text-left text-[10px] uppercase tracking-[0.5px] text-brand/60">
                <tr>
                    <th class="px-4 py-3">Number</th>
                    <th class="px-4 py-3">Title</th>
                    <th class="px-4 py-3">Customer</th>
                    <th class="px-4 py-3">Kind</th>
                    <th class="px-4 py-3">Loss</th>
                    <th class="px-4 py-3">Margin</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="row.href" class="border-t border-brand/10">
                    <td class="px-4 py-3"><Link class="font-semibold text-brand" :href="row.href">{{ row.number }}</Link></td>
                    <td class="px-4 py-3">{{ row.title }}</td>
                    <td class="px-4 py-3">{{ row.customer }}</td>
                    <td class="px-4 py-3">{{ row.kind === 'project' ? 'Project' : 'Work order' }}</td>
                    <td class="px-4 py-3">{{ money(row.loss_cents) }}</td>
                    <td class="px-4 py-3">{{ row.margin_percent === null ? '—' : `${row.margin_percent.toFixed(1)}%` }}</td>
                </tr>
            </tbody>
        </table>
    </SectionError>
</template>
