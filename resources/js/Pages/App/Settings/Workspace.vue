<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import Switch from '@/Components/ui/Switch.vue';
import Tabs from '@/Components/ui/Tabs.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    settings: {
        timezone: string;
        locale: string;
        currency: string;
        date_format: string;
        business_hours: Record<string, { open: string; close: string } | null>;
        notifications: { email: boolean };
    };
}>();

const form = useForm({
    timezone: props.settings.timezone,
    locale: props.settings.locale,
    currency: props.settings.currency,
    date_format: props.settings.date_format,
    business_hours: props.settings.business_hours,
    notifications: props.settings.notifications,
});

const tabs = [
    { id: 'profile', label: 'Profile', href: '/app/settings/profile' },
    { id: 'workspace', label: 'Workspace', href: '/app/settings/workspace' },
    { id: 'branding', label: 'Branding', href: '/app/settings/branding' },
];
</script>

<template>
    <Head title="Workspace settings" />
    <Tabs :tabs="tabs" current="workspace" />
    <form class="mt-6 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100" @submit.prevent="form.put('/app/settings/workspace')">
        <div class="grid items-center gap-3 border-b border-slate-100 px-4 py-4 sm:grid-cols-[220px_1fr] sm:px-6">
            <span class="flex items-center gap-2 text-sm font-semibold text-[#0b1b4a]"><svg class="size-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="8" /><path d="M12 8v5l3 2" /></svg> Timezone</span>
            <Input id="timezone" v-model="form.timezone" label="Timezone" hide-label :error="form.errors.timezone" />
        </div>
        <div class="grid items-center gap-3 border-b border-slate-100 px-4 py-4 sm:grid-cols-[220px_1fr] sm:px-6">
            <span class="flex items-center gap-2 text-sm font-semibold text-[#0b1b4a]"><svg class="size-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" /></svg> Locale</span>
            <Input id="locale" v-model="form.locale" label="Locale" hide-label :error="form.errors.locale" />
        </div>
        <div class="grid items-center gap-3 border-b border-slate-100 px-4 py-4 sm:grid-cols-[220px_1fr] sm:px-6">
            <span class="flex items-center gap-2 text-sm font-semibold text-[#0b1b4a]"><svg class="size-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="9" /><path d="M12 7v10M9.5 9.5c.6-1 3.4-1 4 0s-.2 2-2 2-2.6 1-2 2 3.4 1 4 0" /></svg> Currency</span>
            <Input id="currency" v-model="form.currency" label="Currency" hide-label :error="form.errors.currency" />
        </div>
        <div class="grid items-center gap-3 border-b border-slate-100 px-4 py-4 sm:grid-cols-[220px_1fr] sm:px-6">
            <span class="flex items-center gap-2 text-sm font-semibold text-[#0b1b4a]"><svg class="size-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><rect x="4" y="5" width="16" height="15" rx="2" /><path d="M8 3v4M16 3v4M4 10h16" /></svg> Date format</span>
            <Input id="date_format" v-model="form.date_format" label="Date format" hide-label :error="form.errors.date_format" />
        </div>
        <div class="border-b border-slate-100 px-4 py-4 sm:px-6">
            <Switch id="email-notifications" v-model="form.notifications.email" label="Email notifications" />
        </div>
        <div class="flex justify-stretch bg-[#f7faff] px-4 py-4 sm:justify-end sm:px-6">
            <Button class="w-full rounded-xl sm:w-auto" type="submit" :disabled="form.processing">Save settings</Button>
        </div>
    </form>
</template>
