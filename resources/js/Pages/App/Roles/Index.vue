<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import PermissionMatrix from '@/Components/ui/PermissionMatrix.vue';
import { Head, useForm } from '@inertiajs/vue3';

defineProps<{
    roles: Array<{ name: string; locked: boolean; permissions: string[] }>;
    catalog: Record<string, string[]>;
    labels?: Record<string, string>;
    group_titles?: Record<string, string>;
}>();

const created = useForm({ name: '', permissions: [] as string[] });

function save(name: string, permissions: string[]): void {
    useForm({ permissions }).put(`/app/roles/${name}`);
}
</script>

<template>
    <Head title="Roles" />
    <h1 class="text-2xl font-semibold text-[#0b1b4a]">Roles</h1>
    <span class="mt-1 block h-1 w-10 rounded-full bg-[#FCCA14]" />
    <p class="mt-2 text-sm text-slate-500">System role names stay locked. Admin keeps every permission.</p>
    <div class="mt-6 space-y-5">
        <form v-for="role in roles" :key="role.name" class="overflow-hidden rounded-2xl bg-[#f7faff] shadow-sm ring-1 ring-slate-100" @submit.prevent="save(role.name, role.permissions)">
            <div class="flex flex-col gap-2 bg-[#011441] px-4 py-3 text-white sm:flex-row sm:items-center sm:justify-between">
                <h2 class="text-base font-semibold capitalize">{{ role.name }}</h2>
                <Button variant="accent" class="rounded-lg" type="submit">Submit</Button>
            </div>
            <div class="p-3 sm:p-4">
                <PermissionMatrix v-model="role.permissions" :groups="catalog" :labels="labels" :group-titles="group_titles" :locked="role.name === 'admin'" />
            </div>
        </form>
    </div>
    <form class="mt-6 overflow-hidden rounded-2xl bg-[#fff9e6] shadow-sm ring-1 ring-[#FCCA14]/60" @submit.prevent="created.post('/app/roles')">
        <div class="flex flex-col gap-3 bg-[#FCCA14] px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="text-base font-semibold text-[#0b1b4a]">Custom role</h2>
            <Button class="rounded-lg" type="submit" :disabled="created.processing">Create role</Button>
        </div>
        <div class="space-y-4 bg-white p-3 sm:p-4">
            <Input id="role-name" v-model="created.name" label="Name" placeholder="Role name" :error="created.errors.name" />
            <PermissionMatrix v-model="created.permissions" :groups="catalog" :labels="labels" :group-titles="group_titles" />
        </div>
    </form>
</template>
