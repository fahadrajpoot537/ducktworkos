<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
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
const query = ref('');
const loading = ref(false);

const pills = computed(() => [
    { value: '', label: 'All' },
    ...props.statuses.map((status) => ({ value: status, label: status.charAt(0).toUpperCase() + status.slice(1) })),
]);

const visible = computed(() => {
    const term = query.value.trim().toLowerCase();

    if (term === '') {
        return props.quotes.data;
    }

    return props.quotes.data.filter((row) => `${row.number} ${row.customer ?? ''}`.toLowerCase().includes(term));
});

function money(cents: number): string {
    const abs = Math.abs(cents);

    return `$${Math.floor(abs / 100).toLocaleString('en-US')}.${String(abs % 100).padStart(2, '0')}`;
}

function apply(): void {
    loading.value = true;
    router.get('/app/quotes', { ...filters.value }, {
        preserveState: true,
        onFinish: () => {
            loading.value = false;
        },
    });
}

function chooseStatus(value: string): void {
    filters.value.status = value;
    apply();
}
</script>

<template>
    <Head title="Quotes" />
    <div class="mx-auto flex max-w-[1440px] flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="inline-block border-b-4 border-accent pb-0.5 text-2xl font-bold text-brand">Quotes</h1>
                <p class="mt-1.5 max-w-xl text-xs text-brand/70">Price the work, then send it. The email goes to the customer's billing address, and they can accept with no account. One accepted quote becomes one job.</p>
            </div>
            <Link v-if="can.includes('quotes.create')" href="/app/quotes/create"><Button>New quote</Button></Link>
        </div>

        <SectionError>
            <section class="rounded-xl bg-white px-5 py-5 shadow-sm">
                <div class="flex flex-wrap gap-1.5 border-b border-brand/10 pb-3">
                    <button
                        v-for="pill in pills"
                        :key="pill.label"
                        type="button"
                        class="rounded-full px-2.5 py-1 text-[11px]"
                        :class="filters.status === pill.value ? 'bg-brand font-semibold text-white' : 'border border-brand/15 font-medium text-brand'"
                        @click="chooseStatus(pill.value)"
                    >
                        {{ pill.label }}
                    </button>
                </div>
                <form class="mt-4 grid items-end gap-3 sm:grid-cols-[minmax(0,1fr)_16rem_auto]" @submit.prevent="apply">
                    <label class="block text-xs font-medium text-brand">
                        Search
                        <input v-model="query" type="search" placeholder="Number or customer" class="mt-1 block h-9 w-full rounded-lg bg-canvas px-3 text-xs text-brand placeholder:text-brand/50 focus:outline-none focus:ring-2 focus:ring-brand/15">
                    </label>
                    <Select id="filter_customer" v-model="filters.customer" label="Customer" :options="[{ value: '', label: 'Any customer' }, ...customers.map((row) => ({ value: row.ulid, label: row.name }))]" />
                    <Button type="submit" :disabled="loading">{{ loading ? 'Loading…' : 'Apply' }}</Button>
                </form>
            </section>

            <div class="mt-5 overflow-hidden rounded-xl bg-white shadow-sm">
                <Link
                    v-for="quote in visible"
                    :key="quote.ulid"
                    :href="`/app/quotes/${quote.ulid}`"
                    class="grid items-center gap-2 border-t border-brand/10 px-5 py-4 first:border-t-0 sm:grid-cols-[8rem_minmax(0,1fr)_7rem_7rem] hover:bg-canvas"
                >
                    <span class="font-semibold text-brand">{{ quote.number }}</span>
                    <span class="min-w-0 truncate text-sm text-brand">{{ quote.customer ?? 'No customer' }}</span>
                    <StatusBadge :status="quote.status" />
                    <span class="text-right text-sm font-semibold text-brand">{{ money(quote.total_cents) }}<span class="mt-0.5 block text-[11px] font-medium text-brand/60">{{ quote.valid_until ?? 'No end date' }}</span></span>
                </Link>
                <p v-if="visible.length === 0" class="px-5 py-10 text-sm text-brand/70">No quotes match these filters.</p>
            </div>
        </SectionError>
    </div>
</template>
