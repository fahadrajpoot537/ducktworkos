<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import Input from '@/Components/ui/Input.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { Paginated } from '@/types';

defineProps<{
    technicians: Paginated<{
        ulid: string;
        name: string;
        email: string | null;
        phone: string | null;
        employee_code: string | null;
        status: string;
    }>;
    filters: { search: string; status: string };
    logins: Array<{ ulid: string; name: string; email: string }>;
}>();

const page = usePage();
const can = computed(() => page.props.auth.can);
const form = useForm({
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    employee_code: '',
    hired_at: '',
    notes: '',
    active: true,
    user_ulid: '',
    status: '',
    skills: [] as Array<{ skill: string; proficiency: number }>,
});

const columns = [
    { key: 'name', label: 'Name' },
    { key: 'email', label: 'Email' },
    { key: 'employee_code', label: 'Code' },
    { key: 'status', label: 'Status' },
];
</script>

<template>
    <Head title="Technicians" />
    <PageHeader title="Technicians" description="Add each person who goes out on jobs. An email sends an invitation so they can create a password and sign in. Link an existing login only when they already have one. An active technician uses one billable seat." />
    <form v-if="can.includes('technicians.create') || can.includes('technicians.manage')" class="mt-5 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100 sm:p-5" @submit.prevent="form.post('/app/technicians')">
        <div class="mb-4 flex items-center justify-between">
            <h2 class="text-base font-semibold text-[#0b1b4a]">Add Technician</h2>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <Input id="first_name" v-model="form.first_name" label="First name" placeholder="John" :error="form.errors.first_name" />
            <Input id="last_name" v-model="form.last_name" label="Last name" placeholder="Doe" :error="form.errors.last_name" />
            <div class="sm:col-span-2">
                <Input id="email" v-model="form.email" label="Email" placeholder="john.doe@company.com" :error="form.errors.email">
                    <template #icon><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><rect x="3" y="5" width="18" height="14" rx="2" /><path d="M3 7l9 7 9-7" /></svg></template>
                </Input>
            </div>
            <Input id="phone" v-model="form.phone" label="Phone" placeholder="+1 (555) 123-4567" :error="form.errors.phone">
                <template #icon><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M7 3h3l1.5 4-2 1.5a12 12 0 0 0 6 6L17 13l4 1.5V18a2 2 0 0 1-2 2A15 15 0 0 1 4 5a2 2 0 0 1 2-2z" /></svg></template>
            </Input>
            <Input id="employee_code" v-model="form.employee_code" label="Employee code" placeholder="EMP001" :error="form.errors.employee_code" />
            <label class="text-sm sm:col-span-2">
                <span class="font-semibold text-[#0b1b4a]">Linked login</span>
                <select id="user_ulid" v-model="form.user_ulid" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
                    <option value="">No login</option>
                    <option v-for="login in logins" :key="login.ulid" :value="login.ulid">{{ login.name }}</option>
                </select>
                <p v-if="form.errors.user_ulid" class="mt-1 text-sm text-red-700">{{ form.errors.user_ulid }}</p>
            </label>
            <p v-if="form.errors.status" class="text-sm text-red-700 sm:col-span-2">{{ form.errors.status }}</p>
            <p v-if="page.props.flash.invite_url" class="break-all text-sm text-[#0b1b4a] sm:col-span-2">
                Invitation link:
                <a :href="String(page.props.flash.invite_url)" class="font-semibold text-brand underline">{{ page.props.flash.invite_url }}</a>
            </p>
            <label class="flex items-center gap-2 text-sm text-[#0b1b4a] sm:col-span-2"><input v-model="form.active" type="checkbox" class="size-4 rounded border-slate-300 text-brand"> Counts as a billable seat</label>
        </div>
        <Button class="mt-4 w-full rounded-xl" type="submit" :disabled="form.processing">Add technician</Button>
    </form>
    <div class="mt-5">
        <DataTable :columns="columns" :rows="technicians.data" :links="technicians.links" :total="technicians.total" :search="filters.search" search-placeholder="Search technicians..." :params="{ status: filters.status }" :only="['technicians', 'filters']">
            <template #filters>
                <select class="h-10 rounded-xl border border-slate-200 bg-white px-3 text-sm" :value="filters.status" @change="router.get('/app/technicians', { search: filters.search, status: ($event.target as HTMLSelectElement).value }, { preserveState: true, preserveScroll: true, only: ['technicians', 'filters'] })">
                    <option value="">All status</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </template>
            <template #cell-name="{ value }">
                <span class="flex items-center gap-2 font-semibold">
                    <span class="inline-flex size-8 items-center justify-center rounded-full bg-[#e8eefc] text-xs text-[#0b1b4a]">{{ String(value).slice(0, 1) }}</span>
                    {{ value }}
                </span>
            </template>
            <template #cell-status="{ value }">
                <StatusBadge :status="String(value)" />
            </template>
            <template #actions="{ row }">
                <Link :href="`/app/technicians/${String(row.ulid)}`" class="inline-flex size-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100" aria-label="Open technician">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M4 20h4l10-10-4-4L4 16v4z" /><path d="M13 7l4 4" /></svg>
                </Link>
            </template>
        </DataTable>
    </div>
</template>
