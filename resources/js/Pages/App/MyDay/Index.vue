<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import { pendingFor } from '@/offline/register';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

type Job = { ulid: string; number: string; title: string; status: string; customer: string | null; scheduled_start_at: string | null };

const props = defineProps<{ today: Job[]; upcoming: Job[]; scan: string; timezone: string }>();

const can = computed(() => usePage().props.auth.can);

function when(value: string | null, withDate = false): string {
    if (value === null || value === '') {
        return 'Unscheduled';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat('en-US', {
        timeZone: props.timezone,
        hour: 'numeric',
        minute: '2-digit',
        ...(withDate ? { month: 'short', day: 'numeric' } : {}),
    }).format(date);
}
</script>

<template>
    <Head title="My day" />
    <PageHeader title="My day" description="Today’s jobs, then what is coming up.">
        <Link :href="scan"><Button type="button">Scan a unit</Button></Link>
    </PageHeader>
    <SectionError class="mt-8 space-y-8">
        <section>
            <h2 class="text-sm font-semibold uppercase tracking-[0.5px] text-brand/60">Today</h2>
            <ul class="mt-4 space-y-4">
                <li v-for="job in today" :key="job.ulid" class="rounded-2xl bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.5px] text-brand/50">{{ when(job.scheduled_start_at) }}</p>
                            <Link class="mt-1 block text-lg font-bold text-brand" :href="`/app/work-orders/${job.ulid}`">{{ job.number }}</Link>
                            <p class="mt-1 text-sm text-brand">{{ job.title }}</p>
                            <p class="mt-1 text-sm text-brand/70">{{ job.customer || 'No customer' }}</p>
                        </div>
                        <StatusBadge :status="job.status" />
                    </div>
                    <p v-if="pendingFor(job.ulid) > 0" class="mt-3 rounded-lg bg-accent px-3 py-2 text-sm font-semibold text-brand">Saved on this phone. It will sync when you are online.</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <form v-if="can.includes('work-orders.start') && (job.status === 'assigned' || job.status === 'on_hold')" @submit.prevent="router.post(`/app/work-orders/${job.ulid}/start`)"><Button type="submit">{{ job.status === 'on_hold' ? 'Resume' : 'Start' }}</Button></form>
                        <form v-if="can.includes('work-orders.complete') && job.status === 'in_progress'" @submit.prevent="router.post(`/app/work-orders/${job.ulid}/complete`, { completion_summary: 'Finished from my day.', failure_found: false, recommended_next_action: 'close' })"><Button type="submit">Complete</Button></form>
                        <Link class="inline-flex h-9 items-center rounded-lg border border-brand bg-white px-3 text-xs font-semibold text-brand" :href="`/app/work-orders/${job.ulid}`">Open job</Link>
                    </div>
                </li>
                <li v-if="today.length === 0" class="rounded-2xl bg-white p-6 text-sm text-brand/70 shadow-sm">Nothing is scheduled today.</li>
            </ul>
        </section>
        <section>
            <h2 class="text-sm font-semibold uppercase tracking-[0.5px] text-brand/60">Upcoming</h2>
            <ul class="mt-4 space-y-3">
                <li v-for="job in upcoming" :key="job.ulid" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white px-5 py-4 shadow-sm">
                    <div>
                        <Link class="font-semibold text-brand" :href="`/app/work-orders/${job.ulid}`">{{ job.number }}</Link>
                        <p class="text-sm text-brand/70">{{ job.title }}<span v-if="job.customer"> · {{ job.customer }}</span></p>
                    </div>
                    <span class="text-sm font-semibold text-brand">{{ when(job.scheduled_start_at, true) }}</span>
                </li>
                <li v-if="upcoming.length === 0" class="rounded-2xl bg-white p-6 text-sm text-brand/70 shadow-sm">No upcoming jobs.</li>
            </ul>
        </section>
    </SectionError>
</template>
