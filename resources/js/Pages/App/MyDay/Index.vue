<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import { pendingFor } from '@/offline/register';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

type Job = { ulid: string; number: string; title: string; status: string; customer: string | null; scheduled_start_at: string | null };

defineProps<{ today: Job[]; upcoming: Job[]; scan: string }>();

const can = computed(() => usePage().props.auth.can);
</script>

<template>
    <Head title="My day" />
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold text-ink">My day</h1>
        <Link :href="scan"><Button type="button">Scan a unit</Button></Link>
    </div>
    <SectionError class="mt-6 space-y-8">
        <section>
            <h2 class="font-semibold">Today</h2>
            <ul class="mt-3 space-y-3">
                <li v-for="job in today" :key="job.ulid" class="rounded-xl bg-white p-4 ring-1 ring-line">
                    <Link class="font-semibold text-brand" :href="`/app/work-orders/${job.ulid}`">{{ job.number }}</Link>
                    <p>{{ job.title }}</p>
                    <p class="text-sm text-slate">{{ job.customer }} · {{ job.status.replaceAll('_', ' ') }} <span v-if="pendingFor(job.ulid) > 0" class="font-semibold text-amber-800">Pending sync</span></p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <form v-if="can.includes('work-orders.start') && job.status !== 'in_progress' && job.status !== 'completed'" @submit.prevent="router.post(`/app/work-orders/${job.ulid}/start`)"><Button type="submit">Start</Button></form>
                        <form v-if="can.includes('work-orders.complete') && job.status === 'in_progress'" @submit.prevent="router.post(`/app/work-orders/${job.ulid}/complete`, { completion_summary: 'Finished from my day.', failure_found: false, recommended_next_action: 'close' })"><Button type="submit">Complete</Button></form>
                        <Link class="self-center text-sm font-semibold text-brand" :href="`/app/work-orders/${job.ulid}`">Notes, time, checklist, photo, signature</Link>
                    </div>
                </li>
                <li v-if="today.length === 0" class="text-sm text-slate">Nothing is scheduled today.</li>
            </ul>
        </section>
        <section>
            <h2 class="font-semibold">Upcoming</h2>
            <ul class="mt-3 space-y-2 text-sm">
                <li v-for="job in upcoming" :key="job.ulid">
                    <Link class="font-semibold text-brand" :href="`/app/work-orders/${job.ulid}`">{{ job.number }}</Link>
                    · {{ job.title }}
                </li>
                <li v-if="upcoming.length === 0" class="text-slate">No upcoming jobs.</li>
            </ul>
        </section>
    </SectionError>
</template>
