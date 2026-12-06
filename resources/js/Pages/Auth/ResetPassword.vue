<script lang="ts">
import AuthLayout from '@/Layouts/AuthLayout.vue';

export default { layout: AuthLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{ token: string; email: string }>();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

function submit(): void {
    form.post('/reset-password');
}
</script>

<template>
    <Head title="Choose a new password" />
    <h1 class="text-2xl font-semibold text-ink">Choose a new password</h1>
    <form class="mt-8 space-y-4" @submit.prevent="submit">
        <Input id="email" v-model="form.email" label="Email" type="email" :error="form.errors.email" />
        <Input id="password" v-model="form.password" label="New password" type="password" :error="form.errors.password" />
        <Input id="password_confirmation" v-model="form.password_confirmation" label="Confirm password" type="password" :error="form.errors.password_confirmation" />
        <Button type="submit" :disabled="form.processing">Update password</Button>
    </form>
</template>
