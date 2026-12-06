<script lang="ts">
import AuthLayout from '@/Layouts/AuthLayout.vue';

export default { layout: AuthLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit(): void {
    form.post('/login', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <Head title="Sign in" />
    <h1 class="text-2xl font-semibold text-ink">Sign in</h1>
    <p class="mt-2 text-sm text-muted">Use the workspace for your HVAC company.</p>
    <form class="mt-8 space-y-4" @submit.prevent="submit">
        <Input id="email" v-model="form.email" label="Email" type="email" :error="form.errors.email" />
        <Input id="password" v-model="form.password" label="Password" type="password" :error="form.errors.password" />
        <label class="flex items-center gap-2 text-sm text-ink">
            <input v-model="form.remember" type="checkbox" class="size-4 rounded border-line">
            Remember this browser
        </label>
        <Button type="submit" :disabled="form.processing" class="w-full">Sign in</Button>
    </form>
    <p class="mt-6 text-sm text-muted">
        <Link href="/forgot-password" prefetch class="text-brand">Forgot password</Link>
        <span class="mx-2">·</span>
        <Link href="/register" prefetch class="text-brand">Create a company</Link>
    </p>
</template>
