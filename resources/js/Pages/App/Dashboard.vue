<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Icon from '@/Components/ui/Icon.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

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
        trial_ends_at: string | null;
        period_end: string | null;
        seats: { active: number; billable: number; total_cents: number; cap: number | null };
    } | null;
    team: Array<{ role: string; count: number }> | null;
    activity: Array<{ description: string; created_at: string | null }> | null;
    flags: Array<{ title: string; detail: string }> | null;
    attention: Array<{ title: string; detail: string; href: string }>;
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
        cards.push({ label: 'Locations', value: props.counts.locations, href: null, icon: 'locations', pill: average, tone: 'sky' as const });
    }

    if (props.counts.equipment !== null) {
        const flagged = props.counts.flagged ?? 0;
        cards.push({
            label: 'Equipment',
            value: props.counts.equipment,
            href: '/app/equipment',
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

const showSample = computed(() => props.actions.customer || props.subscription !== null);

const sampleSchedule = [
    { initials: 'T1', name: 'Technician 1', jobs: '2 jobs', events: [{ title: 'Semi-annual RTU PM', when: '7 – 9 AM · Completed', tone: 'done' }, { title: 'No-cool repair', when: '9 – 11 AM · In Progress', tone: 'progress' }] },
    { initials: 'T2', name: 'Technician 2', jobs: '2 jobs', events: [{ title: 'Filter swap', when: '7 – 9 AM · Completed', tone: 'done' }, { title: 'Coil check', when: '9 – 11 AM · In Progress', tone: 'progress' }] },
    { initials: 'T3', name: 'Technician 3', jobs: '2 jobs', events: [{ title: 'Refrigerant log', when: '7 – 9 AM · Completed', tone: 'done' }, { title: 'Replacement quote', when: '9 – 11 AM · Pending', tone: 'pending' }] },
    { initials: 'T4', name: 'Technician 4', jobs: '1 job', events: [{ title: 'Duct inspection', when: '9 – 11 AM · Assigned', tone: 'assigned' }] },
];

const sampleAttention = [
    { title: 'Trial ends 2026-12-10', detail: 'Request a plan to continue.' },
    { title: 'Rooftop replacement 12% over budget', detail: 'Over the 10% alert threshold.' },
    { title: '2 QuickBooks conflicts', detail: 'Keep, Keep or Merge.' },
    { title: 'PM visit blocked', detail: 'Customer signature missing.' },
    { title: '3 renewals due in 30 days', detail: 'Send reminders.' },
    { title: '1 open invitation', detail: 'Waiting to be accepted.' },
];

const sampleJobLegend = [
    { label: 'Pending', count: 9, color: '#E2EAF4' },
    { label: 'Assigned', count: 14, color: '#5E6E82' },
    { label: 'In progress', count: 7, color: '#FCCA14' },
    { label: 'Completed', count: 31, color: '#011441' },
];

const sampleRevenue = [55, 67, 62, 79, 74, 89, 84, 96, 94, 103, 98, 118];

const sampleAging = [
    { label: 'Current', amount: '$22.4k', width: 95, yellow: false },
    { label: '1 to 30 days', amount: '$9.9k', width: 42, yellow: false },
    { label: '31 to 60 days', amount: '$6.2k', width: 26, yellow: true },
    { label: '60+ days', amount: '$3.6k', width: 15, yellow: true },
];

const sampleLosses = [
    { project: 'Rooftop replacement', estimated: '$18,000', actual: '$20,160', margin: '-12%', yellow: false },
    { project: 'Chiller repair', estimated: '$7,400', actual: '$8,000', margin: '-8%', yellow: false },
    { project: 'Ductwork retrofit', estimated: '$12,500', actual: '$12,900', margin: '-3%', yellow: true },
];

const sampleActivity = [
    { title: 'Technician added', when: '2 min ago' },
    { title: 'Invitation sent · accountant', when: '1 hour ago' },
    { title: 'Roles updated · Accountant', when: 'Yesterday' },
    { title: 'Branding saved', when: 'Yesterday' },
    { title: 'Customer created', when: '2 days ago' },
];

const sampleFlags = [
    { title: 'RTU at Location A', detail: 'Replacement suggested. 3 repeat failures.' },
    { title: 'Split system at Location B', detail: 'Warranty expires in 45 days.' },
    { title: 'Chiller at Location C', detail: 'Age over limit. Replacement suggested.' },
    { title: '2 technicians offline', detail: '7 changes waiting to sync.' },
];
</script>

<template>
    <Head title="Dashboard" />
    <div class="flex min-w-0 flex-col gap-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-3xl font-bold tracking-tight text-brand">Workspace</h1>
                <div class="mt-2 h-1 w-10 rounded-full bg-accent" />
                <p class="mt-2 text-sm text-slate-500">A snapshot of this company.</p>
            </div>
            <div v-if="showSample || actions.customer || actions.technician || actions.invite" class="flex flex-wrap gap-2">
                <span v-if="showSample" class="inline-flex h-9 items-center rounded-full bg-accent px-5 text-xs font-bold text-brand">Sample data</span>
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

        <section v-if="showSample" class="grid min-w-0 gap-6 xl:grid-cols-[minmax(0,2fr)_18rem]">
            <article class="min-w-0 rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 class="text-xl font-bold tracking-tight text-brand">Today's Schedule</h2>
                        <p class="mt-1 text-xs text-slate-500">Track your team's tasks and keep projects on schedule.</p>
                    </div>
                    <span class="inline-flex h-9 w-fit items-center rounded-full bg-brand px-4 text-xs font-bold text-white">Open Calendar</span>
                </div>
                <div class="mt-4 flex flex-wrap gap-3 text-[11px] font-semibold text-brand">
                    <span class="inline-flex items-center gap-1.5"><i class="size-2.5 rounded-full bg-brand" />Assigned</span>
                    <span class="inline-flex items-center gap-1.5"><i class="size-2.5 rounded-full bg-accent" />In Progress</span>
                    <span class="inline-flex items-center gap-1.5"><i class="size-2.5 rounded-full border-2 border-brand" />Completed</span>
                    <span class="inline-flex items-center gap-1.5"><i class="size-2.5 rounded-full bg-[#5E6E82]" />Pending</span>
                </div>
                <div class="mt-4">
                    <div class="space-y-3">
                        <div v-for="tech in sampleSchedule" :key="tech.initials" class="grid grid-cols-1 items-start gap-3 border-t border-[#E8F3FC] pt-3 first:border-t-0 first:pt-0 sm:grid-cols-[9rem_1fr] sm:items-center">
                            <div class="flex items-center gap-2">
                                <span class="grid size-10 place-items-center rounded-full bg-[#E8F3FC] text-xs font-bold text-brand">{{ tech.initials }}</span>
                                <span>
                                    <span class="block text-xs font-bold text-brand">{{ tech.name }}</span>
                                    <span class="block text-[11px] text-slate-500">{{ tech.jobs }}</span>
                                </span>
                            </div>
                            <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                                <div
                                    v-for="event in tech.events"
                                    :key="event.title"
                                    class="w-full rounded-xl px-3 py-2 text-[11px] sm:w-auto sm:min-w-40"
                                    :class="event.tone === 'progress' ? 'bg-accent font-semibold text-brand' : event.tone === 'pending' ? 'border border-dashed border-brand text-slate-600' : event.tone === 'assigned' ? 'bg-brand text-[#E8F3FC]' : 'border-l-4 border-brand bg-[#E8F3FC] text-brand'"
                                >
                                    <span class="block text-xs font-bold">{{ event.title }}</span>
                                    <span>{{ event.when }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="mt-4 flex flex-col gap-3 rounded-2xl bg-[#E8F3FC] px-4 py-3 text-xs text-slate-700 sm:flex-row sm:items-center">
                    <span class="font-bold text-brand">Unassigned</span>
                    <span>3 jobs waiting. Drag a job onto a technician to assign.</span>
                    <span class="sm:ml-auto inline-flex h-8 items-center rounded-xl bg-white px-3 text-xs font-bold text-brand">View All</span>
                </div>
            </article>
            <article class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-base font-bold text-brand">Needs attention</h2>
                    <span class="grid size-6 place-items-center rounded-full bg-brand text-xs font-bold text-white">{{ sampleAttention.length }}</span>
                </div>
                <ul class="space-y-4">
                    <li v-for="item in sampleAttention" :key="item.title" class="flex gap-3">
                        <Icon name="attention" class="mt-0.5 size-4 text-accent" />
                        <span>
                            <span class="block text-xs font-bold text-brand">{{ item.title }}</span>
                            <span class="mt-1 block text-[11px] leading-4 text-slate-500">{{ item.detail }}</span>
                        </span>
                    </li>
                </ul>
            </article>
        </section>

        <section v-if="showSample" class="grid min-w-0 gap-6 xl:grid-cols-3">
            <article class="min-w-0 rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="text-base font-bold text-brand">Jobs by status</h2>
                    <span class="border-b-2 border-accent text-xs font-bold text-brand">View jobs</span>
                </div>
                <div class="flex flex-wrap items-center gap-6">
                    <div class="relative grid size-36 place-items-center">
                        <div class="size-36 rounded-full" style="background: conic-gradient(#011441 0 50.8%, #FCCA14 0 62.3%, #5E6E82 0 85.3%, #E2EAF4 0 100%); mask: radial-gradient(circle, transparent 52px, #000 53px); -webkit-mask: radial-gradient(circle, transparent 52px, #000 53px);" />
                        <div class="absolute text-center">
                            <span class="block text-2xl font-black text-brand">61</span>
                            <span class="text-xs font-medium text-slate-500">jobs</span>
                        </div>
                    </div>
                    <ul class="space-y-3 text-xs font-semibold text-brand">
                        <li v-for="item in sampleJobLegend" :key="item.label" class="flex items-center gap-2">
                            <i class="size-3 rounded-sm" :style="{ background: item.color }" />
                            {{ item.label }} {{ item.count }}
                        </li>
                    </ul>
                </div>
            </article>
            <article class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="text-base font-bold text-brand">Revenue, 12 months</h2>
                    <span class="border-b-2 border-accent text-xs font-bold text-brand">Reports</span>
                </div>
                <div class="relative mt-6 flex h-32 items-end gap-1">
                    <div class="absolute inset-x-0 top-4 border-t-2 border-dashed border-[#E8F3FC]" />
                    <i v-for="(height, index) in sampleRevenue" :key="index" class="relative z-10 min-w-0 flex-1 rounded-t-sm" :class="index === sampleRevenue.length - 1 ? 'bg-accent' : 'bg-brand'" :style="{ height: `${height}px` }" />
                </div>
                <p class="mt-4 text-xs leading-5 text-slate-500">Dashed line is the monthly target. Current month in yellow.</p>
            </article>
            <article class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="text-base font-bold text-brand">A/R aging</h2>
                    <span class="border-b-2 border-accent text-xs font-bold text-brand">Invoices</span>
                </div>
                <ul class="space-y-4">
                    <li v-for="row in sampleAging" :key="row.label">
                        <div class="mb-1.5 flex justify-between text-xs font-semibold text-brand">
                            <span>{{ row.label }}</span>
                            <span>{{ row.amount }}</span>
                        </div>
                        <div class="h-2.5 overflow-hidden rounded-full bg-[#E8F3FC]">
                            <div class="h-full rounded-full" :class="row.yellow ? 'bg-accent' : 'bg-brand'" :style="{ width: `${row.width}%` }" />
                        </div>
                    </li>
                </ul>
            </article>
        </section>

        <section v-if="showSample" class="grid min-w-0 gap-6 xl:grid-cols-3">
            <article class="min-w-0 rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between gap-3 border-b border-[#E8F3FC] pb-3">
                    <h2 class="text-base font-bold text-brand">Jobs losing money</h2>
                    <span class="shrink-0 border-b-2 border-accent text-xs font-bold text-brand">Job costing</span>
                </div>
                <table class="w-full table-fixed text-xs">
                    <thead>
                        <tr class="text-[11px] font-bold tracking-wide text-slate-400 uppercase">
                            <th class="pb-2 text-left">Project</th>
                            <th class="pb-2 text-right">Estimated</th>
                            <th class="pb-2 text-right">Actual</th>
                            <th class="pb-2 text-right">Margin</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in sampleLosses" :key="row.project" class="border-t border-[#E8F3FC]">
                            <td class="py-3 pr-2 font-bold break-words text-brand">{{ row.project }}</td>
                            <td class="py-3 text-right text-slate-600">{{ row.estimated }}</td>
                            <td class="py-3 text-right text-slate-600">{{ row.actual }}</td>
                            <td class="py-3 text-right">
                                <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold" :class="row.yellow ? 'bg-accent text-brand' : 'bg-brand text-white'">{{ row.margin }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </article>
            <article class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="text-base font-bold text-brand">Renewal pipeline</h2>
                    <span class="border-b-2 border-accent text-xs font-bold text-brand">Agreements</span>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <div class="rounded-xl bg-brand p-3 text-[#E8F3FC]">
                        <span class="text-[9px] font-bold tracking-wide">30 DAYS</span>
                        <span class="mt-2 block text-2xl font-extrabold text-white">3</span>
                        <span class="text-[11px]">$21k</span>
                    </div>
                    <div class="rounded-xl bg-accent p-3 text-brand">
                        <span class="text-[9px] font-bold tracking-wide">60 DAYS</span>
                        <span class="mt-2 block text-2xl font-extrabold">6</span>
                        <span class="text-[11px] font-bold">$38k</span>
                    </div>
                    <div class="rounded-xl bg-[#E8F3FC] p-3 text-slate-500">
                        <span class="text-[9px] font-bold tracking-wide">90 DAYS</span>
                        <span class="mt-2 block text-2xl font-extrabold text-brand">9</span>
                        <span class="text-[11px] font-semibold text-slate-600">$54k</span>
                    </div>
                </div>
                <div class="mt-6">
                    <div class="mb-1 flex justify-between text-xs font-bold text-brand"><span>Visits completed</span><span>18 / 24</span></div>
                    <div class="h-2.5 overflow-hidden rounded-full bg-[#E8F3FC]"><div class="h-full w-3/4 rounded-full bg-brand" /></div>
                </div>
                <div class="mt-3">
                    <div class="mb-1 flex justify-between text-xs font-bold text-brand"><span>Contract margin</span><span>62%</span></div>
                    <div class="h-2.5 overflow-hidden rounded-full bg-[#E8F3FC]"><div class="h-full w-[62%] rounded-full bg-accent" /></div>
                </div>
            </article>
            <article class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="text-base font-bold text-brand">Sample activity and flags</h2>
                    <span class="text-xs font-bold text-brand underline">Preview</span>
                </div>
                <ul class="space-y-3">
                    <li v-for="entry in sampleActivity" :key="entry.title" class="flex gap-3">
                        <Icon name="activity" class="mt-0.5 size-4 text-brand" />
                        <span>
                            <span class="block text-xs font-bold text-brand">{{ entry.title }}</span>
                            <span class="text-[11px] text-slate-400">{{ entry.when }}</span>
                        </span>
                    </li>
                </ul>
                <ul class="mt-4 space-y-3 border-t border-[#E8F3FC] pt-4">
                    <li v-for="flag in sampleFlags" :key="flag.title" class="flex gap-3">
                        <Icon name="flag" class="mt-0.5 size-4 text-brand" />
                        <span>
                            <span class="block text-xs font-bold text-brand">{{ flag.title }}</span>
                            <span class="text-[11px] text-slate-500">{{ flag.detail }}</span>
                        </span>
                    </li>
                </ul>
            </article>
        </section>

        <p v-if="showSample" class="text-xs leading-5 text-slate-500">Sample data is a preview of jobs, dispatch, customer invoices, agreements, and QuickBooks. Those modules are not saved in this company. The cards below are this company's live records.</p>

        <section v-if="attention.length" class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
            <div class="mb-4 flex items-center justify-between">
                    <h2 class="inline-flex items-center gap-2 text-base font-bold text-brand"><Icon name="attention" class="size-4" />Needs attention</h2>
                <span class="grid size-6 place-items-center rounded-full bg-brand text-xs font-bold text-white">{{ attention.length }}</span>
            </div>
            <ul class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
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
        </section>

        <section class="grid gap-6 xl:grid-cols-3">
            <article v-if="subscription" class="relative min-h-72 rounded-2xl bg-brand p-6 text-white">
                <div class="flex items-center justify-between border-b border-white/15 pb-3">
                    <h2 class="inline-flex items-center gap-2 text-base font-bold"><Icon name="billing" class="size-4 text-accent" />Subscription</h2>
                    <span class="rounded-full bg-accent px-2.5 py-0.5 text-[11px] font-black text-brand">{{ subscription.status }}</span>
                </div>
                <p class="mt-4 text-xs font-medium text-[#E8F3FC]">{{ subscription.plan ?? 'Plan' }} · {{ subscription.status }} · {{ subscription.interval }}</p>
                <p class="mt-1 text-2xl font-extrabold">{{ subscription.currency }} {{ subscription.total_cents }} cents this period</p>
                <p class="mt-2 text-[11px] leading-5 text-slate-400">Trial ends {{ when(subscription.trial_ends_at) }} · Renews {{ when(subscription.period_end) }}</p>
                <div class="absolute inset-x-6 bottom-6">
                    <div class="mb-1.5 flex justify-between text-xs font-semibold text-[#E8F3FC]">
                        <span>{{ subscription.seats.active }} active seats</span>
                        <span>{{ subscription.seats.cap === null ? 'No cap' : `${subscription.seats.active} / ${subscription.seats.cap}` }}</span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-slate-700">
                        <div class="h-full rounded-full bg-accent" :style="{ width: `${seatWidth}%` }" />
                    </div>
                </div>
            </article>

            <article v-if="activity" class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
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

            <article v-if="flags" class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="inline-flex items-center gap-2 text-base font-bold text-brand"><Icon name="flag" class="size-4" />Equipment flags</h2>
                    <Link href="/app/customers" class="text-xs font-bold text-brand underline">Equipment</Link>
                </div>
                <p v-if="flags.length === 0" class="text-sm text-slate-500">No equipment needs attention.</p>
                <ul v-else class="space-y-3.5">
                    <li v-for="flag in flags" :key="flag.title" class="flex gap-3">
                        <Icon name="flag" class="mt-0.5 size-4 text-brand" />
                        <span>
                            <span class="block text-xs font-bold text-brand">{{ flag.title }}</span>
                            <span class="mt-0.5 block text-[11px] text-slate-500">{{ flag.detail }}</span>
                        </span>
                    </li>
                </ul>
            </article>

            <article v-if="team" class="rounded-2xl border border-[#E8F3FC] bg-white p-6 shadow-sm xl:col-span-3">
                <div class="mb-4 flex items-center justify-between border-b border-[#E8F3FC] pb-3">
                    <h2 class="inline-flex items-center gap-2 text-base font-bold text-brand"><Icon name="users" class="size-4" />Team by role</h2>
                    <Link href="/app/users" class="border-b-2 border-accent text-xs font-bold text-brand">Users</Link>
                </div>
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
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
                <p class="mt-4 text-[11px] text-slate-400">Only technicians count as billable seats.</p>
            </article>
        </section>
    </div>
</template>
