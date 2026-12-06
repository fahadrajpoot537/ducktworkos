<script lang="ts">
import AdminLayout from '@/Layouts/AdminLayout.vue';

export default { layout: AdminLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    enabled: boolean;
    pending: boolean;
    qr: string | null;
    codes: string[] | null;
}>();

const qrSrc = computed(() => {
    if (!props.qr) {
        return null;
    }

    if (props.qr.startsWith('data:')) {
        return props.qr;
    }

    return `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(props.qr)}`;
});

const enable = useForm({ password: '' });
const confirm = useForm({ code: '' });
</script>

<template>
    <Head title="Two-factor setup" />
    <h1 class="text-2xl font-semibold text-ink">Set up two-factor authentication</h1>
    <p v-if="enabled" class="mt-2 text-sm text-muted">Two-factor authentication is already confirmed.</p>
    <form v-if="!pending && !enabled" class="mt-6 max-w-md space-y-4" @submit.prevent="enable.post('/admin/two-factor')">
        <Input id="password" v-model="enable.password" label="Current password" type="password" :error="enable.errors.password" />
        <Button type="submit" :disabled="enable.processing">Generate codes</Button>
    </form>
    <div v-if="qrSrc" class="mt-6 max-w-md">
        <img :src="qrSrc" alt="Authenticator code" class="h-40 w-40 rounded-xl bg-white p-4" width="160" height="160">
        <ul class="mt-4 grid grid-cols-2 gap-2 font-mono text-xs">
            <li v-for="code in codes ?? []" :key="code">{{ code }}</li>
        </ul>
        <form class="mt-4 space-y-4" @submit.prevent="confirm.post('/admin/two-factor/confirm')">
            <Input id="code" v-model="confirm.code" label="Confirm with a code" :error="confirm.errors.code" />
            <Button type="submit" :disabled="confirm.processing">Confirm</Button>
        </form>
    </div>
</template>
