<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Avatar from '@/Components/ui/Avatar.vue';
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import Modal from '@/Components/ui/Modal.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import { statusTone } from '@/lib/status';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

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

const jobs = ref<Job[]>(props.jobs.map((job) => ({ ...job })));
watch(() => props.jobs, (next) => {
    jobs.value = next.map((job) => ({ ...job }));
});
const error = ref('');
const dragging = ref<string | null>(null);
const assignUlid = ref('');
const assignTech = ref('');
const assignStart = ref('');
const assignEnd = ref('');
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

const hours = computed(() => {
    const present = new Set<number>([7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17]);

    if (props.view === 'day') {
        for (const tech of props.technicians) {
            for (const job of jobsOnBoard(tech.ulid)) {
                const hour = companyHour(job.scheduled_start_at ?? '');

                if (Number.isInteger(hour) && hour >= 0 && hour <= 23) {
                    present.add(hour);
                }
            }
        }
    }

    return [...present].sort((left, right) => left - right);
});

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
    const suffix = hour < 12 ? 'AM' : 'PM';
    const clock = hour % 12 === 0 ? 12 : hour % 12;

    return `${clock} ${suffix}`;
}

function calendarDate(iso: string): Date {
    const [year, month, day] = iso.split('-').map(Number);

    return new Date(Date.UTC(year ?? 1970, (month ?? 1) - 1, day ?? 1));
}

function longDate(iso: string): string {
    return new Intl.DateTimeFormat('en-US', {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(calendarDate(iso));
}

function shortDate(iso: string, withYear = false): string {
    return new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        year: withYear ? 'numeric' : undefined,
        timeZone: 'UTC',
    }).format(calendarDate(iso));
}

function weekdayParts(iso: string): { name: string; day: string } {
    return {
        name: new Intl.DateTimeFormat('en-US', { weekday: 'short', timeZone: 'UTC' }).format(calendarDate(iso)),
        day: new Intl.DateTimeFormat('en-US', { day: 'numeric', timeZone: 'UTC' }).format(calendarDate(iso)),
    };
}

function clock(value: string | null): string {
    if (value === null) {
        return '';
    }

    return new Intl.DateTimeFormat('en-US', {
        timeZone: props.timezone,
        hour: 'numeric',
        minute: '2-digit',
    }).format(new Date(value));
}

function accentClass(status: string): string {
    const tone = statusTone(status);

    if (tone === 'success') {
        return 'border-l-success';
    }
    if (tone === 'warning') {
        return 'border-l-accent';
    }
    if (tone === 'danger') {
        return 'border-l-danger';
    }
    if (tone === 'info') {
        return 'border-l-brand';
    }

    return 'border-l-line';
}

const today = computed(() => companyDate(new Date().toISOString()));
const step = computed(() => (props.view === 'week' ? 7 : 1));
const previousDate = computed(() => shiftDate(props.date, -step.value));
const nextDate = computed(() => shiftDate(props.date, step.value));
const weekColumns = '11rem repeat(7, minmax(0, 1fr))';
const rangeLabel = computed(() => {
    if (props.view === 'day') {
        return longDate(props.date);
    }
    const start = days.value[0] ?? props.date;
    const end = days.value[6] ?? props.date;

    return `${shortDate(start)} – ${shortDate(end, true)}`;
});
const boardCount = computed(() => props.technicians.reduce((total, tech) => total + jobsOnBoard(tech.ulid).length, 0));
const assigning = computed(() => props.unassigned.find((job) => job.ulid === assignUlid.value)
    ?? jobs.value.find((job) => job.ulid === assignUlid.value)
    ?? null);

function boardHref(date: string, nextView: 'day' | 'week' = props.view): string {
    return `/app/dispatch?view=${nextView}&date=${date}`;
}

function columnActive(column: string | number): boolean {
    if (props.view === 'day') {
        return props.date === today.value && Number(column) === companyHour(new Date().toISOString());
    }

    return String(column) === today.value;
}

function cellClass(tech: { time_off: { starts_at: string; ends_at: string }[]; hours: { weekday: number; start: string; end: string }[] }, column: string | number): string {
    if (props.view === 'day' && shaded(tech, `${String(column).padStart(2, '0')}:00`)) {
        return 'bg-canvas';
    }
    if (columnActive(column)) {
        return 'bg-accent/15';
    }

    return 'bg-surface';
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
    const target = document.elementsFromPoint(event.clientX, event.clientY)
        .map((node) => (node instanceof HTMLElement ? node.closest('[data-tech]') : null))
        .find((node): node is HTMLElement => node instanceof HTMLElement) ?? null;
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
    <div class="flex flex-col md:h-[calc(100dvh-7rem)] md:min-h-0">
    <PageHeader title="Dispatch" description="Drag a job onto a technician and a time, or use Assign." />
    <div class="mt-4 flex shrink-0 flex-col gap-3 rounded-xl bg-surface px-3 py-2.5 shadow-sm ring-1 ring-line md:flex-row md:items-center md:justify-between">
        <div class="flex flex-wrap items-center gap-2">
            <Link class="inline-flex size-9 items-center justify-center rounded-lg border border-line text-lg font-semibold text-brand hover:bg-canvas" :href="boardHref(previousDate)" :aria-label="view === 'week' ? 'Previous week' : 'Previous day'">‹</Link>
            <div class="min-w-0 px-1">
                <p class="text-sm font-semibold text-ink">{{ rangeLabel }}</p>
                <p class="text-xs text-muted">{{ timezone }}</p>
            </div>
            <Link class="inline-flex size-9 items-center justify-center rounded-lg border border-line text-lg font-semibold text-brand hover:bg-canvas" :href="boardHref(nextDate)" :aria-label="view === 'week' ? 'Next week' : 'Next day'">›</Link>
            <Link class="inline-flex h-9 items-center rounded-lg border border-brand px-3 text-sm font-semibold text-brand hover:bg-canvas" :href="boardHref(today)">Today</Link>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <p class="text-xs font-semibold text-muted">{{ unassigned.length }} unassigned · {{ boardCount }} scheduled · {{ technicians.length }} technicians</p>
            <div class="inline-flex rounded-lg bg-canvas p-1" role="group" aria-label="Board range">
                <Link class="rounded-md px-3 py-1.5 text-sm font-semibold" :class="view === 'day' ? 'bg-brand text-white' : 'text-ink hover:bg-surface'" :href="boardHref(date, 'day')" :aria-current="view === 'day' ? 'page' : undefined">Day</Link>
                <Link class="rounded-md px-3 py-1.5 text-sm font-semibold" :class="view === 'week' ? 'bg-brand text-white' : 'text-ink hover:bg-surface'" :href="boardHref(date, 'week')" :aria-current="view === 'week' ? 'page' : undefined">Week</Link>
            </div>
        </div>
    </div>
    <p v-if="error" class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ error }}</p>
    <SectionError class="mt-4">
        <div class="mt-4 grid min-h-0 flex-1 gap-4" :class="unassigned.length ? 'md:grid-cols-[16rem_minmax(0,1fr)]' : ''">
        <aside v-if="unassigned.length" class="rounded-xl bg-surface shadow-sm ring-1 ring-line md:overflow-y-auto">
            <div class="flex items-center justify-between border-b border-line px-4 py-3">
                <h2 class="font-semibold text-ink">Unassigned</h2>
                <span class="rounded-full bg-accent px-2.5 py-0.5 text-xs font-semibold text-brand">{{ unassigned.length }}</span>
            </div>
            <p class="px-4 pt-3 text-xs text-muted">Drag a job onto a time slot, or use Assign.</p>
            <ul class="space-y-2 p-3">
                <li v-for="job in unassigned" :key="job.ulid" class="rounded-lg border border-line bg-canvas p-2">
                    <button type="button" class="w-full touch-none rounded-md border-l-4 bg-surface p-2 text-left" :class="accentClass(job.status)" @pointerdown="onPointerDown(job.ulid, $event)" @pointerup="onPointerUp">
                        <span class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-ink">{{ job.number }}</span>
                            <StatusBadge :status="job.status" />
                        </span>
                        <span class="mt-1 block text-sm text-ink">{{ job.title }}</span>
                    </button>
                    <div class="mt-2 flex items-center justify-between gap-2">
                        <Link class="text-xs font-semibold text-brand" :href="`/app/work-orders/${job.ulid}`">Open</Link>
                        <Button type="button" variant="ghost" @click="openAssign(job.ulid)">Assign</Button>
                    </div>
                </li>
            </ul>
        </aside>
        <div class="space-y-3 md:hidden">
            <article v-for="tech in technicians" :key="`mobile-${tech.ulid}`" class="rounded-xl bg-surface p-3 shadow-sm ring-1 ring-line">
                <div class="flex items-center gap-2">
                    <Avatar :name="tech.name" />
                    <div>
                        <h3 class="font-semibold text-ink">{{ tech.name }}</h3>
                        <p class="text-xs text-muted">{{ jobsOnBoard(tech.ulid).length }} {{ jobsOnBoard(tech.ulid).length === 1 ? 'job' : 'jobs' }}</p>
                    </div>
                </div>
                <ul class="mt-3 space-y-2">
                    <li v-for="job in jobsOnBoard(tech.ulid)" :key="job.ulid" class="rounded-lg border border-line border-l-4 bg-canvas p-3 text-sm" :class="accentClass(job.status)">
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-semibold text-ink">{{ job.number }}</p>
                            <StatusBadge :status="job.status" />
                        </div>
                        <p class="mt-1 text-ink">{{ job.title }}</p>
                        <p v-if="job.customer" class="text-muted">{{ job.customer }}</p>
                        <p v-if="job.scheduled_start_at" class="tabular-nums text-muted">{{ clock(job.scheduled_start_at) }} – {{ clock(job.scheduled_end_at) }}</p>
                        <Button type="button" class="mt-2" variant="ghost" @click="openAssign(job.ulid)">Move</Button>
                    </li>
                    <li v-if="jobsOnBoard(tech.ulid).length === 0" class="text-sm text-muted">No jobs in this view.</li>
                </ul>
            </article>
            <p v-if="technicians.length === 0" class="rounded-xl bg-surface px-4 py-8 text-center text-sm text-muted shadow-sm ring-1 ring-line">No active technicians.</p>
        </div>
        <div class="hidden min-h-0 min-w-0 overflow-hidden rounded-xl bg-surface shadow-sm ring-1 ring-line md:flex md:flex-1 md:flex-col">
            <div v-if="technicians.length === 0" class="px-4 py-10 text-center text-sm text-muted">No active technicians.</div>
            <div v-else class="min-h-0 flex-1 overflow-auto">
                <div v-if="view === 'day'" class="min-w-full" :style="{ display: 'grid', gridTemplateColumns: `4.25rem repeat(${technicians.length}, minmax(16rem, 1fr))` }">
                    <div class="sticky top-0 left-0 z-30 border-b border-line bg-canvas" />
                    <div v-for="tech in technicians" :key="`head-${tech.ulid}`" class="sticky top-0 z-20 flex items-center gap-2 border-b border-l border-line bg-surface px-3 py-2.5">
                        <Avatar :name="tech.name" />
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-ink">{{ tech.name }}</p>
                            <p class="text-xs text-muted">{{ jobsOnBoard(tech.ulid).length }} {{ jobsOnBoard(tech.ulid).length === 1 ? 'job' : 'jobs' }}</p>
                        </div>
                    </div>
                    <template v-for="hour in hours" :key="`hour-${hour}`">
                        <div class="sticky left-0 z-10 border-t border-line bg-surface px-2 pt-2 text-right text-[11px] font-semibold tabular-nums text-muted">{{ slotLabel(hour) }}</div>
                        <div v-for="tech in technicians" :key="`${tech.ulid}-${hour}`" class="min-h-16 border-t border-l border-line p-1.5" :class="cellClass(tech, hour)" :data-tech="tech.ulid" :data-hour="String(hour).padStart(2, '0')" :data-day="date">
                            <article v-for="job in jobsFor(tech.ulid, hour)" :key="job.ulid" class="mb-1.5 cursor-grab touch-none rounded-md border border-line border-l-4 bg-white px-2.5 py-2 shadow-sm last:mb-0" :class="accentClass(job.status)" :title="`${job.number} ${job.title}`" @pointerdown="onPointerDown(job.ulid, $event)" @pointerup="onPointerUp">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="truncate text-sm font-semibold text-ink">{{ job.number }}</p>
                                    <p class="shrink-0 text-[11px] font-semibold tabular-nums text-muted">{{ clock(job.scheduled_start_at) }}</p>
                                </div>
                                <p class="truncate text-xs text-ink">{{ job.title }}</p>
                                <p v-if="job.customer" class="truncate text-[11px] text-muted">{{ job.customer }}</p>
                            </article>
                        </div>
                    </template>
                </div>
                <div v-else class="min-w-full" :style="{ display: 'grid', gridTemplateColumns: weekColumns }">
                    <div class="sticky top-0 left-0 z-30 border-b border-line bg-canvas px-3 py-2 text-xs font-semibold uppercase tracking-wide text-muted">Technician</div>
                    <div v-for="column in days" :key="`head-${column}`" class="sticky top-0 z-20 border-b border-l border-line px-1 py-2 text-center" :class="columnActive(column) ? 'bg-brand text-white' : 'bg-canvas text-muted'">
                        <span class="block text-[11px] font-semibold uppercase tracking-wide">{{ weekdayParts(String(column)).name }}</span>
                        <span class="block text-sm font-semibold tabular-nums" :class="columnActive(column) ? '' : 'text-ink'">{{ weekdayParts(String(column)).day }}</span>
                    </div>
                    <template v-for="tech in technicians" :key="tech.ulid">
                        <div class="sticky left-0 z-10 flex items-start gap-2 border-t border-line bg-surface px-3 py-3">
                            <Avatar :name="tech.name" />
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-ink">{{ tech.name }}</p>
                                <p class="text-xs text-muted">{{ jobsOnBoard(tech.ulid).length }} {{ jobsOnBoard(tech.ulid).length === 1 ? 'job' : 'jobs' }}</p>
                            </div>
                        </div>
                        <div v-for="column in days" :key="`${tech.ulid}-${column}`" class="min-h-28 border-t border-l border-line p-1 align-top" :class="cellClass(tech, column)" :data-tech="tech.ulid" :data-day="column">
                            <article v-for="job in jobsFor(tech.ulid, column)" :key="job.ulid" class="mb-1 cursor-grab touch-none rounded-md border border-line border-l-4 bg-white p-1.5 shadow-sm" :class="accentClass(job.status)" @pointerdown="onPointerDown(job.ulid, $event)" @pointerup="onPointerUp">
                                <p class="text-[11px] font-semibold tabular-nums text-muted">{{ clock(job.scheduled_start_at) }}</p>
                                <p class="truncate text-xs font-semibold text-ink">{{ job.number }}</p>
                                <p class="truncate text-[11px] text-ink">{{ job.title }}</p>
                            </article>
                        </div>
                    </template>
                </div>
            </div>
        </div>
        </div>
    </SectionError>
    <Modal :open="assignUlid !== ''" :title="assigning ? `Assign ${assigning.number}` : 'Assign'" @close="assignUlid = ''">
        <form class="space-y-3" @submit.prevent="submitAssign">
            <p v-if="assigning" class="text-sm text-muted">{{ assigning.title }}</p>
            <Select id="dispatch_technician" v-model="assignTech" label="Technician" :options="[{ value: '', label: 'Choose' }, ...technicians.map((row) => ({ value: row.ulid, label: row.name }))]" />
            <Input id="dispatch_start" v-model="assignStart" type="datetime-local" label="Starts" />
            <Input id="dispatch_end" v-model="assignEnd" type="datetime-local" label="Ends" />
            <div class="flex gap-2">
                <Button type="submit">Assign</Button>
                <Button type="button" variant="ghost" @click="assignUlid = ''">Cancel</Button>
            </div>
        </form>
    </Modal>
    </div>
</template>
