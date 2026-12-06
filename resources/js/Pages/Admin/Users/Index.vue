<script lang="ts">
import AdminLayout from '@/Layouts/AdminLayout.vue';

export default { layout: AdminLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import type { Paginated } from '@/types';

defineProps<{
    users: Paginated<{ ulid: string; name: string; email: string; status: string }>;
}>();

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const columns = [
    { key: 'name', label: 'Name' },
    { key: 'email', label: 'Email' },
    { key: 'status', label: 'Status' },
];
</script>

<template>
    <Head title="Platform users" />
    <h1 class="text-2xl font-semibold text-ink">Platform users</h1>
    <p class="mt-1 max-w-2xl text-sm text-muted">People who can open this area. Two-factor stays on for every super admin.</p>
    <form class="mt-6 grid max-w-xl gap-4 rounded-xl bg-surface p-6 ring-1 ring-line" @submit.prevent="form.post('/admin/users')">
        <Input id="name" v-model="form.name" label="Name" :error="form.errors.name" />
        <Input id="email" v-model="form.email" label="Email" type="email" :error="form.errors.email" />
        <Input id="password" v-model="form.password" label="Password" type="password" :error="form.errors.password" />
        <Input id="password_confirmation" v-model="form.password_confirmation" label="Confirm password" type="password" />
        <Button type="submit" :disabled="form.processing">Add super admin</Button>
    </form>
    <div class="mt-8">
        <DataTable :columns="columns" :rows="users.data">
            <template #actions="{ row }">
                <Button variant="ghost" @click="router.post(`/admin/users/${row.ulid}/deactivate`)">Deactivate</Button>
            </template>
        </DataTable>
    </div>
</template>
