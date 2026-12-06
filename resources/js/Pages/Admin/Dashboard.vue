<script lang="ts">
import AdminLayout from '@/Layouts/AdminLayout.vue';

export default { layout: AdminLayout };
</script>

<script setup lang="ts">
import RegistrationsChart from '@/Components/RegistrationsChart.vue';
import Icon from '@/Components/ui/Icon.vue';
import Skeleton from '@/Components/ui/Skeleton.vue';
import { Deferred, Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    metrics: {
        companies: number;
        active: number;
        trial: number;
        suspended: number;
        plans: number;
        subscriptions: number;
        open_invoices: number;
        open_cents: number;
        seats: number;
        users: number;
        trials_ending: number;
    };
    subscriptions: {
        trialing: number;
        active: number;
        past_due: number;
        grace: number;
        suspended: number;
        canceled: number;
    };
    aging: Array<{ label: string; cents: number }>;
    revenue: Array<{ month: string; cents: number }>;
    attention: Array<{ title: string; detail: string; href: string }>;
    registrations?: Array<{ day: string; total: number }>;
    activity?: Array<{ event: string | null; description: string; created_at: string | null }>;
}>();

const cards = computed(() => [
    { label: 'Companies', value: String(props.metrics.companies), icon: 'company', href: '/admin/companies', pill: 'All workspaces', tone: 'sky' as const },
    { label: 'Active', value: String(props.metrics.active), icon: 'customers', href: '/admin/companies', pill: 'Open companies', tone: 'sky' as const },
    { label: 'Trial', value: String(props.metrics.trial), icon: 'activity', href: '/admin/subscriptions', pill: props.metrics.trials_ending > 0 ? `${props.metrics.trials_ending} ending in 7 days` : 'Still trialing', tone: props.metrics.trials_ending > 0 ? 'yellow' as const : 'sky' as const },
    { label: 'Suspended', value: String(props.metrics.suspended), icon: 'attention', href: '/admin/companies', pill: props.metrics.suspended > 0 ? 'Needs review' : 'None suspended', tone: props.metrics.suspended > 0 ? 'navy' as const : 'sky' as const },
    { label: 'Plans', value: String(props.metrics.plans), icon: 'plans', href: '/admin/plans', pill: 'Active plans', tone: 'sky' as const },
    { label: 'Subscriptions', value: String(props.metrics.subscriptions), icon: 'billing', href: '/admin/subscriptions', pill: 'Every status', tone: 'sky' as const },
    { label: 'Open invoices', value: String(props.metrics.open_invoices), icon: 'billing', href: '/admin/subscriptions', pill: props.metrics.open_invoices > 0 ? money(props.metrics.open_cents) : 'Nothing open', tone: props.metrics.open_invoices > 0 ? 'yellow' as const : 'sky' as const },
    { label: 'Active seats', value: String(props.metrics.seats), icon: 'seats', href: '/admin/subscriptions', pill: `${props.metrics.users} company users`, tone: 'navy' as const },
]);

const statusLegend = computed(() => [
    { label: 'Trialing', count: props.subscriptions.trialing, color: '#FCCA14' },
    { label: 'Active', count: props.subscriptions.active, color: '#011441' },
    { label: 'Past due', count: props.subscriptions.past_due, color: '#5E6E82' },
    { label: 'Grace', count: props.subscriptions.grace, color: '#93C5FD' },
    { label: 'Suspended', count: props.subscriptions.suspended, color: '#0A1E4D' },
    { label: 'Canceled', count: props.subscriptions.canceled, color: '#CBD5E1' },
]);

const subscriptionTotal = computed(() => statusLegend.value.reduce((sum, item) => sum + item.count, 0));

const donut = computed(() => {
    if (subscriptionTotal.value === 0) {
        return 'conic-gradient(#E8F3FC 0 100%)';
    }

    let cursor = 0;
    const stops = statusLegend.value.filter((item) => item.count > 0).map((item) => {
        const start = cursor;
        cursor += (item.count / subscriptionTotal.value) * 100;

        return `${item.color} ${start}% ${cursor}%`;
    });

    return `conic-gradient(${stops.join(', ')})`;
});

const revenueMax = computed(() => Math.max(1, ...props.revenue.map((row) => row.cents)));
const agingMax = computed(() => Math.max(1, ...props.aging.map((row) => row.cents)));
const signedUp = computed(() => (props.registrations ?? []).reduce((sum, row) => sum + row.total, 0));

function money(cents: number): string {
    const dollars = cents / 100;

    if (dollars >= 1000) {
        return `$${(dollars / 1000).toFixed(1)}k`;
    }

    return `$${dollars.toFixed(2)}`;
}

function when(value: string | null): string {
    if (value === null) {
        return 'n/a';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
}
</script>

<template>
    <Head title="Platform overview" />
    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-3xl font-bold tracking-tight text-brand">Platform</h1>
                <div class="mt-2 h-1 w-10 rounded-full bg-accent" />
                <p class="mt-2 text-sm text-slate-500">Companies, plans, subscriptions, and invoices across every workspace.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link href="/admin/companies" class="inline-flex h-9 items-center gap-2 rounded-full bg-brand px-5 text-xs font-bold text-white"><Icon name="company" class="size-3.5" />Companies</Link>
                <Link href="/admin/plans" class="inline-flex h-9 items-center gap-2 rounded-full bg-brand px-5 text-xs font-bold text-white"><Icon name="plans" class="size-3.5" />Plans</Link>
                <Link href="/admin/subscriptions" class="inline-flex h-9 items-center gap-2 rounded-full bg-accent px-5 text-xs font-bold text-brand"><Icon name="billing" class="size-3.5" />Subscriptions</Link>
            </div>
        </div>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Link
                v-for="card in cards"
                :key="card.label"
                :href="card.href"
                class="flex min-h-40 flex-col justify-between rounded-2xl border border-[#E8F3FC] border-t-[6px] border-t-accent bg-white p-5 shadow-sm"
            >
                <div class="flex items-center justify-between text-sm font-semibold text-brand">
                    <span>{{ card.label }}</span>
                    <Icon :name="card.icon" class="size-5 text-brand" />
                </div>
                <p class="text-3xl font-bold tracking-tight text-brand">{{ card.value }}</p>
                <span
                    class="w-fit rounded-full px-3 py-1 text-xs font-semibold"
                    :class="card.tone === 'yellow' ? 'bg-accent font-bold text-brand' : card.tone === 'navy' ? 'bg-brand text-white' : 'bg-[#E8F3FC] text-brand'"
                >{{ card.pill }}</span>
            </Link>
        </section>

        <section class="grid gap-6 xl:grid-cols-3">
            <article class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="inline-flex items-center gap-2 text-base font-bold text-brand"><Icon name="billing" class="size-4" />Subscriptions by status</h2>
                    <Link href="/admin/subscriptions" class="border-b-2 border-accent text-xs font-bold text-brand">Subscriptions</Link>
                </div>
                <div class="flex flex-wrap items-center gap-6">
                    <div class="relative grid size-36 place-items-center">
                        <div class="size-36 rounded-full" :style="{ background: donut, mask: 'radial-gradient(circle, transparent 52px, #000 53px)', WebkitMask: 'radial-gradient(circle, transparent 52px, #000 53px)' }" />
                        <div class="absolute text-center">
                            <span class="block text-2xl font-black text-brand">{{ subscriptionTotal }}</span>
                            <span class="text-xs font-medium text-slate-500">subscriptions</span>
                        </div>
                    </div>
                    <ul class="space-y-2 text-xs font-semibold text-brand">
                        <li v-for="item in statusLegend" :key="item.label" class="flex items-center gap-2">
                            <i class="size-3 rounded-sm" :style="{ background: item.color }" />
                            {{ item.label }} {{ item.count }}
                        </li>
                    </ul>
                </div>
            </article>

            <article class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="inline-flex items-center gap-2 text-base font-bold text-brand"><Icon name="billing" class="size-4" />Collected, 12 months</h2>
                    <Link href="/admin/subscriptions" class="border-b-2 border-accent text-xs font-bold text-brand">Invoices</Link>
                </div>
                <div class="relative mt-6 flex h-32 items-end justify-between gap-1.5">
                    <div class="absolute inset-x-0 top-4 border-t-2 border-dashed border-[#E8F3FC]" />
                    <i
                        v-for="(row, index) in revenue"
                        :key="row.month"
                        class="relative z-10 w-3.5 rounded-t-sm"
                        :class="index === revenue.length - 1 ? 'bg-accent' : 'bg-brand'"
                        :style="{ height: `${Math.max(row.cents > 0 ? 8 : 0, Math.round((row.cents / revenueMax) * 112))}px` }"
                        :title="`${row.month} ${money(row.cents)}`"
                    />
                </div>
                <p class="mt-4 text-xs leading-5 text-slate-500">Paid subscription invoices. The current month is yellow.</p>
            </article>

            <article class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="inline-flex items-center gap-2 text-base font-bold text-brand"><Icon name="attention" class="size-4" />Invoice aging</h2>
                    <Link href="/admin/subscriptions" class="border-b-2 border-accent text-xs font-bold text-brand">Open</Link>
                </div>
                <ul class="space-y-4">
                    <li v-for="(row, index) in aging" :key="row.label">
                        <div class="mb-1.5 flex justify-between text-xs font-semibold text-brand">
                            <span>{{ row.label }}</span>
                            <span>{{ money(row.cents) }}</span>
                        </div>
                        <div class="h-2.5 overflow-hidden rounded-full bg-[#E8F3FC]">
                            <div class="h-full rounded-full" :class="index > 1 ? 'bg-accent' : 'bg-brand'" :style="{ width: `${Math.round((row.cents / agingMax) * 100)}%` }" />
                        </div>
                    </li>
                </ul>
            </article>
        </section>

        <section class="grid gap-6 xl:grid-cols-3">
            <article class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="inline-flex items-center gap-2 text-base font-bold text-brand"><Icon name="attention" class="size-4" />Needs attention</h2>
                    <span class="grid size-6 place-items-center rounded-full bg-brand text-xs font-bold text-white">{{ attention.length }}</span>
                </div>
                <p v-if="attention.length === 0" class="text-sm text-slate-500">Nothing needs attention.</p>
                <ul v-else class="space-y-4">
                    <li v-for="item in attention" :key="item.title">
                        <Link :href="item.href" class="flex gap-3">
                            <Icon name="attention" class="mt-0.5 size-4 text-accent" />
                            <span>
                                <span class="block text-xs font-bold text-brand">{{ item.title }}</span>
                                <span class="mt-1 block text-[11px] leading-4 text-slate-500">{{ item.detail }}</span>
                            </span>
                        </Link>
                    </li>
                </ul>
            </article>

            <article class="min-w-0 rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm xl:col-span-2">
                <Deferred data="registrations">
                    <template #fallback>
                        <Skeleton />
                    </template>
                    <div class="mb-4 flex flex-col gap-3 border-b border-[#E8F3FC] pb-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h2 class="inline-flex items-center gap-2 text-base font-bold text-brand"><Icon name="company" class="size-4" />New companies</h2>
                            <p class="mt-1 text-sm text-slate-500">Daily signups across the last 30 days. The latest signup is marked in yellow.</p>
                        </div>
                        <p class="text-3xl font-bold tracking-tight text-brand">{{ signedUp }}</p>
                    </div>
                    <RegistrationsChart :rows="registrations ?? []" />
                </Deferred>
            </article>
        </section>

        <section class="grid gap-6 xl:grid-cols-3">
            <article class="min-w-0 rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm xl:col-span-3">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="inline-flex items-center gap-2 text-base font-bold text-brand"><Icon name="activity" class="size-4" />Recent activity</h2>
                    <Link href="/admin/audit" class="text-xs font-bold text-brand underline">Audit</Link>
                </div>
                <Deferred data="activity">
                    <template #fallback>
                        <Skeleton />
                    </template>
                    <p v-if="(activity ?? []).length === 0" class="text-sm text-slate-500">No activity yet.</p>
                    <ul v-else class="grid gap-3.5 md:grid-cols-2">
                        <li v-for="(entry, index) in activity ?? []" :key="index" class="flex gap-3">
                            <Icon name="activity" class="mt-0.5 size-4 text-brand" />
                            <span>
                                <span class="block break-words text-xs font-bold text-brand">{{ entry.description }}</span>
                                <span class="mt-0.5 block text-[11px] text-slate-400">{{ entry.event }} · {{ when(entry.created_at) }}</span>
                            </span>
                        </li>
                    </ul>
                </Deferred>
            </article>
        </section>
    </div>
</template>
