<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import FormErrors from '@/Components/ui/FormErrors.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import SignaturePad from '@/Components/SignaturePad.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { enqueue, type QueueType } from '@/offline/queue';
import { offlineState, pendingFor, refreshOffline } from '@/offline/register';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';

type Item = {
    ulid: string;
    label: string;
    type: string;
    required: boolean;
    done: boolean;
    value_check: boolean;
    value_number: string | null;
    value_text: string | null;
    signer_name: string | null;
};

const props = defineProps<{
    order: {
        ulid: string;
        number: string;
        title: string;
        description: string | null;
        status: string;
        summary: string | null;
        failure_found: boolean;
        next_action: string | null;
        cancel_reason: string | null;
        scheduled_start_at: string;
        scheduled_end_at: string;
        customer: string | null;
        customer_ulid: string | null;
        location: string | null;
        location_ulid: string | null;
        type: string | null;
        priority: string | null;
        technicians: { ulid: string; name: string; primary: boolean }[];
        units: { ulid: string; label: string }[];
        checklists: { name: string; items: Item[] }[];
        labor: { ulid: string; minutes: number; hourly_rate_cents: number; billable: boolean; description: string | null; technician: string | null }[];
        materials: { ulid: string; description: string; quantity: string; unit_cost_cents: number; unit_price_cents: number; billable: boolean }[];
        notes: { body: string; visibility: string; at: string }[];
        files: { ulid: string; kind: string; name: string; signer_name: string | null; signed_at: string | null }[];
        quotes: { ulid: string; number: string; status: string; total_cents: number }[];
        invoices: { ulid: string; number: string; status: string; total_cents: number }[];
        history: { from: string | null; to: string; reason: string | null; at: string | null }[];
        project: { ulid: string; number: string } | null;
    };
    entries_locked: boolean;
    technicians: { ulid: string; name: string; mine: boolean }[];
    actions: { slug: string; name: string }[];
    abilities: Record<string, boolean>;
}>();

const tab = ref<'overview' | 'checklist' | 'time' | 'notes' | 'files' | 'commercial' | 'history'>('overview');
const tabs = [
    { id: 'overview', label: 'Overview' },
    { id: 'checklist', label: 'Checklist' },
    { id: 'time', label: 'Time & Materials' },
    { id: 'notes', label: 'Notes' },
    { id: 'files', label: 'Files' },
    { id: 'commercial', label: 'Invoice/Quote' },
    { id: 'history', label: 'History' },
] as const;
const confirm = ref<'hold' | 'cancel' | 'reopen' | 'return' | 'close' | null>(null);
const timerOn = ref(false);
const timerStart = ref(0);
const elapsedSeconds = ref(0);
let timerHandle = 0;
const pad = ref<{ toPng: () => Promise<Blob | null> } | null>(null);
const mine = computed(() => props.technicians.find((row) => row.mine)?.ulid ?? props.technicians[0]?.ulid ?? '');

const assigned = computed(() => props.order.technicians.find((row) => row.primary) ?? props.order.technicians[0] ?? null);
const crewLabel = computed(() => props.order.technicians.map((row) => row.name).join(', ') || 'Unassigned');
const checklistCount = computed(() => {
    const items = props.order.checklists.flatMap((list) => list.items);

    return { done: items.filter((item) => item.done).length, total: items.length };
});
const canStart = computed(() => Boolean(props.abilities.start) && ['assigned', 'on_hold'].includes(props.order.status));
const canHold = computed(() => Boolean(props.abilities.hold) && ['pending', 'assigned', 'in_progress'].includes(props.order.status));
const canCancel = computed(() => Boolean(props.abilities.cancel) && ['pending', 'assigned', 'in_progress', 'on_hold'].includes(props.order.status));
const canReopen = computed(() => Boolean(props.abilities.reopen) && props.order.status === 'completed');
const canAssign = computed(() => Boolean(props.abilities.assign) && props.order.status !== 'completed' && props.order.status !== 'canceled');
const hasWorkflow = computed(() => canStart.value || canHold.value || canCancel.value || canReopen.value);
const showComplete = computed(() => Boolean(props.abilities.complete) && props.order.status !== 'completed' && props.order.status !== 'canceled');
const showRail = computed(() => canAssign.value || showComplete.value || props.order.status === 'completed');
const workflowHint = computed(() => {
    switch (props.order.status) {
        case 'completed': return 'This job is complete.';
        case 'canceled': return 'This job is canceled.';
        case 'on_hold': return 'This job is on hold.';
        case 'in_progress': return 'Work is underway.';
        case 'assigned': return 'A technician is assigned.';
        default: return 'This job is waiting to be assigned.';
    }
});

function stamp(value: string): { date: string; time: string } | null {
    if (!value) {
        return null;
    }

    const [date, time] = value.split('T');
    const [year, month, day] = date.split('-').map(Number);
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    if (!year || !month || !day) {
        return null;
    }

    return { date: `${day} ${months[month - 1]} ${year}`, time: (time ?? '').slice(0, 5) };
}

const schedule = computed(() => {
    const start = stamp(props.order.scheduled_start_at);
    const end = stamp(props.order.scheduled_end_at);

    if (!start && !end) {
        return { date: 'Not scheduled', time: '' };
    }

    if (start && end && start.date === end.date) {
        return { date: start.date, time: `${start.time}–${end.time}` };
    }

    if (start && end) {
        return { date: `${start.date} – ${end.date}`, time: `${start.time}–${end.time}` };
    }

    const only = start ?? end;

    return { date: only?.date ?? 'Not scheduled', time: only?.time ?? '' };
});
const assign = useForm({
    technician_ulid: assigned.value?.ulid ?? '',
    scheduled_start_at: props.order.scheduled_start_at,
    scheduled_end_at: props.order.scheduled_end_at,
});
const reason = useForm({ reason: '' });
const complete = useForm({
    completion_summary: props.order.summary ?? '',
    failure_found: props.order.failure_found,
    recommended_next_action: props.order.next_action || props.actions[0]?.slug || 'close',
    checklist: '',
});
complete.transform((data) => ({
    completion_summary: data.completion_summary,
    failure_found: data.failure_found,
    recommended_next_action: data.recommended_next_action,
}));
const note = useForm({ body: '', visibility: 'internal', client_uuid: '' });
const checklist = useForm({ value_check: false, value_number: '', value_text: '', client_uuid: '' });
const labor = useForm({ technician_ulid: mine.value, minutes: '', description: '', billable: true, client_uuid: '', adjustment_ulid: '' });
const material = useForm({ description: '', sku: '', quantity: '1', unit_cost_cents: '', unit_price_cents: '', billable: true, taxable: false, client_uuid: '', adjustment_ulid: '' });
const replacement = useForm({ unit_price_cents: 0 });
const upload = useForm<{ file: File | null; kind: string; checklist_item_ulid: string; client_uuid: string }>({ file: null, kind: 'photo', checklist_item_ulid: '', client_uuid: '' });
const signature = useForm<{ file: File | null; signer_name: string; checklist_item_ulid: string; client_uuid: string }>({ file: null, signer_name: '', checklist_item_ulid: '', client_uuid: '' });

const page = usePage();

function label(status: string): string {
    return status.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function money(cents: number): string {
    return `$${Math.floor(Math.abs(cents) / 100)}.${String(Math.abs(cents) % 100).padStart(2, '0')}`;
}
const deviceMessage = ref('');
const pendingHere = computed(() => pendingFor(props.order.ulid));
const pendingItems = computed(() => offlineState.items.filter((item) => item.work_order_ulid === props.order.ulid && item.status !== 'done'));

function uuid(): string {
    return crypto.randomUUID();
}

function fieldLimit(type: QueueType): number {
    const limits = page.props.field_limits as { photo_max_bytes?: number; signature_max_bytes?: number } | undefined;

    return type === 'signature' ? (limits?.signature_max_bytes ?? 1048576) : (limits?.photo_max_bytes ?? 10485760);
}

async function keepLocal(type: QueueType, id: string, body: Record<string, string | number | boolean | null>, blob?: Blob): Promise<boolean> {
    if (navigator.onLine) {
        return false;
    }

    const user = page.props.auth.user;

    if (!user?.company_ulid) {
        return false;
    }

    try {
        await enqueue({
            client_uuid: id,
            type,
            work_order_ulid: props.order.ulid,
            created_at: new Date().toISOString(),
            status: 'pending',
            attempts: 0,
            last_error: '',
            user_ulid: user.ulid,
            company_ulid: user.company_ulid,
            body,
            blob,
        }, fieldLimit(type));
    } catch (error) {
        deviceMessage.value = error instanceof Error ? error.message : 'That change was not saved on this device.';

        return true;
    }

    deviceMessage.value = 'Saved on this device. It will sync when you are online.';
    await refreshOffline();

    return true;
}

async function saveNote(): Promise<void> {
    const id = uuid();

    if (await keepLocal('note', id, { body: note.body, visibility: note.visibility })) {
        note.reset('body');

        return;
    }

    note.client_uuid = id;
    note.post(`/app/work-orders/${props.order.ulid}/notes`, { onSuccess: () => note.reset('body', 'client_uuid') });
}

async function saveChecklist(item: Item, field: 'check' | 'number' | 'text'): Promise<void> {
    const id = uuid();
    checklist.value_check = field === 'check';

    if (await keepLocal('checklist', id, {
        checklist_item_ulid: item.ulid,
        value_check: checklist.value_check,
        value_number: checklist.value_number,
        value_text: checklist.value_text,
    })) {
        checklist.reset();

        return;
    }

    checklist.client_uuid = id;
    checklist.post(`/app/work-orders/${props.order.ulid}/checklist/${item.ulid}`, { onSuccess: () => checklist.reset() });
}

const timerLabel = computed(() => {
    const total = elapsedSeconds.value;
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const seconds = total % 60;
    const clock = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;

    return hours > 0 ? `${hours}:${clock}` : clock;
});

function stopTimer(): void {
    window.clearInterval(timerHandle);
    timerHandle = 0;
    const seconds = Math.max(0, Math.round((Date.now() - timerStart.value) / 1000));
    elapsedSeconds.value = seconds;
    labor.minutes = String(Math.max(1, Math.ceil(seconds / 60)));
    timerOn.value = false;
}

function toggleTimer(): void {
    if (!timerOn.value) {
        timerStart.value = Date.now();
        elapsedSeconds.value = 0;
        timerOn.value = true;
        timerHandle = window.setInterval(() => {
            elapsedSeconds.value = Math.max(0, Math.floor((Date.now() - timerStart.value) / 1000));
        }, 250);

        return;
    }

    stopTimer();
}

onUnmounted(() => {
    if (timerHandle !== 0) {
        window.clearInterval(timerHandle);
    }
});

async function saveLabor(): Promise<void> {
    const id = uuid();

    if (await keepLocal('labor', id, {
        technician_ulid: labor.technician_ulid,
        minutes: Number(labor.minutes),
        description: labor.description,
        billable: labor.billable,
    })) {
        labor.reset('minutes', 'description');

        return;
    }

    labor.client_uuid = id;
    labor.post(`/app/work-orders/${props.order.ulid}/labor`, { onSuccess: () => labor.reset('minutes', 'description', 'client_uuid', 'adjustment_ulid') });
}

async function saveMaterial(): Promise<void> {
    const id = uuid();

    if (await keepLocal('material', id, {
        description: material.description,
        sku: material.sku,
        quantity: material.quantity,
        unit_cost_cents: Number(material.unit_cost_cents),
        unit_price_cents: material.unit_price_cents === '' ? null : Number(material.unit_price_cents),
        billable: material.billable,
        taxable: material.taxable,
    })) {
        material.reset('description', 'sku');

        return;
    }

    material.client_uuid = id;
    material.post(`/app/work-orders/${props.order.ulid}/materials`, { onSuccess: () => material.reset('description', 'sku', 'client_uuid', 'adjustment_ulid') });
}

function chooseFile(event: Event, itemUlid = ''): void {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    upload.file = file;
    upload.kind = 'photo';
    upload.checklist_item_ulid = itemUlid;
    upload.client_uuid = uuid();
}

async function saveFile(): Promise<void> {
    const id = upload.client_uuid || uuid();

    if (upload.file && await keepLocal('photo', id, { kind: upload.kind, checklist_item_ulid: upload.checklist_item_ulid }, upload.file)) {
        upload.reset();

        return;
    }

    upload.client_uuid = id;
    upload.post(`/app/work-orders/${props.order.ulid}/files`, { forceFormData: true, onSuccess: () => upload.reset() });
}

async function saveSignature(itemUlid = ''): Promise<void> {
    const blob = await pad.value?.toPng();

    if (!blob) {
        return;
    }

    signature.file = new File([blob], 'signature.png', { type: 'image/png' });
    signature.checklist_item_ulid = itemUlid;
    const id = uuid();

    if (await keepLocal('signature', id, { signer_name: signature.signer_name, checklist_item_ulid: itemUlid }, signature.file)) {
        signature.reset('signer_name', 'file');

        return;
    }

    signature.client_uuid = id;
    signature.post(`/app/work-orders/${props.order.ulid}/signature`, { forceFormData: true, onSuccess: () => signature.reset('signer_name', 'file', 'client_uuid') });
}

onMounted(() => {
    void refreshOffline();
});

function confirmAction(): void {
    const action = confirm.value;

    if (action === 'hold' || action === 'cancel' || action === 'reopen') {
        reason.post(`/app/work-orders/${props.order.ulid}/${action}`, { onSuccess: () => { reason.reset(); confirm.value = null; } });

        return;
    }

    if (action === 'return' || action === 'close') {
        reason.post(`/app/work-orders/${props.order.ulid}/${action === 'return' ? 'return' : 'close'}`, { onSuccess: () => { confirm.value = null; } });
    }
}
</script>

<template>
    <Head :title="order.number" />
    <header class="overflow-hidden rounded-2xl bg-surface shadow-sm ring-1 ring-line">
        <div class="h-1.5 bg-brand" />
        <div class="p-5">
            <Link class="text-sm font-semibold text-brand" href="/app/work-orders">Work orders</Link>
            <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">{{ order.number }}</p>
                    <h1 class="mt-1 text-2xl font-semibold text-ink">{{ order.title }}</h1>
                    <span class="mt-2 block h-1 w-12 rounded-full bg-accent" />
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <StatusBadge :status="order.status" />
                    <Link v-if="abilities.update && order.status !== 'completed' && order.status !== 'canceled'" :href="`/app/work-orders/${order.ulid}/edit`"><Button variant="ghost">Edit</Button></Link>
                </div>
            </div>
            <dl class="mt-5 grid gap-px overflow-hidden rounded-xl bg-line sm:grid-cols-2 lg:grid-cols-3">
                <div class="bg-canvas px-4 py-3">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Customer</dt>
                    <dd class="mt-1 text-sm font-semibold text-ink">{{ order.customer || 'No customer' }}</dd>
                </div>
                <div class="bg-canvas px-4 py-3">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Location</dt>
                    <dd class="mt-1 text-sm font-semibold text-ink">{{ order.location || 'No location' }}</dd>
                </div>
                <div class="bg-canvas px-4 py-3">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Type</dt>
                    <dd class="mt-1 text-sm font-semibold text-ink">{{ order.type || 'No type' }}</dd>
                </div>
                <div class="bg-canvas px-4 py-3">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Priority</dt>
                    <dd class="mt-1 text-sm font-semibold text-ink">{{ order.priority || 'No priority' }}</dd>
                </div>
                <div class="bg-canvas px-4 py-3">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Technician</dt>
                    <dd class="mt-1 text-sm font-semibold text-ink">{{ crewLabel }}</dd>
                </div>
                <div class="bg-canvas px-4 py-3">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Schedule</dt>
                    <dd class="mt-1 text-sm font-semibold text-ink">{{ schedule.date }}</dd>
                    <dd v-if="schedule.time" class="text-sm text-muted">{{ schedule.time }}</dd>
                </div>
            </dl>
        </div>
    </header>
    <p v-if="pendingHere > 0" class="mt-4 rounded-xl bg-accent px-4 py-3 text-sm font-semibold text-brand">{{ pendingHere }} change{{ pendingHere === 1 ? '' : 's' }} saved on this phone.</p>
    <p v-if="deviceMessage" class="mt-3 text-sm font-semibold text-brand">{{ deviceMessage }}</p>
    <ul v-if="pendingItems.length > 0" class="mt-2 space-y-1 text-sm text-brand/70">
        <li v-for="item in pendingItems" :key="item.client_uuid">{{ label(item.type) }} · Waiting to sync</li>
    </ul>

    <section v-if="hasWorkflow" class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface px-5 py-4 shadow-sm ring-1 ring-line">
        <p class="text-sm font-semibold text-ink">{{ workflowHint }}</p>
        <div class="flex flex-wrap gap-2">
            <form v-if="canStart" @submit.prevent="router.post(`/app/work-orders/${order.ulid}/start`)"><Button type="submit">{{ order.status === 'on_hold' ? 'Resume' : 'Start' }}</Button></form>
            <Button v-if="canHold" variant="ghost" type="button" @click="confirm = 'hold'">Hold</Button>
            <Button v-if="canCancel" variant="danger" type="button" @click="confirm = 'cancel'">Cancel</Button>
            <Button v-if="canReopen" variant="ghost" type="button" @click="confirm = 'reopen'">Reopen</Button>
        </div>
    </section>

    <nav class="mt-4 flex gap-1 overflow-x-auto border-b border-line" role="tablist" aria-label="Job sections">
        <button v-for="item in tabs" :key="item.id" type="button" role="tab" class="min-h-11 shrink-0 border-b-2 px-4 text-sm font-semibold" :class="tab === item.id ? 'border-accent text-brand' : 'border-transparent text-muted hover:text-ink'" :aria-selected="tab === item.id" @click="tab = item.id">{{ item.label }}</button>
    </nav>

    <SectionError class="mt-6">
        <div v-if="tab === 'overview'" class="grid gap-4" :class="showRail ? 'xl:grid-cols-[minmax(0,1fr)_22rem]' : ''">
            <section class="rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line">
                <h2 class="font-semibold text-ink">Details</h2>
                <p v-if="order.description" class="mt-3 max-w-2xl text-sm leading-6 text-ink">{{ order.description }}</p>
                <p v-else class="mt-3 text-sm text-muted">No description yet.</p>
                <h3 class="mt-5 text-xs font-semibold uppercase tracking-wide text-muted">Equipment</h3>
                <ul class="mt-2 space-y-2">
                    <li v-for="unit in order.units" :key="unit.ulid" class="rounded-lg bg-canvas px-3 py-2 text-sm font-semibold text-ink">{{ unit.label }}</li>
                    <li v-if="order.units.length === 0" class="text-sm text-muted">No equipment on this job.</li>
                </ul>
                <p v-if="order.summary" class="mt-5 rounded-xl bg-canvas px-4 py-3 text-sm text-ink">Summary: {{ order.summary }}</p>
                <p v-if="order.cancel_reason" class="mt-3 rounded-xl bg-red-50 px-4 py-3 text-sm text-danger">Canceled: {{ order.cancel_reason }}</p>
            </section>
            <div v-if="showRail" class="space-y-4">
                <form v-if="showComplete" class="rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line" @submit.prevent="complete.post(`/app/work-orders/${order.ulid}/complete`)">
                    <h2 class="font-semibold text-ink">Complete</h2>
                    <div class="mt-4 space-y-3">
                        <FormErrors :errors="complete.errors" />
                        <Textarea id="completion_summary" v-model="complete.completion_summary" label="Summary" :error="complete.errors.completion_summary" />
                        <label class="flex min-h-11 items-center gap-2 text-sm text-ink"><input v-model="complete.failure_found" class="size-4 rounded border-line text-brand" type="checkbox"> A failure was found</label>
                        <Select id="recommended_next_action" v-model="complete.recommended_next_action" label="Next action" :options="actions.map((row) => ({ value: row.slug, label: row.name }))" :error="complete.errors.recommended_next_action" />
                        <p v-if="complete.errors.checklist" class="text-sm text-danger">{{ complete.errors.checklist }}</p>
                        <p v-if="complete.errors.status" class="text-sm text-danger">{{ complete.errors.status }}</p>
                        <p v-if="order.status === 'pending' || order.status === 'assigned'" class="text-sm text-muted">Start the job before completing it.</p>
                        <Button type="submit" :disabled="complete.processing || order.status !== 'in_progress'">Complete</Button>
                    </div>
                </form>
                <div v-if="order.status === 'completed'" class="space-y-3 rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line">
                    <h2 class="font-semibold text-ink">Next step</h2>
                    <p v-if="order.next_action" class="text-sm text-muted">Suggested: {{ order.next_action.replaceAll('_', ' ') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <form v-if="abilities.quote" @submit.prevent="router.post('/app/quotes', { mode: 'job', work_order_ulid: order.ulid })"><Button type="submit">Create quote</Button></form>
                        <Button v-if="abilities.return" type="button" @click="confirm = 'return'">Schedule return visit</Button>
                        <Button v-if="abilities.close" variant="ghost" type="button" @click="confirm = 'close'">Close</Button>
                        <Link v-if="order.project" class="inline-flex h-9 items-center rounded-lg bg-brand px-3 text-xs font-semibold text-white" :href="`/app/projects/${order.project.ulid}`">Open {{ order.project.number }}</Link>
                        <form v-else-if="page.props.auth.can.includes('projects.create')" @submit.prevent="router.post(`/app/work-orders/${order.ulid}/project`)"><Button type="submit">Convert to project</Button></form>
                    </div>
                    <form v-if="abilities.quote" class="flex flex-wrap items-end gap-2 border-t border-line pt-3" @submit.prevent="replacement.transform((data) => ({ mode: 'replacement', work_order_ulid: order.ulid, unit_price_cents: Number(data.unit_price_cents) })).post('/app/quotes')">
                        <Input id="replacement_price" v-model.number="replacement.unit_price_cents" type="number" label="Replacement price (cents)" :error="replacement.errors.unit_price_cents" />
                        <Button type="submit" :disabled="replacement.processing">Quote replacement</Button>
                    </form>
                </div>
                <form v-if="canAssign" class="rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line" @submit.prevent="assign.post(`/app/work-orders/${order.ulid}/assign`)">
                    <h2 class="font-semibold text-ink">Assign</h2>
                    <p class="mt-2 text-sm text-muted">{{ order.technicians.length ? `Assigned to ${crewLabel}.` : 'No technician is assigned yet.' }}</p>
                    <div class="mt-4 space-y-3">
                        <FormErrors :errors="assign.errors" />
                        <Select id="technician_ulid" v-model="assign.technician_ulid" label="Technician" :error="assign.errors.technician_ulid" :options="[{ value: '', label: 'Choose' }, ...technicians.map((row) => ({ value: row.ulid, label: row.name }))]" />
                        <Input id="assign_start" v-model="assign.scheduled_start_at" type="datetime-local" label="Starts" :error="assign.errors.scheduled_start_at" />
                        <Input id="assign_end" v-model="assign.scheduled_end_at" type="datetime-local" label="Ends" :error="assign.errors.scheduled_end_at" />
                        <Button type="submit" :disabled="assign.processing">Assign</Button>
                    </div>
                </form>
            </div>
        </div>

        <div v-else-if="tab === 'checklist'" class="space-y-6">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-ink">Checklist</h2>
                    <p class="mt-1 text-sm text-muted">{{ checklistCount.total === 0 ? 'This job has no checklist.' : `${checklistCount.done} of ${checklistCount.total} done` }}</p>
                </div>
            </div>
            <section v-for="list in order.checklists" :key="list.name" class="space-y-3">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-muted">{{ list.name }}</h3>
                <article v-for="item in list.items" :key="item.ulid" class="rounded-xl bg-surface p-4 shadow-sm ring-1 ring-line">
                    <div class="flex items-start justify-between gap-3">
                        <p class="font-semibold text-ink">{{ item.label }}</p>
                        <p class="shrink-0 text-xs font-semibold uppercase tracking-wide" :class="item.done ? 'text-success' : 'text-muted'">{{ item.done ? 'Done' : 'Open' }}</p>
                    </div>
                    <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-muted">{{ item.required ? 'Required' : 'Optional' }}</p>
                    <form v-if="abilities.checklist && item.type === 'check'" class="mt-3" @submit.prevent="saveChecklist(item, 'check')">
                        <FormErrors :errors="checklist.errors" />
                        <Button type="submit" :disabled="checklist.processing || item.done">{{ item.done ? 'Checked' : 'Mark done' }}</Button>
                    </form>
                    <form v-else-if="abilities.checklist && item.type === 'number'" class="mt-3 space-y-3" @submit.prevent="saveChecklist(item, 'number')">
                        <Input :id="`number-${item.ulid}`" v-model="checklist.value_number" label="Reading" :error="checklist.errors.value_number" />
                        <Button type="submit" :disabled="checklist.processing">Save reading</Button>
                    </form>
                    <form v-else-if="abilities.checklist && item.type === 'text'" class="mt-3 space-y-3" @submit.prevent="saveChecklist(item, 'text')">
                        <Textarea :id="`text-${item.ulid}`" v-model="checklist.value_text" label="Answer" :error="checklist.errors.value_text" />
                        <Button type="submit" :disabled="checklist.processing">Save answer</Button>
                    </form>
                    <form v-else-if="abilities.file && item.type === 'photo_required'" class="mt-3 space-y-3" @submit.prevent="saveFile">
                        <FormErrors :errors="upload.errors" />
                        <input :id="`photo-${item.ulid}`" class="block text-sm" type="file" accept="image/*" capture="environment" @change="chooseFile($event, item.ulid)">
                        <p v-if="upload.errors.file" class="text-sm text-red-700">{{ upload.errors.file }}</p>
                        <Button type="submit" :disabled="upload.processing || !upload.file">Upload photo</Button>
                    </form>
                    <div v-else-if="item.type === 'signature_required'" class="mt-3 space-y-2">
                        <p v-if="item.signer_name" class="text-sm text-muted">Signed by {{ item.signer_name }}</p>
                        <Button v-if="abilities.file" type="button" variant="ghost" @click="signature.checklist_item_ulid = item.ulid; tab = 'files'">Sign on the Files tab</Button>
                    </div>
                    <p v-else class="mt-2 text-sm text-muted">{{ item.value_text || item.value_number || (item.value_check ? 'Checked' : 'Waiting') }}</p>
                </article>
            </section>
        </div>

        <div v-else-if="tab === 'time'" class="grid gap-4 xl:grid-cols-2">
            <p v-if="entries_locked" class="text-sm text-muted xl:col-span-2">This job is on an issued invoice. New rows must be adjustments.</p>
            <section class="rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line">
                <h2 class="font-semibold text-ink">Labor</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full min-w-[28rem] text-left text-sm">
                        <thead class="text-xs font-semibold uppercase tracking-wide text-muted">
                            <tr class="border-b border-line">
                                <th class="py-2 pr-3 font-semibold">Time</th>
                                <th class="py-2 pr-3 font-semibold">Technician</th>
                                <th class="py-2 pr-3 font-semibold">Rate</th>
                                <th class="py-2 font-semibold">Billing</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in order.labor" :key="row.ulid" class="border-b border-line last:border-0">
                                <td class="py-2 pr-3 font-semibold text-ink">{{ row.minutes }} min</td>
                                <td class="py-2 pr-3 text-ink">{{ row.technician }}</td>
                                <td class="py-2 pr-3 text-ink">{{ money(row.hourly_rate_cents) }}/hour</td>
                                <td class="py-2 text-ink">{{ row.billable ? 'Billable' : 'Not billable' }}<span v-if="row.description" class="block text-muted">{{ row.description }}</span></td>
                            </tr>
                            <tr v-if="order.labor.length === 0"><td class="py-3 text-muted" colspan="4">No time recorded.</td></tr>
                        </tbody>
                    </table>
                </div>
                <form v-if="abilities.entry" class="mt-4 space-y-3 border-t border-line pt-4" @submit.prevent="saveLabor">
                    <FormErrors :errors="labor.errors" />
                    <Select id="labor_technician" v-model="labor.technician_ulid" label="Technician" :options="technicians.map((row) => ({ value: row.ulid, label: row.name }))" :error="labor.errors.technician_ulid" />
                    <Input id="labor_minutes" v-model="labor.minutes" label="Minutes" :error="labor.errors.minutes" />
                    <div class="flex items-center justify-between gap-3 rounded-xl bg-canvas px-3 py-2">
                        <p class="text-2xl font-semibold tabular-nums text-ink">{{ timerLabel }}</p>
                        <Button type="button" variant="ghost" @click="toggleTimer">{{ timerOn ? 'Stop timer' : 'Start timer' }}</Button>
                    </div>
                    <Input id="labor_description" v-model="labor.description" label="Description" :error="labor.errors.description" />
                    <label class="flex min-h-11 items-center gap-2 text-sm text-ink"><input v-model="labor.billable" class="size-4 rounded border-line text-brand" type="checkbox"> Billable</label>
                    <Select v-if="entries_locked" id="labor_adjustment" v-model="labor.adjustment_ulid" label="Adjustment of" :options="[{ value: '', label: 'Choose the row to adjust' }, ...order.labor.map((row) => ({ value: row.ulid, label: `${row.minutes} min` }))]" :error="labor.errors.adjustment_ulid" />
                    <Button type="submit" :disabled="labor.processing">Save time</Button>
                </form>
            </section>
            <section class="rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line">
                <h2 class="font-semibold text-ink">Materials</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full min-w-[28rem] text-left text-sm">
                        <thead class="text-xs font-semibold uppercase tracking-wide text-muted">
                            <tr class="border-b border-line">
                                <th class="py-2 pr-3 font-semibold">Item</th>
                                <th class="py-2 pr-3 font-semibold">Qty</th>
                                <th class="py-2 pr-3 font-semibold">Price</th>
                                <th class="py-2 font-semibold">Billing</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in order.materials" :key="row.ulid" class="border-b border-line last:border-0">
                                <td class="py-2 pr-3 font-semibold text-ink">{{ row.description }}</td>
                                <td class="py-2 pr-3 text-ink">{{ row.quantity }}</td>
                                <td class="py-2 pr-3 text-ink">{{ money(row.unit_price_cents) }}</td>
                                <td class="py-2 text-ink">{{ row.billable ? 'Billable' : 'Not billable' }}</td>
                            </tr>
                            <tr v-if="order.materials.length === 0"><td class="py-3 text-muted" colspan="4">No materials recorded.</td></tr>
                        </tbody>
                    </table>
                </div>
                <form v-if="abilities.entry" class="mt-4 space-y-3 border-t border-line pt-4" @submit.prevent="saveMaterial">
                    <FormErrors :errors="material.errors" />
                    <Input id="material_description" v-model="material.description" label="Description" :error="material.errors.description" />
                    <Input id="material_quantity" v-model="material.quantity" label="Quantity" :error="material.errors.quantity" />
                    <Input id="material_cost" v-model="material.unit_cost_cents" label="Unit cost (cents)" :error="material.errors.unit_cost_cents" />
                    <Input id="material_price" v-model="material.unit_price_cents" label="Unit price (cents, optional)" :error="material.errors.unit_price_cents" />
                    <label class="flex min-h-11 items-center gap-2 text-sm text-ink"><input v-model="material.billable" class="size-4 rounded border-line text-brand" type="checkbox"> Billable</label>
                    <Select v-if="entries_locked" id="material_adjustment" v-model="material.adjustment_ulid" label="Adjustment of" :options="[{ value: '', label: 'Choose the row to adjust' }, ...order.materials.map((row) => ({ value: row.ulid, label: row.description }))]" :error="material.errors.adjustment_ulid" />
                    <Button type="submit" :disabled="material.processing">Save material</Button>
                </form>
            </section>
        </div>

        <div v-else-if="tab === 'notes'" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <section class="rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line">
                <h2 class="font-semibold text-ink">Notes</h2>
                <ul class="mt-4 space-y-3">
                    <li v-for="(row, index) in order.notes" :key="index" class="rounded-xl bg-canvas px-4 py-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ row.visibility }} <span class="font-medium normal-case tracking-normal">{{ row.at }}</span></p>
                        <p class="mt-1 text-sm text-ink">{{ row.body }}</p>
                    </li>
                    <li v-if="order.notes.length === 0" class="text-sm text-muted">No notes yet.</li>
                </ul>
            </section>
            <form v-if="abilities.note" class="h-fit space-y-3 rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line" @submit.prevent="saveNote">
                <h2 class="font-semibold text-ink">Add a note</h2>
                <FormErrors :errors="note.errors" />
                <Textarea id="note_body" v-model="note.body" label="Note" :error="note.errors.body" />
                <Select id="note_visibility" v-model="note.visibility" label="Who can see it" :options="[{ value: 'internal', label: 'Internal' }, { value: 'customer', label: 'Customer' }]" :error="note.errors.visibility" />
                <Button type="submit" :disabled="note.processing">Save note</Button>
            </form>
        </div>

        <div v-else-if="tab === 'files'" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <section class="rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line">
                <h2 class="font-semibold text-ink">Files</h2>
                <ul class="mt-4 divide-y divide-line">
                    <li v-for="file in order.files" :key="file.ulid" class="flex flex-wrap items-baseline justify-between gap-2 py-3 text-sm">
                        <a class="font-semibold text-brand" :href="`/app/work-orders/${order.ulid}/files/${file.ulid}`">{{ file.name }}</a>
                        <span class="text-muted">{{ file.kind }}<template v-if="file.signer_name"> · {{ file.signer_name }} · {{ file.signed_at }}</template></span>
                    </li>
                    <li v-if="order.files.length === 0" class="py-3 text-sm text-muted">No files yet.</li>
                </ul>
            </section>
            <div v-if="abilities.file" class="space-y-4">
                <form class="space-y-3 rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line" @submit.prevent="saveFile">
                    <h2 class="font-semibold text-ink">Upload</h2>
                    <FormErrors :errors="upload.errors" />
                    <input id="job_file" class="block w-full text-sm" type="file" accept="image/*,.pdf" capture="environment" @change="chooseFile">
                    <p v-if="upload.errors.file" class="text-sm text-red-700">{{ upload.errors.file }}</p>
                    <Button type="submit" :disabled="upload.processing || !upload.file">Upload file</Button>
                </form>
                <form class="space-y-3 rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line" @submit.prevent="saveSignature(signature.checklist_item_ulid)">
                    <h2 class="font-semibold text-ink">Signature</h2>
                    <FormErrors :errors="signature.errors" />
                    <Input id="signer_name" v-model="signature.signer_name" label="Signer name" :error="signature.errors.signer_name" />
                    <Select id="signature_item" v-model="signature.checklist_item_ulid" label="Checklist item" :options="[{ value: '', label: 'Job signature' }, ...order.checklists.flatMap((list) => list.items.filter((item) => item.type === 'signature_required').map((item) => ({ value: item.ulid, label: item.label })))]" />
                    <SignaturePad ref="pad" />
                    <p v-if="signature.errors.file" class="text-sm text-red-700">{{ signature.errors.file }}</p>
                    <Button type="submit" :disabled="signature.processing">Save signature</Button>
                </form>
            </div>
        </div>

        <div v-else-if="tab === 'commercial'" class="grid gap-4 lg:grid-cols-2">
            <section class="rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line">
                <h2 class="font-semibold text-ink">Quotes</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    <li v-for="quote in order.quotes" :key="quote.ulid" class="flex flex-wrap items-baseline justify-between gap-2 py-3">
                        <Link class="font-semibold text-brand" :href="`/app/quotes/${quote.ulid}`">{{ quote.number }}</Link>
                        <span class="text-ink">{{ label(quote.status) }} · {{ money(quote.total_cents) }}</span>
                    </li>
                    <li v-if="order.quotes.length === 0" class="py-3 text-muted">No quotes yet.</li>
                </ul>
            </section>
            <section class="rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line">
                <h2 class="font-semibold text-ink">Invoices</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    <li v-for="invoice in order.invoices" :key="invoice.ulid" class="flex flex-wrap items-baseline justify-between gap-2 py-3">
                        <Link class="font-semibold text-brand" :href="`/app/invoices/${invoice.ulid}`">{{ invoice.number }}</Link>
                        <span class="text-ink">{{ label(invoice.status) }} · {{ money(invoice.total_cents) }}</span>
                    </li>
                    <li v-if="order.invoices.length === 0" class="py-3 text-muted">No invoices yet.</li>
                </ul>
            </section>
        </div>

        <div v-else class="rounded-2xl bg-surface p-5 shadow-sm ring-1 ring-line">
            <h2 class="font-semibold text-ink">History</h2>
            <ol v-if="order.history.length > 0" class="mt-4">
                <li v-for="(event, index) in order.history" :key="index" class="relative border-l border-line py-3 pl-5 text-sm">
                    <span class="absolute top-4 -left-1 size-2 rounded-full bg-accent" />
                    <p class="font-semibold text-ink">{{ label(event.from ?? 'new') }} → {{ label(event.to) }}</p>
                    <p v-if="event.reason" class="mt-1 text-ink">{{ event.reason }}</p>
                    <p class="mt-1 text-xs text-muted">{{ event.at }}</p>
                </li>
            </ol>
            <p v-else class="mt-3 text-sm text-muted">No status changes yet.</p>
        </div>
    </SectionError>

    <ConfirmDialog
        :open="confirm !== null"
        :title="confirm === 'cancel' ? 'Cancel this job?' : 'Confirm'"
        :body="confirm === 'cancel' ? 'The job will be canceled. Nothing already recorded is deleted.' : 'Save this change?'"
        @close="confirm = null"
        @confirm="confirmAction"
    >
        <form v-if="confirm === 'hold' || confirm === 'cancel' || confirm === 'reopen'" class="space-y-3" @submit.prevent="confirmAction">
            <Input id="reason" v-model="reason.reason" label="Reason" :error="reason.errors.reason" />
            <FormErrors :errors="reason.errors" />
        </form>
    </ConfirmDialog>
</template>
