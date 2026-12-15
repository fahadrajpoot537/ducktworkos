<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Badge from '@/Components/ui/Badge.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import Breadcrumbs from '@/Components/ui/Breadcrumbs.vue';
import Button from '@/Components/ui/Button.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import FormErrors from '@/Components/ui/FormErrors.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { Deferred, Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    equipment: {
        ulid: string;
        unit_tag: string | null;
        manufacturer: string;
        model: string | null;
        serial_number: string | null;
        tonnage: string | null;
        refrigerant_type: string | null;
        install_date: string | null;
        warranty_expiry: string | null;
        warranty: string;
        qr_token: string;
        status: string;
        replacement_flag: string;
        project: { ulid: string; number: string } | null;
        reasons: string[];
        dismissed_until: string | null;
        notes: string | null;
        equipment_type_ulid: string | null;
        refrigerant_type_ulid: string | null;
        location: { ulid: string | null; label: string | null };
        customer: { ulid: string | null; name: string | null };
        type: string | null;
    };
    timeline?: { data: Array<{ ulid: string; event_type: string; occurred_at: string | null; summary: string; is_failure: boolean; corrected: boolean }>; next_cursor: string | null };
    files?: Array<{ ulid: string; kind: string; original_name: string; mime: string; size_bytes: number }>;
    contacts?: Array<{ ulid: string; name: string; email: string | null; phone: string | null; primary: boolean }>;
    types?: Array<{ ulid: string; name: string }>;
    refrigerants?: Array<{ ulid: string; name: string }>;
    can_correct?: boolean;
}>();

const page = usePage();
const tab = ref<'overview' | 'history' | 'files' | 'qr'>('overview');
const confirmQr = ref(false);
const can = computed(() => page.props.auth.can);
const form = useForm({
    manufacturer: props.equipment.manufacturer,
    model: props.equipment.model ?? '',
    unit_tag: props.equipment.unit_tag ?? '',
    serial_number: props.equipment.serial_number ?? '',
    tonnage: props.equipment.tonnage ?? '',
    equipment_type_ulid: props.equipment.equipment_type_ulid ?? '',
    refrigerant_type_ulid: props.equipment.refrigerant_type_ulid ?? '',
    refrigerant_type: props.equipment.refrigerant_type ?? '',
    install_date: props.equipment.install_date ?? '',
    warranty_expiry: props.equipment.warranty_expiry ?? '',
    notes: props.equipment.notes ?? '',
    status: props.equipment.status,
});
watch(() => props.equipment.ulid, () => {
    form.manufacturer = props.equipment.manufacturer;
    form.model = props.equipment.model ?? '';
    form.unit_tag = props.equipment.unit_tag ?? '';
    form.serial_number = props.equipment.serial_number ?? '';
    form.tonnage = props.equipment.tonnage ?? '';
    form.equipment_type_ulid = props.equipment.equipment_type_ulid ?? '';
    form.refrigerant_type_ulid = props.equipment.refrigerant_type_ulid ?? '';
    form.install_date = props.equipment.install_date ?? '';
    form.warranty_expiry = props.equipment.warranty_expiry ?? '';
    form.notes = props.equipment.notes ?? '';
    form.status = props.equipment.status;
});
watch(() => props.equipment.status, (status) => {
    form.status = status;
});
const typeOptions = computed(() => [{ value: '', label: 'No type' }, ...(props.types ?? []).map((type) => ({ value: type.ulid, label: type.name }))]);
const refrigerantOptions = computed(() => [{ value: '', label: 'No refrigerant' }, ...(props.refrigerants ?? []).map((type) => ({ value: type.ulid, label: type.name }))]);
const nameplate = useForm({
    manufacturer: props.equipment.manufacturer,
    model: props.equipment.model ?? '',
    serial_number: props.equipment.serial_number ?? '',
    tonnage: props.equipment.tonnage ?? '',
    notes: props.equipment.notes ?? '',
});
const move = useForm({ location_ulid: '', reason: '' });
const reason = useForm({ reason: '' });
const replacement = useForm({ reason: '', manufacturer: props.equipment.manufacturer, model: props.equipment.model ?? '', serial_number: '', unit_tag: props.equipment.unit_tag ?? '' });
const dismissal = useForm({ reason: '', until: '' });
const history = useForm({ event_type: 'note', occurred_at: '', summary: '', is_failure: false, corrects_ulid: '' });
const upload = useForm<{ kind: string; file: File | null }>({ kind: 'photo', file: null });
const fileName = ref('');

function chooseFile(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    upload.file = file;
    fileName.value = file?.name ?? '';
}

function submitFile(): void {
    upload.post(`/app/equipment/${props.equipment.ulid}/files`, { forceFormData: true });
}

function fileHref(ulid: string): string {
    return `/app/equipment/${props.equipment.ulid}/files/${ulid}`;
}

function save(): void {
    if (!can.value.includes('equipment.update')) {
        return;
    }

    form.put(`/app/equipment/${props.equipment.ulid}`);
}

function reload(section: 'timeline' | 'files' | 'contacts'): void {
    router.reload({ only: [section] });
}
</script>

<template>
    <Head :title="equipment.manufacturer" />
    <Breadcrumbs :items="[
        { label: equipment.customer.name ?? 'Customer', href: equipment.customer.ulid ? `/app/customers/${equipment.customer.ulid}` : '/app/customers' },
        { label: equipment.location.label ?? 'Location', href: equipment.location.ulid ? `/app/locations/${equipment.location.ulid}` : '/app/equipment' },
        { label: equipment.unit_tag || equipment.manufacturer },
    ]" />
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold text-ink">{{ equipment.unit_tag || equipment.manufacturer }} {{ equipment.model }}</h1>
        <div class="flex flex-wrap gap-2">
            <Link v-if="can.includes('work-orders.create') && equipment.location.ulid" :href="`/app/work-orders/create?equipment=${equipment.ulid}`"><Button variant="ghost">New job</Button></Link>
            <Badge>{{ equipment.warranty.replaceAll('_', ' ') }}</Badge>
            <StatusBadge :status="equipment.replacement_flag" />
            <Link v-if="equipment.project" class="inline-flex h-9 items-center rounded-lg bg-brand px-3 text-xs font-semibold text-white" :href="`/app/projects/${equipment.project.ulid}`">Open {{ equipment.project.number }}</Link>
            <form v-else-if="equipment.replacement_flag === 'recommended' && can.includes('projects.create')" @submit.prevent="router.post(`/app/equipment/${equipment.ulid}/project`)"><Button type="submit">Convert to replacement proposal</Button></form>
        </div>
    </div>
    <p v-for="line in equipment.reasons" :key="line" class="mt-2 text-sm text-muted">{{ line }}</p>
    <p v-if="equipment.dismissed_until" class="text-sm text-muted">Snoozed until {{ equipment.dismissed_until }}</p>
    <div class="mt-4 flex gap-2 overflow-x-auto">
        <button v-for="item in ['overview', 'history', 'files', 'qr']" :key="item" type="button" class="rounded-lg px-3 py-2 text-sm font-semibold" :class="tab === item ? 'bg-brand text-white' : 'bg-surface text-ink ring-1 ring-line'" @click="tab = item as typeof tab">{{ item }}</button>
    </div>

    <form v-if="tab === 'overview'" class="mt-6 grid gap-4 sm:grid-cols-2" @submit.prevent="save">
        <FormErrors class="sm:col-span-2" :errors="form.errors" />
        <Input id="unit_tag" v-model="form.unit_tag" label="Unit tag" :error="form.errors.unit_tag" />
        <Input id="manufacturer" v-model="form.manufacturer" label="Manufacturer" :error="form.errors.manufacturer" />
        <Input id="model" v-model="form.model" label="Model" :error="form.errors.model" />
        <Input id="serial_number" v-model="form.serial_number" label="Serial number" :error="form.errors.serial_number" />
        <Input id="tonnage" v-model="form.tonnage" label="Tonnage" :error="form.errors.tonnage" />
        <Select id="equipment_type_ulid" v-model="form.equipment_type_ulid" label="Equipment type" :options="typeOptions" :error="form.errors.equipment_type_ulid" />
        <Select id="refrigerant_type_ulid" v-model="form.refrigerant_type_ulid" label="Refrigerant" :options="refrigerantOptions" :error="form.errors.refrigerant_type_ulid" />
        <Select id="status" v-model="form.status" label="Status" :options="[{ value: 'active', label: 'Active' }, { value: 'inactive', label: 'Inactive' }, { value: 'needs_service', label: 'Needs service' }, { value: 'decommissioned', label: 'Decommissioned' }, { value: 'replaced', label: 'Replaced' }, { value: 'retired', label: 'Retired' }]" />
        <Input id="install_date" v-model="form.install_date" label="Install date" type="date" :error="form.errors.install_date" />
        <Input id="warranty_expiry" v-model="form.warranty_expiry" label="Warranty expiry" type="date" :error="form.errors.warranty_expiry" />
        <div v-if="can.includes('equipment.update')" class="sm:col-span-2"><Button type="submit" :disabled="form.processing">Save</Button></div>
    </form>
    <form v-if="tab === 'overview' && can_correct && !can.includes('equipment.update')" class="mt-6 grid gap-4 sm:grid-cols-2" @submit.prevent="nameplate.put(`/app/equipment/${equipment.ulid}/nameplate`)">
        <FormErrors class="sm:col-span-2" :errors="nameplate.errors" />
        <Input id="nameplate_manufacturer" v-model="nameplate.manufacturer" label="Manufacturer" :error="nameplate.errors.manufacturer" />
        <Input id="nameplate_model" v-model="nameplate.model" label="Model" :error="nameplate.errors.model" />
        <Input id="nameplate_serial" v-model="nameplate.serial_number" label="Serial number" :error="nameplate.errors.serial_number" />
        <Input id="nameplate_tonnage" v-model="nameplate.tonnage" label="Tonnage" :error="nameplate.errors.tonnage" />
        <Textarea id="nameplate_notes" v-model="nameplate.notes" label="Notes" :error="nameplate.errors.notes" class="sm:col-span-2" />
        <div class="sm:col-span-2"><Button type="submit" :disabled="nameplate.processing">Save nameplate</Button></div>
    </form>

    <div v-if="tab === 'overview' && can.includes('equipment.move')" class="mt-8 grid gap-3 sm:grid-cols-2">
        <form class="rounded-xl bg-surface p-4 ring-1 ring-line" @submit.prevent="move.post(`/app/equipment/${equipment.ulid}/move`)">
            <FormErrors :errors="move.errors" />
            <Input id="location_ulid" v-model="move.location_ulid" label="Move to location code" :error="move.errors.location_ulid" />
            <Input id="move_reason" v-model="move.reason" label="Reason" :error="move.errors.reason" />
            <Button class="mt-3" type="submit" :disabled="move.processing">Move</Button>
        </form>
        <form v-if="can.includes('equipment.decommission')" class="rounded-xl bg-surface p-4 ring-1 ring-line" @submit.prevent="reason.post(`/app/equipment/${equipment.ulid}/decommission`)">
            <FormErrors :errors="reason.errors" />
            <Input id="decommission_reason" v-model="reason.reason" label="Decommission reason" :error="reason.errors.reason" />
            <Button class="mt-3" variant="danger" type="submit" :disabled="reason.processing">Decommission</Button>
        </form>
        <form v-if="can.includes('equipment.update')" class="rounded-xl bg-surface p-4 ring-1 ring-line" @submit.prevent="reason.post(`/app/equipment/${equipment.ulid}/reactivate`)">
            <Input id="reactivate_reason" v-model="reason.reason" label="Reactivate reason" :error="reason.errors.reason" />
            <Button class="mt-3" type="submit" :disabled="reason.processing">Reactivate</Button>
        </form>
        <form v-if="can.includes('equipment.replace')" class="rounded-xl bg-surface p-4 ring-1 ring-line" @submit.prevent="replacement.post(`/app/equipment/${equipment.ulid}/replace`)">
            <FormErrors :errors="replacement.errors" />
            <Input id="replacement_manufacturer" v-model="replacement.manufacturer" label="New manufacturer" :error="replacement.errors.manufacturer" />
            <Input id="replacement_serial" v-model="replacement.serial_number" label="New serial" :error="replacement.errors.serial_number" />
            <Input id="replacement_reason" v-model="replacement.reason" label="Reason" :error="replacement.errors.reason" />
            <Button class="mt-3" type="submit" :disabled="replacement.processing">Replace unit</Button>
        </form>
        <form v-if="can.includes('equipment.dismiss-flag')" class="rounded-xl bg-surface p-4 ring-1 ring-line" @submit.prevent="dismissal.post(`/app/equipment/${equipment.ulid}/flag`)">
            <FormErrors :errors="dismissal.errors" />
            <Input id="dismiss_reason" v-model="dismissal.reason" label="Why snooze this flag" :error="dismissal.errors.reason" />
            <Input id="dismiss_until" v-model="dismissal.until" label="Until" type="date" :error="dismissal.errors.until" />
            <Button class="mt-3" type="submit" :disabled="dismissal.processing">Snooze flag</Button>
        </form>
    </div>

    <section v-if="tab === 'history'" class="mt-6">
        <SectionError @retry="reload('timeline')">
            <Deferred data="timeline">
                <template #fallback><p class="text-sm text-muted">Loading history…</p></template>
                <form v-if="can.includes('equipment.history.add')" class="mb-4 grid gap-3 rounded-xl bg-surface p-4 ring-1 ring-line" @submit.prevent="history.post(`/app/equipment/${equipment.ulid}/events`)">
                    <FormErrors :errors="history.errors" />
                    <Select id="event_type" v-model="history.event_type" label="Type" :options="['note','visit','repair','maintenance','correction'].map((value) => ({ value, label: value }))" />
                    <Input id="occurred_at" v-model="history.occurred_at" label="When" type="datetime-local" :error="history.errors.occurred_at" />
                    <Input id="summary" v-model="history.summary" label="Summary" :error="history.errors.summary" />
                    <Input v-if="history.event_type === 'correction'" id="corrects_ulid" v-model="history.corrects_ulid" label="Original event code" :error="history.errors.corrects_ulid" />
                    <label class="text-sm"><input v-model="history.is_failure" type="checkbox" class="mr-2">This was a failure</label>
                    <Button type="submit" :disabled="history.processing">Add event</Button>
                </form>
                <p v-if="!timeline?.data.length" class="text-sm text-muted">No service history yet.</p>
                <ol class="space-y-3">
                    <li v-for="event in timeline?.data ?? []" :key="event.ulid" class="rounded-xl bg-surface p-4 ring-1 ring-line">
                        <p class="text-sm font-semibold text-ink">{{ event.event_type }} <span v-if="event.corrected" class="text-muted">corrected</span></p>
                        <p class="text-sm text-ink">{{ event.summary }}</p>
                        <p class="text-xs text-muted">{{ event.occurred_at }}</p>
                    </li>
                </ol>
                <button v-if="timeline?.next_cursor" type="button" class="mt-4 text-sm font-semibold text-brand" @click="router.get(`/app/equipment/${equipment.ulid}`, { cursor: timeline.next_cursor }, { only: ['timeline'], preserveState: true, preserveScroll: true })">Load more</button>
            </Deferred>
        </SectionError>
    </section>

    <section v-if="tab === 'files'" class="mt-6">
        <SectionError @retry="reload('files')">
            <Deferred data="files">
                <template #fallback><p class="text-sm text-muted">Loading files…</p></template>
                <form v-if="can.includes('equipment.files.upload')" class="mb-4 rounded-xl bg-surface p-4 ring-1 ring-line" @submit.prevent="submitFile">
                    <FormErrors :errors="upload.errors" />
                    <Select id="kind" v-model="upload.kind" label="Kind" :options="[{ value: 'photo', label: 'Photo' }, { value: 'document', label: 'Document' }, { value: 'nameplate', label: 'Nameplate' }]" />
                    <label for="equipment-file" class="mt-4 flex cursor-pointer flex-col items-center rounded-xl border border-dashed border-slate-300 bg-white px-4 py-6 text-center hover:border-brand">
                        <input id="equipment-file" class="sr-only" type="file" accept="image/*,.heic,.heif,.avif,.tif,.tiff,.pdf,.txt,.csv,.doc,.docx,.xls,.xlsx,.ppt,.pptx" @change="chooseFile">
                        <span class="inline-flex rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Choose photo or file</span>
                        <span class="mt-3 max-w-full truncate text-sm font-medium text-ink">{{ fileName || 'No file selected' }}</span>
                        <span class="mt-1 max-w-sm text-xs text-muted">Any photo, plus PDF, Word, Excel, PowerPoint, and text.</span>
                    </label>
                    <p v-if="upload.errors.file" class="mt-2 text-sm text-red-700">{{ upload.errors.file }}</p>
                    <Button class="mt-4" type="submit" :disabled="upload.processing || !upload.file">{{ upload.processing ? 'Uploading…' : 'Upload' }}</Button>
                </form>
                <p v-if="!files?.length" class="text-sm text-muted">No files yet.</p>
                <ul class="space-y-3">
                    <li v-for="file in files ?? []" :key="file.ulid" class="flex flex-wrap items-center gap-3 rounded-xl bg-surface p-3 ring-1 ring-line">
                        <a v-if="file.mime.startsWith('image/')" :href="fileHref(file.ulid)" target="_blank" rel="noopener" class="shrink-0">
                            <img :src="`${fileHref(file.ulid)}/thumbnail`" :alt="file.original_name" class="h-16 w-16 rounded-lg object-cover ring-1 ring-line" loading="lazy">
                        </a>
                        <span v-else class="shrink-0 rounded-lg bg-canvas px-2 py-1 text-xs font-semibold uppercase text-muted">{{ file.kind }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-ink">{{ file.original_name }}</p>
                            <div class="mt-1 flex gap-3">
                                <a :href="fileHref(file.ulid)" target="_blank" rel="noopener" class="text-sm font-semibold text-brand">Open</a>
                                <a :href="`${fileHref(file.ulid)}?download=1`" class="text-sm font-semibold text-brand">Download</a>
                                <button v-if="can.includes('equipment.files.delete')" type="button" class="text-sm font-semibold text-red-700" @click="router.delete(`/app/equipment/${equipment.ulid}/files/${file.ulid}`)">Delete</button>
                            </div>
                        </div>
                    </li>
                </ul>
            </Deferred>
        </SectionError>
    </section>

    <section v-if="tab === 'qr'" class="mt-6">
        <img :src="`/app/equipment/${equipment.ulid}/qr`" alt="QR label" class="h-48 w-48 bg-white p-2" width="192" height="192">
        <p class="mt-2 font-mono text-xs text-muted">{{ equipment.qr_token.slice(0, 8) }}</p>
        <Button v-if="can.includes('equipment.regenerate-qr')" class="mt-4" variant="danger" @click="confirmQr = true">Regenerate QR</Button>
        <ConfirmDialog :open="confirmQr" title="Regenerate this QR code?" body="The printed code stops working immediately." @close="confirmQr = false" @confirm="router.post(`/app/equipment/${equipment.ulid}/qr`)" />
    </section>
</template>
