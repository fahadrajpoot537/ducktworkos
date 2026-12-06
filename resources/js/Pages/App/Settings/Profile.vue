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
    profile: Record<string, string | null>;
    logo_url: string | null;
    countries: Array<{ value: string; label: string }>;
}>();

const form = useForm({ ...props.profile });
const tabs = [
    { id: 'profile', label: 'Profile', href: '/app/settings/profile' },
    { id: 'workspace', label: 'Workspace', href: '/app/settings/workspace' },
    { id: 'branding', label: 'Branding', href: '/app/settings/branding' },
];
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
            <Input id="legal_name" v-model="form.legal_name" label="Legal name" placeholder="Company legal name" :error="form.errors.legal_name">
                <template #icon><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M4 20V6l8-3 8 3v14" /><path d="M9 20v-6h6v6" /></svg></template>
            </Input>
            <Input id="email" v-model="form.email" label="Email" type="email" placeholder="contact@company.com" :error="form.errors.email">
                <template #icon><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><rect x="3" y="5" width="18" height="14" rx="2" /><path d="M3 7l9 7 9-7" /></svg></template>
            </Input>
            <Input id="phone" v-model="form.phone" label="Phone" placeholder="+1 (555) 000-0000" :error="form.errors.phone">
                <template #icon><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M7 3h3l1.5 4-2 1.5a12 12 0 0 0 6 6L17 13l4 1.5V18a2 2 0 0 1-2 2A15 15 0 0 1 4 5a2 2 0 0 1 2-2z" /></svg></template>
            </Input>
            <Input id="website" v-model="form.website" label="Website" placeholder="https://example.com" :error="form.errors.website">
                <template #icon><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" /></svg></template>
            </Input>
            <Input id="address_line_1" v-model="form.address_line_1" label="Address" placeholder="Street address line" :error="form.errors.address_line_1">
                <template #icon><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z" /><circle cx="12" cy="10" r="2.5" /></svg></template>
            </Input>
            <Input id="city" v-model="form.city" label="City" placeholder="City name" :error="form.errors.city">
                <template #icon><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M4 20V8l5-2v14M9 20V4l6 2v14M15 20V9l5 2v9" /></svg></template>
            </Input>
            <Input id="region" v-model="form.region" label="Region" placeholder="State or Province" :error="form.errors.region">
                <template #icon><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M4 7h16M4 12h16M4 17h10" /></svg></template>
            </Input>
            <Input id="postal_code" v-model="form.postal_code" label="Postal code" placeholder="Postal / ZIP code" :error="form.errors.postal_code">
                <template #icon><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M5 8h6v8H5zM13 8h6M13 12h6M13 16h4" /></svg></template>
            </Input>
            <Select id="country" v-model="form.country" label="Country" :options="countries" :error="form.errors.country" />
            <Input id="tax_number" v-model="form.tax_number" label="Tax number" placeholder="Tax ID / VAT number" :error="form.errors.tax_number">
                <template #icon><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><rect x="5" y="3" width="14" height="18" rx="2" /><path d="M8 8h8M8 12h8M8 16h5" /></svg></template>
            </Input>
            <Input id="license_number" v-model="form.license_number" label="License number" placeholder="Business / contractor license" :error="form.errors.license_number">
                <template #icon><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><rect x="3" y="6" width="18" height="13" rx="2" /><path d="M8 6V4h8v2" /></svg></template>
            </Input>
        </div>
        <div class="mt-4 flex justify-stretch sm:justify-end">
            <Button class="w-full rounded-xl sm:w-auto" type="submit" :disabled="form.processing">Save profile</Button>
        </div>
    </form>
</template>
