<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import ColorPicker from '@/Components/ui/ColorPicker.vue';
import FileUpload from '@/Components/ui/FileUpload.vue';
import Tabs from '@/Components/ui/Tabs.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    branding: { primary: string; accent: string; invoice_footer: string | null; logo_url: string | null; favicon_url: string | null };
}>();

const form = useForm({
    primary_color: props.branding.primary,
    accent_color: props.branding.accent,
    invoice_footer: props.branding.invoice_footer ?? '',
    logo: null as File | null,
    favicon: null as File | null,
    remove_logo: false,
    remove_favicon: false,
});

const tabs = [
    { id: 'profile', label: 'Profile', href: '/app/settings/profile' },
    { id: 'workspace', label: 'Workspace', href: '/app/settings/workspace' },
    { id: 'branding', label: 'Branding', href: '/app/settings/branding' },
];

function submit(): void {
    form.post('/app/settings/branding', { forceFormData: true, preserveState: false });
}
</script>

<template>
    <Head title="Branding" />
    <Tabs :tabs="tabs" current="branding" />
    <form class="mt-6 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100" @submit.prevent="submit">
        <div class="grid items-center gap-3 border-b border-slate-100 px-4 py-4 sm:grid-cols-[180px_1fr] sm:px-6">
            <span class="text-sm font-semibold text-[#0b1b4a]">Primary</span>
            <ColorPicker id="primary" v-model="form.primary_color" label="Primary" hide-label :error="form.errors.primary_color" />
        </div>
        <div class="grid items-center gap-3 border-b border-slate-100 px-4 py-4 sm:grid-cols-[180px_1fr] sm:px-6">
            <span class="text-sm font-semibold text-[#0b1b4a]">Accent</span>
            <ColorPicker id="accent" v-model="form.accent_color" label="Accent" hide-label :error="form.errors.accent_color" />
        </div>
        <div class="grid gap-3 border-b border-slate-100 px-4 py-4 sm:grid-cols-[180px_1fr] sm:px-6">
            <span class="text-sm font-semibold text-[#0b1b4a]">Invoice footer</span>
            <Textarea id="invoice_footer" v-model="form.invoice_footer" label="Invoice footer" hide-label :error="form.errors.invoice_footer" />
        </div>
        <div class="grid items-center gap-3 border-b border-slate-100 px-4 py-4 sm:grid-cols-[180px_1fr] sm:px-6">
            <span class="text-sm font-semibold text-[#0b1b4a]">Logo</span>
            <div>
                <FileUpload id="logo" label="Logo" hide-label :current="form.remove_logo ? null : branding.logo_url" :error="form.errors.logo" @change="form.logo = $event; form.remove_logo = false" />
                <label v-if="branding.logo_url" class="mt-3 flex items-center gap-2 text-sm text-[#0b1b4a]">
                    <input v-model="form.remove_logo" type="checkbox">
                    Remove logo
                </label>
            </div>
        </div>
        <div class="grid items-center gap-3 border-b border-slate-100 px-4 py-4 sm:grid-cols-[180px_1fr] sm:px-6">
            <span class="text-sm font-semibold text-[#0b1b4a]">Favicon</span>
            <div>
                <FileUpload id="favicon" label="Favicon" hide-label :current="form.remove_favicon ? null : branding.favicon_url" :error="form.errors.favicon" @change="form.favicon = $event; form.remove_favicon = false" />
                <label v-if="branding.favicon_url" class="mt-3 flex items-center gap-2 text-sm text-[#0b1b4a]">
                    <input v-model="form.remove_favicon" type="checkbox">
                    Remove favicon
                </label>
            </div>
        </div>
        <div class="flex justify-stretch bg-[#f7faff] px-4 py-4 sm:justify-end sm:px-6">
            <Button class="w-full rounded-xl sm:w-auto" type="submit" :disabled="form.processing">Save branding</Button>
        </div>
    </form>
</template>
