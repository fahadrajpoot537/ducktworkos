<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Job = {
    ulid: string;
    number: string;
    title: string;
    status: string;
    customer: string | null;
    technician_ulid: string | null;
    scheduled_start_at: string | null;
    scheduled_end_at: string | null;
};

const props = defineProps<{
    view: 'day' | 'week';
    date: string;
    timezone: string;
    technicians: { ulid: string; name: string; time_off: { starts_at: string; ends_at: string }[]; hours: { weekday: number; start: string; end: string }[] }[];
    jobs: Job[];
    unassigned: { ulid: string; number: string; title: string; status: string }[];
}>();

const jobs = ref<Job[]>([...props.jobs]);
const error = ref('');
const dragging = ref<string | null>(null);
const assignUlid = ref('');
const assignTech = ref('');
const assignStart = ref('');
const assignEnd = ref('');
const hours = [7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17];
function shiftDate(iso: string, daysToAdd: number): string {
    const [year, month, day] = iso.split('-').map(Number);
    const utc = new Date(Date.UTC(year ?? 1970, (month ?? 1) - 1, day ?? 1));
    utc.setUTCDate(utc.getUTCDate() + daysToAdd);

    return utc.toISOString().slice(0, 10);
}

function companyDate(value: string): string {
    const parts = new Intl.DateTimeFormat('en-US', {
        timeZone: props.timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(new Date(value));
    const year = parts.find((part) => part.type === 'year')?.value ?? '0000';
    const month = parts.find((part) => part.type === 'month')?.value ?? '01';
    const day = parts.find((part) => part.type === 'day')?.value ?? '01';

    return `${year}-${month}-${day}`;
}

function companyHour(value: string): number {
    const parts = new Intl.DateTimeFormat('en-US', {
        timeZone: props.timezone,
        hour: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date(value));

    return Number(parts.find((part) => part.type === 'hour')?.value ?? '0');
}

const days = computed(() => {
    const [year, month, day] = props.date.split('-').map(Number);
    const utc = new Date(Date.UTC(year ?? 1970, (month ?? 1) - 1, day ?? 1));
    const monday = shiftDate(props.date, -((utc.getUTCDay() + 6) % 7));

    return Array.from({ length: 7 }, (_, index) => shiftDate(monday, index));
});

function jobsOnBoard(tech: string): Job[] {
    return jobs.value.filter((job) => {
        if (job.technician_ulid !== tech || job.scheduled_start_at === null) {
            return false;
        }

        const day = companyDate(job.scheduled_start_at);

        return props.view === 'week' ? days.value.includes(day) : day === props.date;
    });
}

function jobsFor(tech: string, slot: string | number): Job[] {
    return jobs.value.filter((job) => {
        if (job.technician_ulid !== tech || job.scheduled_start_at === null) {
            return false;
        }
        if (props.view === 'week') {
            return companyDate(job.scheduled_start_at) === slot;
        }
        return companyHour(job.scheduled_start_at) === Number(slot);
    });
}

function shaded(tech: { time_off: { starts_at: string; ends_at: string }[]; hours: { weekday: number; start: string; end: string }[] }, slot: string): boolean {
    if (tech.time_off.some((off) => off.starts_at.slice(0, 10) <= props.date && off.ends_at.slice(0, 10) >= props.date)) {
        return true;
    }
    if (tech.hours.length === 0) {
        return false;
    }
    const weekday = new Date(`${props.date}T00:00:00`).getDay();
    const rules = tech.hours.filter((rule) => rule.weekday === weekday);
    if (rules.length === 0) {
        return true;
    }
    return !rules.some((rule) => slot >= rule.start && slot < rule.end);
}

function slotLabel(hour: number): string {
    return `${String(hour).padStart(2, '0')}:00`;
}

function move(ulid: string, technician: string, start: string, end: string): void {
    const previous = jobs.value.map((job) => ({ ...job }));
    const current = jobs.value.find((job) => job.ulid === ulid);
    const card = props.unassigned.find((job) => job.ulid === ulid);
    const next = current ?? (card ? { ulid: card.ulid, number: card.number, title: card.title, status: card.status, customer: null, technician_ulid: null, scheduled_start_at: null, scheduled_end_at: null } : null);
    if (next === null) {
        return;
    }
    const placed = { ...next, technician_ulid: technician, scheduled_start_at: start, scheduled_end_at: end };
    jobs.value = current ? jobs.value.map((job) => job.ulid === ulid ? placed : job) : [...jobs.value, placed];
    router.post(`/app/dispatch/${ulid}/move`, {
        technician_ulid: technician,
        scheduled_start_at: start,
        scheduled_end_at: end,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            error.value = '';
        },
        onError: (errors) => {
            jobs.value = previous;
            error.value = errors.technician || errors.technician_ulid || errors.scheduled_start_at || 'That change was not saved.';
        },
    });
}

function onPointerDown(ulid: string, event: PointerEvent): void {
    dragging.value = ulid;
    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
}

function onPointerUp(event: PointerEvent): void {
    const ulid = dragging.value;
    dragging.value = null;
    if (ulid === null) {
        return;
    }
    const target = document.elementFromPoint(event.clientX, event.clientY)?.closest('[data-tech]') as HTMLElement | null;
    const tech = target?.dataset.tech;
    const hour = target?.dataset.hour;
    const day = target?.dataset.day ?? props.date;
    if (!tech || !day) {
        return;
    }
    const startHour = hour ?? '08';
    move(ulid, tech, `${day} ${startHour}:00:00`, `${day} ${String(Number(startHour) + 1).padStart(2, '0')}:00:00`);
}

function openAssign(ulid: string): void {
    assignUlid.value = ulid;
    assignTech.value = '';
    assignStart.value = `${props.date}T08:00`;
    assignEnd.value = `${props.date}T09:00`;
}

function submitAssign(): void {
    if (assignUlid.value === '') {
        return;
    }
    move(assignUlid.value, assignTech.value, assignStart.value.replace('T', ' '), assignEnd.value.replace('T', ' '));
    assignUlid.value = '';
}
</script>

<template>
    <Head title="Dispatch" />
    <PageHeader title="Dispatch">
        <Link class="font-semibold text-brand" :href="`/app/dispatch?view=day&date=${date}`">Day</Link>
        <Link class="font-semibold text-brand" :href="`/app/dispatch?view=week&date=${date}`">Week</Link>
    </PageHeader>
    <p v-if="error" class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ error }}</p>
    <SectionError class="mt-4 grid gap-4 lg:grid-cols-[16rem_1fr]">
        <aside class="rounded-xl bg-white p-3 ring-1 ring-line">
            <h2 class="font-semibold">Unassigned</h2>
            <ul class="mt-2 space-y-2">
                <li v-for="job in unassigned" :key="job.ulid" class="rounded-lg bg-canvas p-2 text-sm">
                    <button type="button" class="w-full text-left" @pointerdown="onPointerDown(job.ulid, $event)" @pointerup="onPointerUp">
                        <span class="font-semibold">{{ job.number }}</span>
                        <StatusBadge class="mt-1" :status="job.status" />
                        <span class="block text-slate">{{ job.title }}</span>
                    </button>
                    <Button type="button" class="mt-2" @click="openAssign(job.ulid)">Assign</Button>
                </li>
                <li v-if="unassigned.length === 0" class="text-sm text-slate">Every job is assigned.</li>
            </ul>
        </aside>
        <div class="space-y-3 md:hidden">
            <article v-for="tech in technicians" :key="`mobile-${tech.ulid}`" class="rounded-xl bg-white p-3 ring-1 ring-line">
                <h3 class="font-semibold">{{ tech.name }}</h3>
                <ul class="mt-2 space-y-2">
                    <li v-for="job in jobsOnBoard(tech.ulid)" :key="job.ulid" class="rounded-lg bg-canvas p-2 text-sm">
                        <p class="font-semibold">{{ job.number }}</p>
                        <StatusBadge :status="job.status" />
                        <p>{{ job.title }}</p>
                        <Button type="button" class="mt-2" @click="openAssign(job.ulid)">Move</Button>
                    </li>
                    <li v-if="jobsOnBoard(tech.ulid).length === 0" class="text-sm text-slate">No jobs in this view.</li>
                </ul>
            </article>
            <p v-if="technicians.length === 0" class="text-sm text-slate">No active technicians.</p>
        </div>
        <div class="hidden overflow-x-auto rounded-xl bg-white ring-1 ring-line md:block">
            <table class="min-w-[48rem] text-sm">
                <thead>
                    <tr class="text-left text-slate">
                        <th class="px-3 py-2">Technician</th>
                        <th v-for="hour in (view === 'day' ? hours : days)" :key="hour" class="px-2 py-2">{{ view === 'day' ? slotLabel(Number(hour)) : hour }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="tech in technicians" :key="tech.ulid" class="border-t border-line">
                        <th class="px-3 py-3 text-left">{{ tech.name }}</th>
                        <td v-for="hour in (view === 'day' ? hours : days)" :key="`${tech.ulid}-${hour}`" class="min-h-16 px-1 py-2 align-top" :class="view === 'day' && shaded(tech, slotLabel(Number(hour))) ? 'bg-slate-100' : ''" :data-tech="tech.ulid" :data-hour="view === 'day' ? String(hour).padStart(2, '0') : undefined" :data-day="view === 'week' ? hour : date">
                            <article v-for="job in jobsFor(tech.ulid, hour)" :key="job.ulid" class="mb-1 cursor-grab rounded bg-brand/10 p-1" @pointerdown="onPointerDown(job.ulid, $event)" @pointerup="onPointerUp">
                                <p class="font-semibold">{{ job.number }}</p>
                                <StatusBadge :status="job.status" />
                                <p>{{ job.title }}</p>
                            </article>
                        </td>
                    </tr>
                    <tr v-if="technicians.length === 0"><td class="px-3 py-6 text-slate" colspan="12">No active technicians.</td></tr>
                </tbody>
            </table>
        </div>
    </SectionError>
    <div v-if="assignUlid !== ''" class="fixed inset-0 z-20 flex items-end justify-center bg-black/40 p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="assign-title">
        <form class="w-full max-w-md space-y-3 rounded-xl bg-white p-4" @submit.prevent="submitAssign">
            <h2 id="assign-title" class="text-lg font-semibold">Assign</h2>
            <Select id="dispatch_technician" v-model="assignTech" label="Technician" :options="[{ value: '', label: 'Choose' }, ...technicians.map((row) => ({ value: row.ulid, label: row.name }))]" />
            <Input id="dispatch_start" v-model="assignStart" type="datetime-local" label="Starts" />
            <Input id="dispatch_end" v-model="assignEnd" type="datetime-local" label="Ends" />
            <div class="flex gap-2">
                <Button type="submit">Assign</Button>
                <Button type="button" variant="ghost" @click="assignUlid = ''">Cancel</Button>
            </div>
        </form>
    </div>
</template>
