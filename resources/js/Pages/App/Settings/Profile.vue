<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import Select from '@/Components/ui/Select.vue';
import Tabs from '@/Components/ui/Tabs.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    profile: {
        legal_name: string | null;
        email: string | null;
        phone: string | null;
        website: string | null;
        address_line_1: string | null;
        city: string | null;
        region: string | null;
        postal_code: string | null;
        country: string | null;
        tax_number: string | null;
        license_number: string | null;
    };
    logo_url: string | null;
    countries: Array<{ value: string; label: string }>;
}>();

const form = useForm({
    legal_name: props.profile.legal_name ?? '',
    email: props.profile.email ?? '',
    phone: props.profile.phone ?? '',
    website: props.profile.website ?? '',
    address_line_1: props.profile.address_line_1 ?? '',
    city: props.profile.city ?? '',
    region: props.profile.region ?? '',
    postal_code: props.profile.postal_code ?? '',
    country: props.profile.country ?? '',
    tax_number: props.profile.tax_number ?? '',
    license_number: props.profile.license_number ?? '',
});
const tabs = [
    { id: 'profile', label: 'Profile', href: '/app/settings/profile' },
    { id: 'workspace', label: 'Workspace', href: '/app/settings/workspace' },
    { id: 'branding', label: 'Branding', href: '/app/settings/branding' },
];
const leading = [
    { id: 'legal_name', label: 'Legal name', type: 'text', placeholder: 'Company legal name' },
    { id: 'email', label: 'Email', type: 'email', placeholder: 'contact@company.com' },
    { id: 'phone', label: 'Phone', type: 'text', placeholder: '+1 (555) 000-0000' },
    { id: 'website', label: 'Website', type: 'text', placeholder: 'https://example.com' },
    { id: 'address_line_1', label: 'Address', type: 'text', placeholder: 'Street address line' },
    { id: 'city', label: 'City', type: 'text', placeholder: 'City name' },
    { id: 'region', label: 'Region', type: 'text', placeholder: 'State or Province' },
    { id: 'postal_code', label: 'Postal code', type: 'text', placeholder: 'Postal / ZIP code' },
] as const;
const trailing = [
    { id: 'tax_number', label: 'Tax number', type: 'text', placeholder: 'Tax ID / VAT number' },
    { id: 'license_number', label: 'License number', type: 'text', placeholder: 'Business / contractor license' },
] as const;
</script>

<template>
    <Head title="Company profile" />
    <Tabs :tabs="tabs" current="profile" />
    <div class="mt-6 flex items-center gap-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-100">
        <img v-if="logo_url" :src="logo_url" alt="" class="h-16 max-w-40 object-contain">
        <div v-else class="flex h-16 w-16 items-center justify-center rounded-xl bg-[#E8F3FC] text-xs font-semibold text-[#0b1b4a]">No logo</div>
        <div>
            <p class="text-sm font-semibold text-[#0b1b4a]">Company logo</p>
            <Link href="/app/settings/branding" class="text-sm font-semibold text-brand underline">Change on the branding page</Link>
        </div>
    </div>
    <form class="mt-6" @submit.prevent="form.put('/app/settings/profile')">
        <div class="grid gap-5 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-100 sm:grid-cols-2 sm:p-6">
            <Input v-for="field in leading" :id="field.id" :key="field.id" v-model="form[field.id]" :label="field.label" :type="field.type" :placeholder="field.placeholder" :error="form.errors[field.id]">
                <template #icon>
                    <svg v-if="field.id === 'legal_name'" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M4 20V6l8-3 8 3v14" /><path d="M9 20v-6h6v6" /></svg>
                    <svg v-else-if="field.id === 'email'" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><rect x="3" y="5" width="18" height="14" rx="2" /><path d="M3 7l9 7 9-7" /></svg>
                    <svg v-else-if="field.id === 'phone'" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M7 3h3l1.5 4-2 1.5a12 12 0 0 0 6 6L17 13l4 1.5V18a2 2 0 0 1-2 2A15 15 0 0 1 4 5a2 2 0 0 1 2-2z" /></svg>
                    <svg v-else-if="field.id === 'website'" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" /></svg>
                    <svg v-else-if="field.id === 'address_line_1'" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z" /><circle cx="12" cy="10" r="2.5" /></svg>
                    <svg v-else-if="field.id === 'city'" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M4 20V8l5-2v14M9 20V4l6 2v14M15 20V9l5 2v9" /></svg>
                    <svg v-else-if="field.id === 'region'" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M4 7h16M4 12h16M4 17h10" /></svg>
                    <svg v-else class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M5 8h6v8H5zM13 8h6M13 12h6M13 16h4" /></svg>
                </template>
            </Input>
            <Select id="country" v-model="form.country" label="Country" :options="countries" :error="form.errors.country" />
            <Input v-for="field in trailing" :id="field.id" :key="field.id" v-model="form[field.id]" :label="field.label" :type="field.type" :placeholder="field.placeholder" :error="form.errors[field.id]">
                <template #icon>
                    <svg v-if="field.id === 'tax_number'" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><rect x="5" y="3" width="14" height="18" rx="2" /><path d="M8 8h8M8 12h8M8 16h5" /></svg>
                    <svg v-else class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><rect x="3" y="6" width="18" height="13" rx="2" /><path d="M8 6V4h8v2" /></svg>
                </template>
            </Input>
        </div>
        <div class="mt-4 flex justify-stretch sm:justify-end">
            <Button class="w-full rounded-xl sm:w-auto" type="submit" :disabled="form.processing">Save profile</Button>
        </div>
    </form>
</template>
