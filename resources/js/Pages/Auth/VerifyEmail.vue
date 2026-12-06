<script lang="ts">
import AuthLayout from '@/Layouts/AuthLayout.vue';

export default { layout: AuthLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({});

function resend(): void {
    form.post('/email/verification-notification');
}
</script>

<template>
    <Head title="Verify email" />
    <h1 class="text-2xl font-semibold text-ink">Verify your email</h1>
    <p class="mt-2 text-sm leading-6 text-muted">The workspace stays closed until this address is verified. Check your inbox for the link.</p>
    <Button class="mt-8" :disabled="form.processing" @click="resend">Resend verification email</Button>
</template>
