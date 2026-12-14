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
import Textarea from '@/Components/ui/Textarea.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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

const page = usePage();
const can = computed(() => page.props.auth.can);
const confirm = ref(false);
const editing = ref(false);
const form = useForm({
    label: props.location.label,
    address_line_1: props.location.address_line_1 ?? '',
    city: props.location.city ?? '',
    region: props.location.region ?? '',
    postal_code: props.location.postal_code ?? '',
    country: 'US',
    access_notes: props.location.access_notes ?? '',
});
</script>

<template>
    <Head :title="location.label" />
    <Breadcrumbs :items="[{ label: 'Customers', href: '/app/customers' }, { label: location.customer.name ?? 'Customer', href: location.customer.ulid ? `/app/customers/${location.customer.ulid}` : undefined }, { label: location.label }]" />
    <div class="mt-4 flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-semibold text-ink">{{ location.label }}</h1>
            <p class="mt-1 text-sm text-muted">{{ location.address_line_1 }} {{ location.city }} {{ location.region }}</p>
        </div>
        <div class="flex gap-2">
            <Button v-if="can.includes('locations.update')" variant="ghost" @click="editing = !editing">Edit</Button>
            <Button v-if="can.includes('locations.archive')" variant="danger" @click="confirm = true">Archive</Button>
        </div>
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
    <form v-if="editing && can.includes('locations.update')" class="mt-6 grid gap-4 sm:grid-cols-2" @submit.prevent="form.put(`/app/locations/${location.ulid}`)">
        <FormErrors class="sm:col-span-2" :errors="form.errors" />
        <Input id="label" v-model="form.label" label="Label" :error="form.errors.label" />
        <Input id="address" v-model="form.address_line_1" label="Address" :error="form.errors.address_line_1" />
        <Input id="city" v-model="form.city" label="City" :error="form.errors.city" />
        <Input id="region" v-model="form.region" label="Region" :error="form.errors.region" />
        <Input id="postal_code" v-model="form.postal_code" label="Postal code" :error="form.errors.postal_code" />
        <div v-if="can.includes('locations.view-access-notes')" class="sm:col-span-2">
            <Textarea id="access_notes" v-model="form.access_notes" label="Access notes" :error="form.errors.access_notes" />
        </div>
        <Button type="submit" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Save' }}</Button>
    </form>
    <div v-if="can.includes('equipment.create')" class="mt-6">
        <Link :href="`/app/equipment/create?location=${location.ulid}`"><Button>Add equipment</Button></Link>
        <Link v-if="can.includes('work-orders.create')" :href="`/app/work-orders/create?location=${location.ulid}`"><Button variant="ghost">New job</Button></Link>
    </div>
    <ConfirmDialog :open="confirm" title="Archive this location?" body="Active equipment must be moved or decommissioned first. History stays available." @close="confirm = false" @confirm="router.delete(`/app/locations/${location.ulid}`)" />
</template>
