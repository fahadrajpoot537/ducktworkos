<script lang="ts">
import AuthLayout from '@/Layouts/AuthLayout.vue';

export default { layout: AuthLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({ email: '' });

function submit(): void {
    form.post('/forgot-password');
}
</script>

<template>
    <Head title="Forgot password" />
    <h1 class="text-2xl font-semibold text-ink">Reset your password</h1>
    <p class="mt-2 text-sm text-muted">We will email a reset link if the account exists.</p>
    <form class="mt-8 space-y-4" @submit.prevent="submit">
        <Input id="email" v-model="form.email" label="Email" type="email" :error="form.errors.email" />
        <Button type="submit" :disabled="form.processing">Send reset link</Button>
    </form>
    <p class="mt-6 text-sm">
        <Link href="/login" prefetch class="text-brand">Back to sign in</Link>
    </p>
</template>
