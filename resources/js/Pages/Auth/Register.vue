<script lang="ts">
import AuthLayout from '@/Layouts/AuthLayout.vue';

export default { layout: AuthLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({
    company_name: '',
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

function submit(): void {
    form.post('/register');
}
</script>

<template>
    <Head title="Create a company" />
    <h1 class="text-2xl font-semibold text-ink">Create your company</h1>
    <p class="mt-2 text-sm text-muted">You become the first admin. Email verification is required before the workspace opens.</p>
    <form class="mt-8 space-y-4" @submit.prevent="submit">
        <Input id="company_name" v-model="form.company_name" label="Company name" :error="form.errors.company_name" />
        <Input id="name" v-model="form.name" label="Your name" :error="form.errors.name" />
        <Input id="email" v-model="form.email" label="Email" type="email" :error="form.errors.email" />
        <Input id="password" v-model="form.password" label="Password" type="password" :error="form.errors.password" />
        <Input id="password_confirmation" v-model="form.password_confirmation" label="Confirm password" type="password" :error="form.errors.password_confirmation" />
        <Button type="submit" :disabled="form.processing" class="w-full">Create company</Button>
    </form>
    <p class="mt-6 text-sm text-muted">
        Already registered?
        <Link href="/login" prefetch class="text-brand">Sign in</Link>
    </p>
</template>
