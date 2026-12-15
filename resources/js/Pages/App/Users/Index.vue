<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import Input from '@/Components/ui/Input.vue';
import Select from '@/Components/ui/Select.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { Paginated } from '@/types';

const props = defineProps<{
    users: Paginated<{ ulid: string; name: string; email: string; status: string; role: string | null }>;
    invitations: Array<{ ulid: string; email: string; role: string; expires_at: string | null; delivery_status: string; delivery_error: string | null }>;
    revoked_invitations: Array<{ ulid: string; email: string; role: string; expires_at: string | null; delivery_status: string; delivery_error: string | null }>;
    roles: string[];
    filters: { search: string };
}>();

const page = usePage();
const invite = useForm({ email: '', role: props.roles[0] ?? 'technician' });
const editor = useForm({ role: '', status: 'active' });
const editing = ref<string | null>(null);
const technician = useForm({ phone: '', skills: '' });

const columns = [
    { key: 'name', label: 'Name' },
    { key: 'email', label: 'Email' },
    { key: 'role', label: 'Role' },
    { key: 'status', label: 'Status' },
];

function sendInvite(): void {
    invite.post('/app/users/invitations', {
        preserveState: false,
        onSuccess: () => invite.reset('email'),
    });
}

function focusUser(row: { ulid: string; role: string | null; status: string }): void {
    if (editing.value === row.ulid) {
        return;
    }

    editing.value = row.ulid;
    editor.role = row.role ?? '';
    editor.status = row.status;
}

function saveUser(row: { ulid: string; role: string | null; status: string }): void {
    focusUser(row);
    editor.put(`/app/users/${row.ulid}`);
}

function saveTechnician(ulid: string): void {
    technician.transform((data) => ({
        phone: data.phone,
        skills: data.skills.split(',').map((item) => item.trim()).filter(Boolean),
        availability: { weekdays: '08:00-17:00' },
    })).put(`/app/users/${ulid}/technician`);
}
</script>

<template>
    <Head title="Users" />
    <h1 class="text-2xl font-semibold text-[#0b1b4a]">Users</h1>
    <span class="mt-1 block h-1 w-10 rounded-full bg-[#FCCA14]" />
    <form class="mt-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100" @submit.prevent="sendInvite">
        <div class="border-l-4 border-[#FCCA14] p-4 sm:p-5">
            <div class="grid items-end gap-3 lg:grid-cols-[1fr_220px_auto]">
                <Input id="invite-email" v-model="invite.email" label="Invite email" type="email" placeholder="name@company.com" :error="invite.errors.email" />
                <Select id="invite-role" v-model="invite.role" label="Role" :options="roles.map((role) => ({ value: role, label: role }))" :error="invite.errors.role" />
                <Button class="w-full rounded-xl lg:w-auto" type="submit" :disabled="invite.processing">Send invitation</Button>
            </div>
            <p v-if="page.props.flash.invite_url" class="mt-4 break-all text-sm text-[#0b1b4a]">
                The invitation is queued. It is marked sent only after the mail worker delivers it.
                Accept link:
                <a :href="page.props.flash.invite_url" class="font-semibold text-brand underline">{{ page.props.flash.invite_url }}</a>
            </p>
        </div>
    </form>
    <div class="mt-5">
        <DataTable :columns="columns" :rows="users.data" :search="filters.search" :links="users.links" :total="users.total" search-placeholder="Search" :only="['users', 'filters']">
            <template #cell-name="{ value }">
                <span class="font-semibold">{{ value }}</span>
            </template>
            <template #cell-status="{ value }">
                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize" :class="value === 'active' ? 'bg-[#FCCA14] text-[#0b1b4a]' : 'bg-slate-100 text-slate-600'">{{ value }}</span>
            </template>
            <template #actions="{ row }">
                <form class="flex flex-wrap justify-end gap-2" @submit.prevent="saveUser({ ulid: String(row.ulid), role: row.role ? String(row.role) : null, status: String(row.status) })">
                    <select class="h-9 rounded-lg border border-slate-200 bg-white px-2 text-sm capitalize" :value="editing === row.ulid ? editor.role : String(row.role ?? '')" @focus="focusUser({ ulid: String(row.ulid), role: row.role ? String(row.role) : null, status: String(row.status) })" @change="editor.role = ($event.target as HTMLSelectElement).value">
                        <option v-for="role in roles" :key="role" :value="role">{{ role }}</option>
                    </select>
                    <select class="h-9 rounded-lg border border-slate-200 bg-white px-2 text-sm" :value="editing === row.ulid ? editor.status : String(row.status)" @focus="focusUser({ ulid: String(row.ulid), role: row.role ? String(row.role) : null, status: String(row.status) })" @change="editor.status = ($event.target as HTMLSelectElement).value">
                        <option value="active">active</option>
                        <option value="disabled">disabled</option>
                    </select>
                    <Button type="submit" class="rounded-lg px-3">Save</Button>
                    <Button v-if="row.role === 'technician'" type="button" variant="ghost" @click="saveTechnician(String(row.ulid))">Save tech profile</Button>
                </form>
            </template>
        </DataTable>
    </div>
    <div v-if="users.data.some((user) => user.role === 'technician')" class="mt-4 grid gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100 sm:grid-cols-2">
        <Input id="tech-phone" v-model="technician.phone" label="Technician phone" />
        <Input id="tech-skills" v-model="technician.skills" label="Skills, comma separated" />
    </div>
    <h2 class="mt-8 text-lg font-semibold text-[#0b1b4a]">Open invitations</h2>
    <ul class="mt-3 divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
        <li v-if="invitations.length === 0" class="px-4 py-6 text-sm text-slate-500">No open invitations.</li>
        <li v-for="invitation in invitations" :key="invitation.ulid" class="flex flex-col gap-2 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
            <span>{{ invitation.email }} · {{ invitation.role }} · {{ invitation.delivery_status === 'failed' ? 'Email could not be sent. Resend.' : invitation.delivery_status === 'sent' ? 'Sent' : 'Queued' }}</span>
            <span class="flex gap-3">
                <button type="button" class="font-semibold text-brand" @click="router.post(`/app/invitations/${invitation.ulid}/resend`, {}, { preserveState: false })">Resend</button>
                <button type="button" class="font-semibold text-red-700" @click="router.delete(`/app/invitations/${invitation.ulid}`, { preserveState: false })">Revoke</button>
            </span>
        </li>
    </ul>
    <h2 class="mt-8 text-lg font-semibold text-[#0b1b4a]">Revoked invitations</h2>
    <ul class="mt-3 divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
        <li v-if="revoked_invitations.length === 0" class="px-4 py-6 text-sm text-slate-500">No revoked invitations.</li>
        <li v-for="invitation in revoked_invitations" :key="invitation.ulid" class="flex flex-col gap-2 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
            <span>{{ invitation.email }} · {{ invitation.role }} · {{ invitation.delivery_status === 'failed' ? 'Email could not be sent. Resend.' : invitation.delivery_status === 'sent' ? 'Sent' : 'Queued' }}</span>
            <button type="button" class="font-semibold text-brand" @click="router.post(`/app/invitations/${invitation.ulid}/resend`, {}, { preserveState: false })">Resend</button>
        </li>
    </ul>
</template>
