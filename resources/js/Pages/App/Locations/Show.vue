<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Breadcrumbs from '@/Components/ui/Breadcrumbs.vue';
import FormErrors from '@/Components/ui/FormErrors.vue';
import Button from '@/Components/ui/Button.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import Input from '@/Components/ui/Input.vue';
import Select from '@/Components/ui/Select.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { Paginated } from '@/types';

const props = defineProps<{
    location: {
        ulid: string;
        label: string;
        address_line_1: string | null;
        city: string | null;
        region: string | null;
        postal_code: string | null;
        access_notes: string | null;
        customer: { ulid: string | null; name: string | null };
    };
    equipment: Paginated<{
        ulid: string;
        manufacturer: string;
        model: string | null;
        serial_number: string | null;
        tonnage: string | null;
        status: string;
    }>;
}>();

const confirm = ref(false);
const form = useForm({
    manufacturer: '',
    model: '',
    serial_number: '',
    tonnage: '',
    refrigerant_type: '',
    install_date: '',
    warranty_expiry: '',
    status: 'active',
});

function addUnit(): void {
    form.post(`/app/locations/${props.location.ulid}/equipment`);
}
</script>

<template>
    <Head :title="location.label" />
    <Breadcrumbs :items="[{ label: 'Customers', href: '/app/customers' }, { label: location.customer.name ?? 'Customer', href: location.customer.ulid ? `/app/customers/${location.customer.ulid}` : undefined }, { label: location.label }]" />
    <div class="mt-4 flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-semibold text-ink">{{ location.label }}</h1>
            <p class="mt-1 text-sm text-muted">{{ location.address_line_1 }} {{ location.city }} {{ location.region }}</p>
        </div>
        <Button variant="danger" @click="confirm = true">Archive</Button>
    </div>
    <p v-if="location.access_notes" class="mt-4 text-sm text-ink">{{ location.access_notes }}</p>
    <h2 class="mt-8 text-lg font-semibold text-ink">Equipment</h2>
    <ul class="mt-3 divide-y divide-line rounded-xl bg-surface ring-1 ring-line">
        <li v-if="equipment.data.length === 0" class="px-4 py-8 text-sm text-muted">No equipment at this location.</li>
        <li v-for="unit in equipment.data" :key="unit.ulid" class="flex items-center justify-between px-4 py-3">
            <div>
                <p class="font-medium text-ink">{{ unit.manufacturer }} {{ unit.model }}</p>
                <p class="text-sm text-muted">{{ unit.serial_number || 'No serial' }} · {{ unit.status }}</p>
            </div>
            <Link :href="`/app/equipment/${unit.ulid}`" prefetch class="text-sm font-semibold text-brand">Open</Link>
        </li>
    </ul>
    <form class="mt-6 grid gap-4 sm:grid-cols-2" @submit.prevent="addUnit">
        <FormErrors class="sm:col-span-2" :errors="form.errors" />
        <Input id="manufacturer" v-model="form.manufacturer" label="Manufacturer" :error="form.errors.manufacturer" />
        <Input id="model" v-model="form.model" label="Model" :error="form.errors.model" />
        <Input id="serial_number" v-model="form.serial_number" label="Serial number" :error="form.errors.serial_number" />
        <Input id="tonnage" v-model="form.tonnage" label="Tonnage" :error="form.errors.tonnage" />
        <Input id="refrigerant_type" v-model="form.refrigerant_type" label="Refrigerant" :error="form.errors.refrigerant_type" />
        <Select id="status" v-model="form.status" label="Status" :options="[{ value: 'active', label: 'Active' }, { value: 'needs_service', label: 'Needs service' }, { value: 'retired', label: 'Retired' }]" :error="form.errors.status" />
        <Button type="submit" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Add equipment' }}</Button>
    </form>
    <ConfirmDialog :open="confirm" title="Archive this location?" body="Active equipment must be moved or decommissioned first. History stays available." @close="confirm = false" @confirm="router.delete(`/app/locations/${location.ulid}`)" />
</template>
