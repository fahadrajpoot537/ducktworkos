<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Icon from '@/Components/ui/Icon.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const companyName = computed(() => page.props.auth?.user?.company_name ?? '');

const props = defineProps<{
    counts: {
        customers: number | null;
        locations: number | null;
        equipment: number | null;
        flagged: number | null;
        warranty_expiring?: number | null;
        users: number | null;
        technicians: number | null;
        invitations: number | null;
    };
    actions: { customer: boolean; technician: boolean; invite: boolean };
    subscription: {
        status: string;
        plan: string | null;
        currency: string;
        interval: string;
        total_cents: number;
        amount: string;
        trial_ends_at: string | null;
        trial_ends_on: string;
        period_end: string | null;
        renews_on: string;
        seats: { active: number; billable: number; total_cents: number; cap: number | null };
    } | null;
    team: Array<{ role: string; count: number }> | null;
    activity: Array<{ description: string; created_at: string | null }> | null;
    flags: Array<{ title: string; detail: string; href: string }> | null;
    attention: Array<{ title: string; detail: string; href: string }>;
    operations: {
        schedule: {
            href: string;
            unassigned: number;
            rows: Array<{ initials: string; name: string; href: string | null; jobs: string; events: Array<{ title: string; when: string; tone: string; href: string | null }> }>;
        };
        statuses: { total: number; href: string; items: Array<{ label: string; count: number; color: string; href: string }> };
        visits: { href: string; months: number[] };
        warranties: {
            href: string;
            aging: Array<{ label: string; count: number; href: string; yellow: boolean }>;
            windows: Array<{ label: string; count: number; href: string }>;
            visits: number;
            equipment: number;
        };
        failures: Array<{ title: string; failures: number; href: string }>;
    } | null;
    over_budget?: { count: number; rows: Array<{ ulid: string; number: string; title: string }> } | null;
}>();

const metrics = computed(() => {
    const cards = [];

    if (props.counts.customers !== null) {
        cards.push({ label: 'Customers', value: props.counts.customers, href: '/app/customers', icon: 'customers', pill: props.counts.customers === 0 ? 'None yet' : 'Open customers', tone: 'sky' as const });
    }

    if (props.counts.locations !== null) {
        const average = props.counts.customers !== null && props.counts.customers > 0
            ? `${Math.round(props.counts.locations / props.counts.customers)} per customer avg`
            : 'Service locations';
        cards.push({ label: 'Locations', value: props.counts.locations, href: props.counts.customers !== null ? '/app/customers' : null, icon: 'locations', pill: average, tone: 'sky' as const });
    }

    if (props.counts.equipment !== null) {
        const flagged = props.counts.flagged ?? 0;
        cards.push({
            label: 'Equipment',
            value: props.counts.equipment,
            href: flagged > 0 ? '/app/equipment?status=needs_service' : '/app/equipment',
            icon: 'equipment',
            pill: (props.counts.warranty_expiring ?? 0) > 0
                ? `${props.counts.warranty_expiring} warranties expiring`
                : (flagged > 0 ? `${flagged} flagged` : 'No flags'),
            tone: flagged > 0 ? 'yellow' as const : 'sky' as const,
        });
    }

    if (props.counts.users !== null) {
        const open = props.counts.invitations ?? 0;
        cards.push({
            label: 'Users',
            value: props.counts.users,
            href: '/app/users',
            icon: 'users',
            pill: open > 0 ? `${open} invite open` : 'No open invites',
            tone: 'sky' as const,
        });
    }

    if (props.counts.technicians !== null) {
        cards.push({ label: 'Technicians', value: props.counts.technicians, href: '/app/technicians', icon: 'technicians', pill: 'Active technicians', tone: 'sky' as const });
    }

    if (props.subscription) {
        cards.push({
            label: 'Active seats',
            value: props.subscription.seats.active,
            href: '/app/settings/billing',
            icon: 'seats',
            pill: props.subscription.seats.cap === null ? 'No cap' : `${props.subscription.seats.active} / ${props.subscription.seats.cap}`,
            tone: props.subscription.seats.cap === null ? 'navy' as const : 'sky' as const,
        });
    }

    return cards;
});

const seatWidth = computed(() => {
    const seats = props.subscription?.seats;

    if (!seats || seats.cap === null || seats.cap === 0) {
        return seats && seats.active > 0 ? 100 : 0;
    }

    return Math.min(100, Math.round((seats.active / seats.cap) * 100));
});

const teamMax = computed(() => Math.max(1, ...(props.team ?? []).map((row) => row.count)));

function roleIcon(role: string): string {
    if (role === 'Technician') {
        return 'technicians';
    }

    if (role === 'Accountant') {
        return 'billing';
    }

    if (role === 'Admin') {
        return 'roles';
    }

    return 'users';
}

function when(value: string | null): string {
    if (value === null) {
        return 'n/a';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
}

const visitMax = computed(() => Math.max(1, ...(props.operations?.visits.months ?? [0])));

const agingMax = computed(() => Math.max(1, ...(props.operations?.warranties.aging.map((row) => row.count) ?? [0])));

const visitShare = computed(() => {
    const equipment = props.operations?.warranties.equipment ?? 0;
    const visits = props.operations?.warranties.visits ?? 0;

    if (equipment === 0) {
        return 0;
    }

    return Math.min(100, Math.round((visits / equipment) * 100));
});

const donut = computed(() => {
    const items = props.operations?.statuses.items ?? [];
    const total = items.reduce((sum, item) => sum + item.count, 0);

    if (total === 0) {
        return 'conic-gradient(#E2EAF4 0 100%)';
    }

    let cursor = 0;
    const stops = items.map((item) => {
        const start = cursor;
        cursor += (item.count / total) * 100;

        return `${item.color} ${start}% ${cursor}%`;
    });

    return `conic-gradient(${stops.join(',')})`;
});
</script>

<template>
    <Head title="Dashboard" />
    <div class="flex min-w-0 flex-col gap-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-3xl font-bold tracking-tight text-brand">Workspace</h1>
                <div class="mt-2 h-1 w-10 rounded-full bg-accent" />
                <p class="mt-2 text-sm text-slate-500">{{ companyName ? `A snapshot of ${companyName}.` : 'A snapshot of this company.' }}</p>
            </div>
            <div v-if="actions.customer || actions.technician || actions.invite" class="flex flex-wrap gap-2">
                <Link v-if="actions.customer" href="/app/customers/create" class="inline-flex h-9 items-center gap-2 rounded-full bg-brand px-5 text-xs font-bold text-white"><Icon name="customers" class="size-3.5" />New customer</Link>
                <Link v-if="actions.technician" href="/app/technicians" class="inline-flex h-9 items-center gap-2 rounded-full bg-brand px-5 text-xs font-bold text-white"><Icon name="technicians" class="size-3.5" />Add technician</Link>
                <Link v-if="actions.invite" href="/app/users" class="inline-flex h-9 items-center gap-2 rounded-full bg-accent px-5 text-xs font-bold text-brand"><Icon name="invite" class="size-3.5" />Send invitation</Link>
            </div>
        </div>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
            <component
                :is="card.href ? Link : 'div'"
                v-for="card in metrics"
                :key="card.label"
                :href="card.href ?? undefined"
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
            </component>
        </section>

        <section v-if="over_budget && over_budget.count > 0" class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
            <h2 class="text-lg font-bold text-brand">Over budget</h2>
            <p class="mt-1 text-sm text-slate-500">{{ over_budget.count }} {{ over_budget.count === 1 ? 'project is' : 'projects are' }} past the allowed threshold.</p>
            <ul class="mt-3 space-y-2">
                <li v-for="row in over_budget.rows" :key="row.ulid">
                    <Link class="font-semibold text-brand" :href="`/app/projects/${row.ulid}`">{{ row.number }}</Link>
                    <span class="text-sm text-slate-500"> {{ row.title }}</span>
                </li>
            </ul>
        </section>

        <section v-if="operations" class="grid min-w-0 gap-6 xl:grid-cols-[minmax(0,2fr)_18rem]">
            <article class="min-w-0 rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 class="text-xl font-bold tracking-tight text-brand">Today's Schedule</h2>
                        <p class="mt-1 text-xs text-slate-500">Service visits recorded today, grouped by technician.</p>
                    </div>
                    <Link :href="operations.schedule.href" class="inline-flex h-9 w-fit items-center rounded-full bg-brand px-4 text-xs font-bold text-white">Open Calendar</Link>
                </div>
                <div class="mt-4 flex flex-wrap gap-3 text-[11px] font-semibold text-brand">
                    <span class="inline-flex items-center gap-1.5"><i class="size-2.5 rounded-full bg-brand" />Visit</span>
                    <span class="inline-flex items-center gap-1.5"><i class="size-2.5 rounded-full bg-accent" />Failure</span>
                    <span class="inline-flex items-center gap-1.5"><i class="size-2.5 rounded-full border-2 border-brand" />Maintenance</span>
                </div>
                <p v-if="operations.schedule.rows.length === 0" class="mt-4 text-sm text-slate-500">No technicians or visits for today.</p>
                <div v-else class="mt-4 space-y-3">
                    <div v-for="tech in operations.schedule.rows" :key="tech.name" class="grid grid-cols-1 items-start gap-3 border-t border-[#E8F3FC] pt-3 first:border-t-0 first:pt-0 sm:grid-cols-[9rem_1fr] sm:items-center">
                        <component :is="tech.href ? Link : 'div'" :href="tech.href ?? undefined" class="flex items-center gap-2">
                            <span class="grid size-10 place-items-center rounded-full bg-[#E8F3FC] text-xs font-bold text-brand">{{ tech.initials }}</span>
                            <span>
                                <span class="block text-xs font-bold text-brand">{{ tech.name }}</span>
                                <span class="block text-[11px] text-slate-500">{{ tech.jobs }}</span>
                            </span>
                        </component>
                        <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                            <p v-if="tech.events.length === 0" class="text-[11px] text-slate-500">No visits today.</p>
                            <component
                                :is="event.href ? Link : 'div'"
                                v-for="event in tech.events"
                                :key="event.title + event.when"
                                :href="event.href ?? undefined"
                                class="w-full rounded-xl px-3 py-2 text-[11px] sm:w-auto sm:min-w-40"
                                :class="event.tone === 'progress' ? 'bg-accent font-semibold text-brand' : 'bg-brand text-[#E8F3FC]'"
                            >
                                <span class="block text-xs font-bold">{{ event.title }}</span>
                                <span>{{ event.when }}</span>
                            </component>
                        </div>
                    </div>
                </div>
                <div class="mt-4 flex flex-col gap-3 rounded-2xl bg-[#E8F3FC] px-4 py-3 text-xs text-slate-700 sm:flex-row sm:items-center">
                    <span class="font-bold text-brand">Unassigned</span>
                    <span>{{ operations.schedule.unassigned === 0 ? 'Every visit today is tied to a technician.' : `${operations.schedule.unassigned} visits are not tied to a technician.` }}</span>
                    <Link :href="operations.schedule.href" class="sm:ml-auto inline-flex h-8 items-center rounded-xl bg-white px-3 text-xs font-bold text-brand">View All</Link>
                </div>
            </article>
            <article class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-base font-bold text-brand">Needs attention</h2>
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
        </section>

        <section v-if="operations" class="grid min-w-0 gap-6 xl:grid-cols-3">
            <article class="min-w-0 rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="text-base font-bold text-brand">Equipment by status</h2>
                    <Link :href="operations.statuses.href" class="border-b-2 border-accent text-xs font-bold text-brand">View equipment</Link>
                </div>
                <div class="flex flex-wrap items-center gap-6">
                    <div class="relative grid size-36 place-items-center">
                        <div class="size-36 rounded-full" :style="{ background: donut, mask: 'radial-gradient(circle, transparent 52px, #000 53px)', WebkitMask: 'radial-gradient(circle, transparent 52px, #000 53px)' }" />
                        <div class="absolute text-center">
                            <span class="block text-2xl font-black text-brand">{{ operations.statuses.total }}</span>
                            <span class="text-xs font-medium text-slate-500">units</span>
                        </div>
                    </div>
                    <ul class="space-y-3 text-xs font-semibold text-brand">
                        <li v-for="item in operations.statuses.items" :key="item.label">
                            <Link :href="item.href" class="flex items-center gap-2">
                                <i class="size-3 rounded-sm" :style="{ background: item.color }" />
                                {{ item.label }} {{ item.count }}
                            </Link>
                        </li>
                    </ul>
                </div>
            </article>
            <article class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="text-base font-bold text-brand">Service visits, 12 months</h2>
                    <Link :href="operations.visits.href" class="border-b-2 border-accent text-xs font-bold text-brand">{{ operations.visits.href === '/app/work-orders' ? 'Work orders' : 'Equipment' }}</Link>
                </div>
                <div class="relative mt-6 flex h-32 items-end gap-1">
                    <div class="absolute inset-x-0 top-4 border-t-2 border-dashed border-[#E8F3FC]" />
                    <i v-for="(count, index) in operations.visits.months" :key="index" class="relative z-10 min-w-0 flex-1 rounded-t-sm" :class="index === operations.visits.months.length - 1 ? 'bg-accent' : 'bg-brand'" :style="{ height: `${Math.max(4, Math.round((count / visitMax) * 112))}px` }" />
                </div>
                <p class="mt-4 text-xs leading-5 text-slate-500">Each bar is one month of recorded visits. This month is yellow.</p>
            </article>
            <article class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="text-base font-bold text-brand">Warranty aging</h2>
                    <Link :href="operations.warranties.href" class="border-b-2 border-accent text-xs font-bold text-brand">Equipment</Link>
                </div>
                <ul class="space-y-4">
                    <li v-for="row in operations.warranties.aging" :key="row.label">
                        <Link :href="row.href" class="mb-1.5 flex justify-between text-xs font-semibold text-brand">
                            <span>{{ row.label }}</span>
                            <span>{{ row.count }}</span>
                        </Link>
                        <div class="h-2.5 overflow-hidden rounded-full bg-[#E8F3FC]">
                            <div class="h-full rounded-full" :class="row.yellow ? 'bg-accent' : 'bg-brand'" :style="{ width: `${Math.round((row.count / agingMax) * 100)}%` }" />
                        </div>
                    </li>
                </ul>
            </article>
        </section>

        <section v-if="operations" class="grid min-w-0 gap-6 xl:grid-cols-3">
            <article class="min-w-0 rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between gap-3 border-b border-[#E8F3FC] pb-3">
                    <h2 class="text-base font-bold text-brand">Repeat failures</h2>
                    <Link href="/app/equipment" class="shrink-0 border-b-2 border-accent text-xs font-bold text-brand">Equipment</Link>
                </div>
                <p v-if="operations.failures.length === 0" class="text-sm text-slate-500">No failed visits recorded.</p>
                <ul v-else class="space-y-3">
                    <li v-for="row in operations.failures" :key="row.href" class="border-t border-[#E8F3FC] pt-3 first:border-t-0 first:pt-0">
                        <Link :href="row.href" class="flex items-center justify-between gap-3">
                            <span class="text-xs font-bold text-brand">{{ row.title }}</span>
                            <span class="rounded-full bg-brand px-2.5 py-0.5 text-[10px] font-bold text-white">{{ row.failures }}</span>
                        </Link>
                    </li>
                </ul>
            </article>
            <article class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="text-base font-bold text-brand">Warranty window</h2>
                    <Link :href="operations.warranties.href" class="border-b-2 border-accent text-xs font-bold text-brand">Equipment</Link>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <Link v-for="(band, index) in operations.warranties.windows" :key="band.label" :href="band.href" class="rounded-xl p-3" :class="index === 0 ? 'bg-brand text-[#E8F3FC]' : index === 1 ? 'bg-accent text-brand' : 'bg-[#E8F3FC] text-slate-500'">
                        <span class="text-[9px] font-bold tracking-wide">{{ band.label }}</span>
                        <span class="mt-2 block text-2xl font-extrabold" :class="index === 0 ? 'text-white' : 'text-brand'">{{ band.count }}</span>
                        <span class="text-[11px]" :class="index === 1 ? 'font-bold' : ''">units</span>
                    </Link>
                </div>
                <div class="mt-6">
                    <div class="mb-1 flex justify-between text-xs font-bold text-brand"><span>Visits this month</span><span>{{ operations.warranties.visits }} / {{ operations.warranties.equipment }}</span></div>
                    <div class="h-2.5 overflow-hidden rounded-full bg-[#E8F3FC]"><div class="h-full rounded-full bg-brand" :style="{ width: `${visitShare}%` }" /></div>
                </div>
            </article>
            <article v-if="activity || flags" class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="text-base font-bold text-brand">Activity and flags</h2>
                    <Link href="/app/equipment?status=needs_service" class="text-xs font-bold text-brand underline">Equipment</Link>
                </div>
                <ul v-if="activity" class="space-y-3">
                    <li v-if="activity.length === 0" class="text-sm text-slate-500">No activity yet.</li>
                    <li v-for="(entry, index) in activity" :key="index" class="flex gap-3">
                        <Icon name="activity" class="mt-0.5 size-4 text-brand" />
                        <span>
                            <span class="block text-xs font-bold text-brand">{{ entry.description }}</span>
                            <span class="text-[11px] text-slate-400">{{ when(entry.created_at) }}</span>
                        </span>
                    </li>
                </ul>
                <ul v-if="flags" class="mt-4 space-y-3 border-t border-[#E8F3FC] pt-4">
                    <li v-if="flags.length === 0" class="text-sm text-slate-500">No equipment needs attention.</li>
                    <li v-for="flag in flags" :key="flag.href">
                        <Link :href="flag.href" class="flex gap-3">
                            <Icon name="flag" class="mt-0.5 size-4 text-brand" />
                            <span>
                                <span class="block text-xs font-bold text-brand">{{ flag.title }}</span>
                                <span class="text-[11px] text-slate-500">{{ flag.detail }}</span>
                            </span>
                        </Link>
                    </li>
                </ul>
            </article>
        </section>

        <section class="grid gap-6 xl:grid-cols-3">
            <Link v-if="subscription" href="/app/settings/billing" class="relative block min-h-72 rounded-2xl bg-brand p-6 text-white">
                <div class="flex items-center justify-between border-b border-white/15 pb-3">
                    <h2 class="inline-flex items-center gap-2 text-base font-bold"><Icon name="billing" class="size-4 text-accent" />Subscription</h2>
                    <span class="rounded-full bg-accent px-2.5 py-0.5 text-[11px] font-black text-brand">{{ subscription.status }}</span>
                </div>
                <p class="mt-4 text-xs font-medium text-[#E8F3FC]">{{ subscription.plan ?? 'Plan' }} · {{ subscription.status }} · {{ subscription.interval }}</p>
                <p class="mt-1 text-2xl font-extrabold">{{ subscription.amount }} this period</p>
                <p v-if="subscription.status === 'trialing'" class="mt-2 text-[11px] leading-5 text-slate-400">Trial ends {{ subscription.trial_ends_on }}</p>
                <p v-else class="mt-2 text-[11px] leading-5 text-slate-400">Renews {{ subscription.renews_on }}</p>
                <div class="absolute inset-x-6 bottom-6">
                    <div class="mb-1.5 flex justify-between text-xs font-semibold text-[#E8F3FC]">
                        <span>{{ subscription.seats.active }} active seats</span>
                        <span>{{ subscription.seats.cap === null ? 'No cap' : `${subscription.seats.active} / ${subscription.seats.cap}` }}</span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-slate-700">
                        <div class="h-full rounded-full bg-accent" :style="{ width: `${seatWidth}%` }" />
                    </div>
                </div>
            </Link>

            <article v-if="activity && !operations" class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="inline-flex items-center gap-2 text-base font-bold text-brand"><Icon name="activity" class="size-4" />Recent activity</h2>
                </div>
                <p v-if="activity.length === 0" class="text-sm text-slate-500">No activity yet.</p>
                <ul v-else class="space-y-3.5">
                    <li v-for="(entry, index) in activity" :key="index" class="flex gap-3">
                        <Icon name="activity" class="mt-0.5 size-4 text-brand" />
                        <span>
                            <span class="block text-xs font-bold text-brand">{{ entry.description }}</span>
                            <span class="mt-0.5 block text-[11px] text-slate-400">{{ when(entry.created_at) }}</span>
                        </span>
                    </li>
                </ul>
            </article>

            <article v-if="flags && !operations" class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="inline-flex items-center gap-2 text-base font-bold text-brand"><Icon name="flag" class="size-4" />Equipment flags</h2>
                    <Link href="/app/equipment?status=needs_service" class="text-xs font-bold text-brand underline">Equipment</Link>
                </div>
                <p v-if="flags.length === 0" class="text-sm text-slate-500">No equipment needs attention.</p>
                <ul v-else class="space-y-3.5">
                    <li v-for="flag in flags" :key="flag.href">
                        <Link :href="flag.href" class="flex gap-3">
                            <Icon name="flag" class="mt-0.5 size-4 text-brand" />
                            <span>
                                <span class="block text-xs font-bold text-brand">{{ flag.title }}</span>
                                <span class="mt-0.5 block text-[11px] text-slate-500">{{ flag.detail }}</span>
                            </span>
                        </Link>
                    </li>
                </ul>
            </article>

            <article v-if="team" class="flex h-full min-h-72 flex-col rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm" :class="operations ? 'xl:col-span-2' : 'xl:col-span-3'">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="inline-flex items-center gap-2 text-base font-bold text-brand"><Icon name="users" class="size-4" />Team by role</h2>
                    <Link href="/app/users" class="border-b-2 border-accent text-xs font-bold text-brand">Users</Link>
                </div>
                <div class="grid flex-1 content-center gap-4" :class="operations ? 'sm:grid-cols-2' : 'md:grid-cols-2 xl:grid-cols-4'">
                    <div v-for="row in team" :key="row.role">
                        <div class="mb-1 flex justify-between text-xs font-semibold text-brand">
                            <span class="inline-flex items-center gap-1.5"><Icon :name="roleIcon(row.role)" class="size-3.5" />{{ row.role }}</span>
                            <span>{{ row.count }}</span>
                        </div>
                        <div class="h-2 overflow-hidden rounded-full bg-[#E8F3FC]">
                            <div class="h-full rounded-full" :class="row.role === 'Technician' ? 'bg-accent' : 'bg-brand'" :style="{ width: `${Math.round((row.count / teamMax) * 100)}%` }" />
                        </div>
                    </div>
                </div>
                <p class="mt-auto pt-4 text-[11px] text-slate-400">Only technicians count as billable seats.</p>
            </article>
        </section>
    </div>
</template>
