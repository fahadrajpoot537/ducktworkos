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
const fields = [
    { id: 'legal_name', label: 'Legal name', type: 'text', placeholder: 'Company legal name' },
    { id: 'email', label: 'Email', type: 'email', placeholder: 'contact@company.com' },
    { id: 'phone', label: 'Phone', type: 'text', placeholder: '+1 (555) 000-0000' },
    { id: 'website', label: 'Website', type: 'text', placeholder: 'https://example.com' },
    { id: 'address_line_1', label: 'Address', type: 'text', placeholder: 'Street address line' },
    { id: 'city', label: 'City', type: 'text', placeholder: 'City name' },
    { id: 'region', label: 'Region', type: 'text', placeholder: 'State or Province' },
    { id: 'postal_code', label: 'Postal code', type: 'text', placeholder: 'Postal / ZIP code' },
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
            <Input v-for="field in fields" :id="field.id" :key="field.id" v-model="form[field.id]" :label="field.label" :type="field.type" :placeholder="field.placeholder" :error="form.errors[field.id]" />
            <Select id="country" v-model="form.country" label="Country" :options="countries" :error="form.errors.country" />
        </div>
        <div class="mt-4 flex justify-stretch sm:justify-end">
            <Button class="w-full rounded-xl sm:w-auto" type="submit" :disabled="form.processing">Save profile</Button>
        </div>
    </form>
</template>
