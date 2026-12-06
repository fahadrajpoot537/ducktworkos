<script lang="ts">
import AuthLayout from '@/Layouts/AuthLayout.vue';

export default { layout: AuthLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({ email: '', password: '' });
</script>

<template>
    <Head title="Platform sign in" />
    <h1 class="text-2xl font-semibold text-ink">Platform admin</h1>
    <p class="mt-2 text-sm text-muted">Super Admin accounts only. Two-factor authentication is required.</p>
    <form class="mt-8 space-y-4" @submit.prevent="form.post('/admin/login')">
        <Input id="email" v-model="form.email" label="Email" type="email" :error="form.errors.email" />
        <Input id="password" v-model="form.password" label="Password" type="password" :error="form.errors.password" />
        <Button type="submit" :disabled="form.processing" class="w-full">Continue</Button>
    </form>
</template>
