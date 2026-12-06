<script lang="ts">
import AuthLayout from '@/Layouts/AuthLayout.vue';

export default { layout: AuthLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({
    code: '',
    recovery_code: '',
});

function submit(): void {
    form.post('/two-factor-challenge');
}
</script>

<template>
    <Head title="Two-factor challenge" />
    <h1 class="text-2xl font-semibold text-ink">Two-factor check</h1>
    <p class="mt-2 text-sm text-muted">Enter the code from your authenticator, or a recovery code.</p>
    <form class="mt-8 space-y-4" @submit.prevent="submit">
        <Input id="code" v-model="form.code" label="Authentication code" :error="form.errors.code" />
        <Input id="recovery_code" v-model="form.recovery_code" label="Recovery code" :error="form.errors.recovery_code" />
        <Button type="submit" :disabled="form.processing">Continue</Button>
    </form>
</template>
