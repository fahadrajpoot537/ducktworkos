<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Badge from '@/Components/ui/Badge.vue';
import FormErrors from '@/Components/ui/FormErrors.vue';
import Breadcrumbs from '@/Components/ui/Breadcrumbs.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import Input from '@/Components/ui/Input.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { Paginated } from '@/types';

const tab = ref<'overview' | 'contacts' | 'locations' | 'equipment'>('overview');
const tabs = [
    { id: 'overview', label: 'Overview' },
    { id: 'contacts', label: 'Contacts' },
    { id: 'locations', label: 'Locations' },
    { id: 'equipment', label: 'Equipment' },
] as const;

const props = defineProps<{
    customer: {
        ulid: string;
        type: string;
        name: string;
        company_name: string | null;
        email: string | null;
        phone: string | null;
        billing_city: string | null;
        notes: string | null;
        locations_count: number;
    };
    locations: Paginated<{ ulid: string; label: string; city: string | null; region: string | null; equipment_count: number }>;
    contacts: Array<{ ulid: string; name: string; email: string | null; phone: string | null; primary: boolean }>;
    equipment: Array<{ ulid: string; unit_tag: string | null; manufacturer: string; model: string | null; status: string; location: string | null }>;
}>();

const page = usePage();
const can = computed(() => page.props.auth.can);
const confirm = ref(false);
const editingContact = ref<string | null>(null);
const contactEdit = useForm({ name: '', email: '', phone: '' });
const location = useForm({
    label: '',
    address_line_1: '',
    city: '',
    region: '',
    postal_code: '',
    country: 'US',
    access_notes: '',
});

function addLocation(): void {
    location.post(`/app/customers/${props.customer.ulid}/locations`);
}

const contact = useForm({ name: '', email: '', phone: '', primary: true });

function destroy(): void {
    router.delete(`/app/customers/${props.customer.ulid}`);
}

function editContact(person: { ulid: string; name: string; email: string | null; phone: string | null }): void {
    editingContact.value = person.ulid;
    contactEdit.name = person.name;
    contactEdit.email = person.email ?? '';
    contactEdit.phone = person.phone ?? '';
}
</script>

<template>
    <Head :title="customer.name" />
    <Breadcrumbs :items="[{ label: 'Customers', href: '/app/customers' }, { label: customer.name }]" />
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-ink">{{ customer.name }}</h1>
            <p class="mt-1 text-sm text-muted">{{ customer.company_name }}</p>
        </div>
        <div class="flex gap-2">
            <Badge tone="accent">{{ customer.type }}</Badge>
            <Link v-if="can.includes('customers.update')" :href="`/app/customers/${customer.ulid}/edit`" prefetch><Button variant="ghost">Edit</Button></Link>
            <Button v-if="can.includes('customers.archive')" variant="danger" @click="confirm = true">Archive</Button>
        </div>
    </div>
    <div class="mt-6 flex gap-2 border-b border-line">
        <button
            v-for="item in tabs"
            :key="item.id"
            type="button"
            class="border-b-2 px-3 py-2 text-sm font-medium"
            :class="tab === item.id ? 'border-accent text-ink' : 'border-transparent text-muted'"
            @click="tab = item.id"
        >
            {{ item.label }}
        </button>
    </div>
    <Card v-if="tab === 'overview'" class="mt-6">
        <p class="text-sm text-muted">{{ customer.email || 'No email' }} · {{ customer.phone || 'No phone' }} · {{ customer.billing_city || 'No city' }}</p>
        <p v-if="customer.notes" class="mt-3 text-sm text-ink">{{ customer.notes }}</p>
        <p v-else class="mt-3 text-sm text-muted">No notes yet.</p>
    </Card>
    <section v-if="tab === 'contacts'" class="mt-6">
        <ul class="divide-y divide-line rounded-xl bg-surface ring-1 ring-line">
            <li v-if="contacts.length === 0" class="px-4 py-8 text-sm text-muted">No contacts yet.</li>
            <li v-for="person in contacts" :key="person.ulid" class="flex items-center justify-between px-4 py-3">
                <div>
                    <p class="font-medium text-ink">{{ person.name }}</p>
                    <p class="text-sm text-muted">{{ person.phone || 'No phone' }} · {{ person.email || 'No email' }}</p>
                </div>
                <div class="flex items-center gap-3">
                    <Badge v-if="person.primary" tone="accent">Primary</Badge>
                    <button v-if="can.includes('customers.update') && !person.primary" type="button" class="text-sm font-semibold text-brand" @click="router.post(`/app/customers/${customer.ulid}/contacts/${person.ulid}/primary`)">Set primary</button>
                    <button v-if="can.includes('customers.update')" type="button" class="text-sm font-semibold text-brand" @click="editContact(person)">Edit</button>
                    <button v-if="can.includes('customers.update')" type="button" class="text-sm font-semibold text-red-700" @click="router.delete(`/app/customers/${customer.ulid}/contacts/${person.ulid}`)">Remove</button>
                </div>
            </li>
        </ul>
        <form v-if="editingContact && can.includes('customers.update')" class="mt-4 grid gap-3 sm:grid-cols-2" @submit.prevent="contactEdit.put(`/app/customers/${customer.ulid}/contacts/${editingContact}`)">
            <FormErrors class="sm:col-span-2" :errors="contactEdit.errors" />
            <Input id="edit_contact_name" v-model="contactEdit.name" label="Contact name" :error="contactEdit.errors.name" />
            <Input id="edit_contact_phone" v-model="contactEdit.phone" label="Phone" :error="contactEdit.errors.phone" />
            <Input id="edit_contact_email" v-model="contactEdit.email" label="Email" :error="contactEdit.errors.email" />
            <Button type="submit" :disabled="contactEdit.processing">{{ contactEdit.processing ? 'Saving…' : 'Save contact' }}</Button>
        </form>
        <form v-if="can.includes('customers.update')" class="mt-4 grid gap-3 sm:grid-cols-2" @submit.prevent="contact.post(`/app/customers/${customer.ulid}/contacts`)">
            <FormErrors class="sm:col-span-2" :errors="contact.errors" />
            <Input id="contact_name" v-model="contact.name" label="Contact name" :error="contact.errors.name" />
            <Input id="contact_phone" v-model="contact.phone" label="Phone" :error="contact.errors.phone" />
            <Button type="submit" :disabled="contact.processing">{{ contact.processing ? 'Saving…' : 'Save contact' }}</Button>
        </form>
    </section>
    <section v-if="tab === 'equipment'" class="mt-6">
        <div v-if="can.includes('equipment.create')" class="mb-4">
            <Link :href="`/app/equipment/create?customer=${customer.ulid}`"><Button>Add equipment</Button></Link>
            <Link v-if="can.includes('work-orders.create')" :href="`/app/work-orders/create?customer=${customer.ulid}`"><Button variant="ghost">New job</Button></Link>
        </div>
        <ul class="divide-y divide-line rounded-xl bg-surface ring-1 ring-line">
            <li v-if="equipment.length === 0" class="px-4 py-8 text-sm text-muted">No equipment yet.</li>
            <li v-for="unit in equipment" :key="unit.ulid" class="flex items-center justify-between px-4 py-3">
                <div>
                    <p class="font-medium text-ink">{{ unit.unit_tag || unit.manufacturer }}</p>
                    <p class="text-sm text-muted">{{ unit.model }} · {{ unit.location }} · {{ unit.status }}</p>
                </div>
                <Link :href="`/app/equipment/${unit.ulid}`" class="text-sm font-semibold text-brand">Open</Link>
            </li>
        </ul>
    </section>
    <template v-if="tab === 'locations'">
    <h2 class="mt-8 text-lg font-semibold text-ink">Locations</h2>
    <ul class="mt-3 divide-y divide-line rounded-xl bg-surface ring-1 ring-line">
        <li v-if="locations.data.length === 0" class="px-4 py-8 text-sm text-muted">No locations yet.</li>
        <li v-for="item in locations.data" :key="item.ulid" class="flex items-center justify-between px-4 py-3">
            <div>
                <p class="font-medium text-ink">{{ item.label }}</p>
                <p class="text-sm text-muted">{{ item.city }} {{ item.region }} · {{ item.equipment_count }} units</p>
            </div>
            <Link :href="`/app/locations/${item.ulid}`" prefetch class="text-sm font-semibold text-brand">Open</Link>
        </li>
    </ul>
    <form v-if="can.includes('locations.create')" class="mt-6 grid gap-4 sm:grid-cols-2" @submit.prevent="addLocation">
        <FormErrors class="sm:col-span-2" :errors="location.errors" />
        <Input id="label" v-model="location.label" label="New location label" :error="location.errors.label" />
        <Input id="city" v-model="location.city" label="City" :error="location.errors.city" />
        <Input id="address" v-model="location.address_line_1" label="Address" :error="location.errors.address_line_1" />
        <Input id="region" v-model="location.region" label="Region" :error="location.errors.region" />
        <div class="sm:col-span-2">
            <Textarea id="access_notes" v-model="location.access_notes" label="Access notes" :error="location.errors.access_notes" />
        </div>
        <Button v-if="can.includes('locations.create')" type="submit" :disabled="location.processing">{{ location.processing ? 'Saving…' : 'Add location' }}</Button>
    </form>
    </template>
    <ConfirmDialog :open="confirm" title="Archive this customer?" body="The customer leaves active lists. Locations, equipment, and history stay available." @close="confirm = false" @confirm="destroy" />
</template>
