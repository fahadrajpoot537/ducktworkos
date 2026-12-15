<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import FilterBar from '@/Components/ui/FilterBar.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { Paginated } from '@/types';

const props = defineProps<{
    quotes: Paginated<{ ulid: string; number: string; status: string; customer: string | null; total_cents: number; valid_until: string | null }>;
    filters: { status: string; customer: string };
    customers: { ulid: string; name: string }[];
    statuses: string[];
}>();

const can = computed(() => usePage().props.auth.can);
const filters = ref({ ...props.filters });
const loading = ref(false);

function money(cents: number): string {
    const abs = Math.abs(cents);
    return `$${Math.floor(abs / 100)}.${String(abs % 100).padStart(2, '0')}`;
}

function apply(): void {
    loading.value = true;
    router.get('/app/quotes', { ...filters.value }, { preserveState: true, onFinish: () => { loading.value = false; } });
}
</script>

<template>
    <Head title="Quotes" />
    <PageHeader title="Quotes">
        <Link v-if="can.includes('quotes.create')" href="/app/quotes/create"><Button>New quote</Button></Link>
    </PageHeader>
    <FilterBar @submit="apply">
        <Select id="filter_status" v-model="filters.status" label="Status" :options="[{ value: '', label: 'Any status' }, ...statuses.map((status) => ({ value: status, label: status }))]" />
        <Select id="filter_customer" v-model="filters.customer" label="Customer" :options="[{ value: '', label: 'Any customer' }, ...customers.map((row) => ({ value: row.ulid, label: row.name }))]" />
        <div><Button type="submit" :disabled="loading">{{ loading ? 'Loading…' : 'Apply filters' }}</Button></div>
    </FilterBar>
    <SectionError class="mt-6">
        <div class="overflow-x-auto rounded-xl bg-white ring-1 ring-line">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-slate">
                        <th class="px-4 py-3">Number</th>
                        <th class="px-4 py-3">Customer</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Total</th>
                        <th class="px-4 py-3">Valid until</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="quote in quotes.data" :key="quote.ulid" class="border-t border-line">
                        <td class="px-4 py-3"><Link class="font-semibold text-brand" :href="`/app/quotes/${quote.ulid}`">{{ quote.number }}</Link></td>
                        <td class="px-4 py-3">{{ quote.customer }}</td>
                        <td class="px-4 py-3"><StatusBadge :status="quote.status" /></td>
                        <td class="px-4 py-3">{{ money(quote.total_cents) }}</td>
                        <td class="px-4 py-3">{{ quote.valid_until ?? 'Open' }}</td>
                    </tr>
                    <tr v-if="quotes.data.length === 0"><td class="px-4 py-8 text-slate" colspan="5">No quotes match these filters.</td></tr>
                </tbody>
            </table>
        </div>
    </SectionError>
</template>
