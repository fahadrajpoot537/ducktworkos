<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Breadcrumbs from '@/Components/ui/Breadcrumbs.vue';
import Button from '@/Components/ui/Button.vue';
import FormErrors from '@/Components/ui/FormErrors.vue';
import Input from '@/Components/ui/Input.vue';
import Select from '@/Components/ui/Select.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    locations: Array<{ ulid: string; label: string; customer: string | null }>;
    types: Array<{ ulid: string; name: string }>;
    refrigerants: Array<{ ulid: string; name: string }>;
    location: string;
}>();

const form = useForm({
    location_ulid: props.location || props.locations[0]?.ulid || '',
    unit_tag: '',
    manufacturer: '',
    model: '',
    serial_number: '',
    equipment_type_ulid: '',
    tonnage: '',
    refrigerant_type_ulid: '',
    install_date: '',
    warranty_parts_expires_on: '',
    warranty_labor_expires_on: '',
    notes: '',
    status: 'active',
});

const locationOptions = computed(() => props.locations.map((location) => ({
    value: location.ulid,
    label: location.customer ? `${location.label} · ${location.customer}` : location.label,
})));

const typeOptions = computed(() => [{ value: '', label: 'Select a type' }, ...props.types.map((type) => ({ value: type.ulid, label: type.name }))]);
const refrigerantOptions = computed(() => [{ value: '', label: 'Select a refrigerant' }, ...props.refrigerants.map((type) => ({ value: type.ulid, label: type.name }))]);

function save(): void {
    if (form.location_ulid === '') {
        return;
    }

    form.post(`/app/locations/${form.location_ulid}/equipment`);
}
</script>

<template>
    <Head title="Add equipment" />
    <Breadcrumbs :items="[{ label: 'Equipment', href: '/app/equipment' }, { label: 'Add equipment' }]" />
    <h1 class="mt-4 text-2xl font-semibold text-ink">Add equipment</h1>
    <p v-if="locations.length === 0" class="mt-4 text-sm text-muted">Add a location before adding equipment.</p>
    <form v-else class="mt-6 grid max-w-3xl gap-4 sm:grid-cols-2" @submit.prevent="save">
        <FormErrors class="sm:col-span-2" :errors="form.errors" />
        <div class="sm:col-span-2">
            <Select id="location_ulid" v-model="form.location_ulid" label="Location" :options="locationOptions" :error="form.errors.location_ulid" />
        </div>
        <Input id="unit_tag" v-model="form.unit_tag" label="Unit tag" :error="form.errors.unit_tag" />
        <Input id="manufacturer" v-model="form.manufacturer" label="Manufacturer" :error="form.errors.manufacturer" />
        <Input id="model" v-model="form.model" label="Model" :error="form.errors.model" />
        <Input id="serial_number" v-model="form.serial_number" label="Serial number" :error="form.errors.serial_number" />
        <Select id="equipment_type_ulid" v-model="form.equipment_type_ulid" label="Equipment type" :options="typeOptions" :error="form.errors.equipment_type_ulid" />
        <Input id="tonnage" v-model="form.tonnage" label="Tonnage" :error="form.errors.tonnage" />
        <Select id="refrigerant_type_ulid" v-model="form.refrigerant_type_ulid" label="Refrigerant" :options="refrigerantOptions" :error="form.errors.refrigerant_type_ulid" />
        <Select id="status" v-model="form.status" label="Status" :options="[{ value: 'active', label: 'Active' }, { value: 'needs_service', label: 'Needs service' }, { value: 'inactive', label: 'Inactive' }]" :error="form.errors.status" />
        <Input id="install_date" v-model="form.install_date" label="Install date" type="date" :error="form.errors.install_date" />
        <Input id="warranty_parts_expires_on" v-model="form.warranty_parts_expires_on" label="Parts warranty" type="date" :error="form.errors.warranty_parts_expires_on" />
        <Input id="warranty_labor_expires_on" v-model="form.warranty_labor_expires_on" label="Labor warranty" type="date" :error="form.errors.warranty_labor_expires_on" />
        <div class="sm:col-span-2">
            <Textarea id="notes" v-model="form.notes" label="Notes" :error="form.errors.notes" />
        </div>
        <Button type="submit" :disabled="form.processing || form.location_ulid === ''">{{ form.processing ? 'Saving…' : 'Save' }}</Button>
    </form>
</template>
