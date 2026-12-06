<script lang="ts">
import AuthLayout from '@/Layouts/AuthLayout.vue';

export default { layout: AuthLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    email: string;
    role: string;
    token: string;
    open: boolean;
}>();

const form = useForm({
    token: props.token,
    name: '',
    email: props.email,
    password: '',
    password_confirmation: '',
});

function submit(): void {
    form.post(window.location.pathname + window.location.search);
}
</script>

<template>
    <Head title="Accept invitation" />
    <h1 class="text-2xl font-semibold text-ink">Join the company</h1>
    <p v-if="!open" class="mt-4 text-sm text-red-700">This invitation is no longer open.</p>
    <form v-else class="mt-8 space-y-4" @submit.prevent="submit">
        <p class="text-sm text-muted">You are invited as {{ role }}.</p>
        <Input id="name" v-model="form.name" label="Your name" :error="form.errors.name" />
        <Input id="email" v-model="form.email" label="Email" type="email" :error="form.errors.email" />
        <Input id="password" v-model="form.password" label="Password" type="password" :error="form.errors.password" />
        <Input id="password_confirmation" v-model="form.password_confirmation" label="Confirm password" type="password" :error="form.errors.password_confirmation" />
        <Button type="submit" :disabled="form.processing">Create account</Button>
    </form>
</template>
